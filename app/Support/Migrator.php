<?php
declare(strict_types=1);
namespace App\Support;
final class Migrator {
    public static function run(): void {
        $db=Database::get();
        $db->raw('CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(80) PRIMARY KEY, applied_at DATETIME NOT NULL)');
        if($db->value('SELECT version FROM schema_migrations WHERE version=?',['001_initial'])) return;
        $sql=file_get_contents(ROOT.'/database/schema.'.$db->driver.'.sql');
        $sql=preg_replace('/^--.*$/m','',$sql);
        foreach(explode(';',$sql) as $stmt) {
            if(!trim($stmt)) continue;
            try {$db->raw($stmt);} catch(\Throwable $e) {
                // Re-running an interrupted MySQL install is safe only for an already-created index.
                if(!str_starts_with(trim($stmt),'CREATE INDEX') || !str_contains($e->getMessage(),'Duplicate key name')) throw $e;
            }
        }
        $db->insert('schema_migrations',['version'=>'001_initial','applied_at'=>now()]);
    }
}
