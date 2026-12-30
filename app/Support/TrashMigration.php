<?php
declare(strict_types=1);
namespace App\Support;

/** Additive CLI-only migration; never changes active catalog records. */
final class TrashMigration {
    public const VERSION='010_catalog_trash';
    public static function ready(): bool {
        return (bool)Database::get()->value('SELECT version FROM schema_migrations WHERE version=?',[self::VERSION]);
    }
    public static function migrate(): void {
        if(PHP_SAPI!=='cli') throw new \RuntimeException('Run the CLI migration.');
        $db=Database::get();
        if(!$db->value('SELECT version FROM schema_migrations WHERE version=?',['001_initial']))throw new \RuntimeException('Install HMIS first.');
        $mysql=$db->driver==='mysql';
        $lock='hmis_trash_'.substr(hash('sha256',(string)env('DB_DATABASE')),0,32);
        if($mysql&&(int)$db->value('SELECT GET_LOCK(?,10)',[$lock])!==1)throw new \RuntimeException('Another trash migration is running.');
        try {
            if(self::ready())return;
            $sql=file_get_contents(ROOT.'/database/migrations/010_catalog_trash.'.$db->driver.'.sql');
            if($sql===false)throw new \RuntimeException('Trash migration missing.');
            $db->raw($sql);
            $db->transaction(function()use($db):void {
                if(!self::ready())$db->insert('schema_migrations',['version'=>self::VERSION,'applied_at'=>now()]);
            });
        }finally{if($mysql)$db->value('SELECT RELEASE_LOCK(?)',[$lock]);}
    }
}
