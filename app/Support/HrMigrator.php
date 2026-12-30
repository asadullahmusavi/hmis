<?php
declare(strict_types=1);
namespace App\Support;

final class HrMigrator
{
    public const VERSION='006_employee_management';
    public static function ready():bool
    {
        return (bool)Database::get()->value('SELECT version FROM schema_migrations WHERE version=?',[self::VERSION]);
    }
    public static function migrate():void
    {
        if(PHP_SAPI!=='cli')throw new \RuntimeException('Run the HR upgrade from CLI.');
        $db=Database::get();
        if(!$db->value('SELECT version FROM schema_migrations WHERE version=?',['001_initial']))
            throw new \RuntimeException('Install the core HMIS schema first.');
        $mysql=$db->driver==='mysql';
        $lock='hmis_hr_'.substr(hash('sha256',(string)env('DB_DATABASE')),0,32);
        if($mysql&&(int)$db->value('SELECT GET_LOCK(?,10)',[$lock])!==1)
            throw new \RuntimeException('Another HR migration is running.');
        try {
            if(self::ready())return;
            $sql=file_get_contents(ROOT.'/database/migrations/006_employee_management.'.$db->driver.'.sql');
            if($sql===false)throw new \RuntimeException('HR migration is missing.');
            $apply=static function()use($db,$sql):void {
                if(self::ready())return;
                foreach(explode(';',$sql) as $statement)if(trim($statement)!=='')$db->raw($statement);
                $db->insert('schema_migrations',['version'=>self::VERSION,'applied_at'=>now()]);
            };
            if($mysql)$apply();else $db->transaction($apply);
        } finally {if($mysql)$db->value('SELECT RELEASE_LOCK(?)',[$lock]);}
    }
}
