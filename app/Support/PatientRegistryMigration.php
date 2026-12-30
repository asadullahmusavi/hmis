<?php
declare(strict_types=1);
namespace App\Support;

final class PatientRegistryMigration {
    public const VERSION='011_patient_registry';
    public static function ready():bool {
        return (bool)Database::get()->value('SELECT version FROM schema_migrations WHERE version=?',[self::VERSION]);
    }
    public static function migrate():void {
        if(PHP_SAPI!=='cli')throw new \RuntimeException('Run the CLI migration.');
        TrashMigration::migrate();
        $db=Database::get();$mysql=$db->driver==='mysql';
        $lock='hmis_patient_registry_'.substr(hash('sha256',(string)env('DB_DATABASE')),0,24);
        if($mysql&&(int)$db->value('SELECT GET_LOCK(?,10)',[$lock])!==1)throw new \RuntimeException('Another registry migration is running.');
        try{
            if(self::ready())return;
            $sql=file_get_contents(ROOT.'/database/migrations/011_patient_registry.'.$db->driver.'.sql');
            if($sql===false)throw new \RuntimeException('Registry migration missing.');
            foreach(explode(';',$sql) as $statement)if(trim($statement)!=='')$db->raw($statement);
            $db->transaction(function()use($db):void{
                if(!self::ready())$db->insert('schema_migrations',['version'=>self::VERSION,'applied_at'=>now()]);
            });
        }finally{if($mysql)$db->value('SELECT RELEASE_LOCK(?)',[$lock]);}
    }
}
