<?php
declare(strict_types=1);
namespace App\Support;
final class FingerprintMigrator
{
    public const VERSION='007_fingerprint_attendance';
    public static function ready():bool
    {return (bool)Database::get()->value('SELECT version FROM schema_migrations WHERE version=?',[self::VERSION]);}
    public static function migrate():void
    {
        if(PHP_SAPI!=='cli')throw new \RuntimeException('Use CLI migration.');
        if(!HrMigrator::ready())throw new \RuntimeException('Apply HR migration first.');
        $db=Database::get();$mysql=$db->driver==='mysql';$lock='hmis_fp_'.substr(hash('sha256',(string)env('DB_DATABASE')),0,32);
        if($mysql&&(int)$db->value('SELECT GET_LOCK(?,10)',[$lock])!==1)throw new \RuntimeException('Attendance migration is busy.');
        try{
            if(self::ready())return;
            $sql=file_get_contents(ROOT.'/database/migrations/007_fingerprint_attendance.'.$db->driver.'.sql');
            if($sql===false)throw new \RuntimeException('Fingerprint migration file missing.');
            $apply=static function()use($db,$sql):void{
                if(self::ready())return;
                foreach(explode(';',$sql) as $stmt)if(trim($stmt)!=='')$db->raw($stmt);
                $db->insert('schema_migrations',['version'=>self::VERSION,'applied_at'=>now()]);
            };
            if($mysql)$apply();else $db->transaction($apply);
        }finally{if($mysql)$db->value('SELECT RELEASE_LOCK(?)',[$lock]);}
    }
}
