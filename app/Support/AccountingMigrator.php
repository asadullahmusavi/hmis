<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Explicit additive migration. It is never invoked by a web request or the
 * normal server startup command. MySQL DDL is not transactionally reversible;
 * interrupted runs can resume because tables and indexes are idempotent.
 */
final class AccountingMigrator
{
    public const VERSION = '003_accounting';

    public static function ready(): bool
    {
        return (bool)Database::get()->value(
            'SELECT version FROM schema_migrations WHERE version=?',
            [self::VERSION]
        );
    }

    public static function run(): void
    {
        $db=Database::get();
        // A previous finance ledger may have been installed. Preserve it.
        // Never activate two ledgers over the same operational transactions.
        foreach (['finance_journals','finance_lines','finance_periods','finance_budgets'] as $table) {
            $exists=$db->driver==='mysql'
                ?$db->value('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?',[$table])
                :$db->value("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name=?",[$table]);
            if ($exists&&(int)$db->value('SELECT COUNT(*) FROM '.$table)>0) {
                throw new \RuntimeException('Earlier finance history exists. A reviewed accounting conversion is required before activating the new ledger. No earlier records were changed.');
            }
        }
        if (!$db->value('SELECT version FROM schema_migrations WHERE version=?',['001_initial'])) {
            throw new \RuntimeException('The existing HMIS schema must be installed first.');
        }
        $mysql=$db->driver==='mysql';
        if (!$mysql && $db->driver!=='sqlite') {
            throw new \RuntimeException('Unsupported finance database driver.');
        }

        // The advisory lock is held across DDL implicit commits in MariaDB.
        // Its name is derived from the configured database, not a user input.
        $lock='hmis_finance_'.substr(hash('sha256',(string)env('DB_DATABASE','hmis')),0,32);
        if ($mysql && (int)$db->value('SELECT GET_LOCK(?,10)',[$lock])!==1) {
            throw new \RuntimeException('Another finance migration is running.');
        }

        try {
            if (self::ready()) return;
            $path=ROOT.'/database/migrations/003_accounting.'.$db->driver.'.sql';
            $sql=file_get_contents($path);
            if ($sql===false) throw new \RuntimeException('Finance migration file is missing.');
            $sql=preg_replace('/^--.*$/m','',$sql);

            foreach (explode(';',$sql) as $statement) {
                $statement=trim($statement);
                if ($statement==='') continue;
                try {
                    $db->raw($statement);
                } catch (\Throwable $error) {
                    // Only the exact interrupted-create index case is resumable.
                    if (!$mysql || !str_starts_with($statement,'CREATE INDEX ')
                        || !str_contains($error->getMessage(),'Duplicate key name')) throw $error;
                }
            }

            $db->transaction(function() use($db): void {
                if (!$db->value('SELECT id FROM accounting_settings WHERE id=1')) {
                    $db->insert('accounting_settings',['id'=>1,'currency'=>'AFN','created_at'=>now()]);
                }
                $accounts=require ROOT.'/config/accounting_accounts.php';
                foreach ($accounts as $code=>$account) {
                    $existing=$db->one('SELECT * FROM accounting_accounts WHERE code=?',[(string)$code]);
                    if ($existing) {
                        if ($existing['section']!==$account['section']
                            || (int)$existing['is_cash']!==$account['is_cash']) {
                            throw new \RuntimeException('Existing chart conflicts with the starter chart.');
                        }
                        continue;
                    }
                    $db->insert('accounting_accounts',[
                        'code'=>(string)$code,...$account,'active'=>1,'created_at'=>now()
                    ]);
                }
                $db->insert('schema_migrations',['version'=>self::VERSION,'applied_at'=>now()]);
            });
        } finally {
            if ($mysql) $db->value('SELECT RELEASE_LOCK(?)',[$lock]);
        }
    }
}
