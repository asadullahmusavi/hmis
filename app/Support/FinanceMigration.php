<?php
declare(strict_types=1);
namespace App\Support;
final class FinanceMigration {
    public const VERSION='002_finance';
    public static function ready(): bool {
        return (bool)Database::get()->value('SELECT version FROM schema_migrations WHERE version=?',[self::VERSION]);
    }
    public static function run(): void {
        $db=Database::get();
        if(AccountingMigrator::ready()) throw new \RuntimeException('Reviewed accounting is active. The earlier finance migration is disabled.');
        if(self::ready()) return;
        if(!$db->value('SELECT version FROM schema_migrations WHERE version=?',['001_initial'])) throw new \RuntimeException('Install the core schema first.');
        $sql=file_get_contents(ROOT.'/database/002_finance.'.$db->driver.'.sql');
        foreach(explode(';',$sql) as $statement) if(trim($statement)!=='') $db->raw($statement);
        $db->transaction(function()use($db){
            foreach(require ROOT.'/config/finance_accounts.php' as [$code,$name,$kind,$cash,$control]) {
                if(!$db->value('SELECT id FROM finance_accounts WHERE code=?',[$code])) $db->insert('finance_accounts',['code'=>$code,'name'=>$name,'kind'=>$kind,'cash_account'=>$cash,'control_account'=>$control,'active'=>1]);
            }
            $db->insert('schema_migrations',['version'=>self::VERSION,'applied_at'=>now()]);
        });
    }
}
