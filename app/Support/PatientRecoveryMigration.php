<?php
declare(strict_types=1);
namespace App\Support;

/** Additive, restart-safe upgrade. Existing records keep their IDs and data. */
final class PatientRecoveryMigration {
    public const VERSION='012_patient_recovery_visits';
    public static function ready():bool {
        return (bool)Database::get()->value('SELECT version FROM schema_migrations WHERE version=?',[self::VERSION]);
    }
    private static function hasColumn(Database $db,string $table,string $column):bool {
        if($db->driver==='sqlite'){
            foreach($db->all('PRAGMA table_info('.$table.')') as $field)
                if($field['name']===$column)return true;
            return false;
        }
        return (bool)$db->value('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',[$table,$column]);
    }
    public static function migrate():void {
        if(PHP_SAPI!=='cli')throw new \RuntimeException('Run the CLI migration.');
        PatientRegistryMigration::migrate();
        $db=Database::get();$mysql=$db->driver==='mysql';
        $lock='hmis_recovery_'.substr(hash('sha256',(string)env('DB_DATABASE')),0,32);
        if($mysql&&(int)$db->value('SELECT GET_LOCK(?,10)',[$lock])!==1)throw new \RuntimeException('Another patient recovery migration is running.');
        try {
            if(self::ready())return;
            $apply=static function()use($db):void {
                foreach([
                    ['patients','is_deleted','INTEGER NOT NULL DEFAULT 0 CHECK (is_deleted IN (0,1))'],
                    ['encounters','visit_started_at','DATETIME NULL'],
                    ['encounters','follow_up_date','DATE NULL'],
                ] as [$table,$column,$definition]){
                    if(!self::hasColumn($db,$table,$column))$db->raw('ALTER TABLE '.$table.' ADD COLUMN '.$column.' '.$definition);
                }
                if(!self::ready())$db->insert('schema_migrations',['version'=>self::VERSION,'applied_at'=>now()]);
            };
            // SQLite DDL is transactional. MySQL introspection permits a
            // restart after an interrupted nontransactional DDL statement.
            if($mysql)$apply();else $db->transaction($apply);
        }finally{if($mysql)$db->value('SELECT RELEASE_LOCK(?)',[$lock]);}
    }
}
