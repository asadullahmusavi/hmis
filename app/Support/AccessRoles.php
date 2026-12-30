<?php
declare(strict_types=1);
namespace App\Support;

/** Curated built-in roles plus explicitly installed, least-privilege custom roles. */
final class AccessRoles
{
    public const VERSION='004_access_roles';
    public static function ready(): bool {
        return (bool)Database::get()->value('SELECT version FROM schema_migrations WHERE version=?',[self::VERSION]);
    }
    public static function builtins(): array { return require ROOT.'/config/permissions.php'; }
    public static function catalog(): array {
        $out=[];
        foreach(self::builtins() as $permissions) foreach($permissions as $p) {
            // User administration and unrestricted audit access remain administrator-only.
            // Legacy finance grants must not reactivate the superseded ledger.
            if($p==='*'||str_starts_with($p,'finance.')||in_array($p,['users.manage','audit.view','audit.export'],true))continue;
            $out[$p]=ucwords(str_replace(['.','_'],[' · ',' '],$p));
        }
        ksort($out);return $out;
    }
    public static function permissions(string $code): array {
        $builtins=self::builtins();
        if(isset($builtins[$code]))return $builtins[$code];
        if(!self::ready())return [];
        $role=Database::get()->one('SELECT permissions_json FROM access_roles WHERE code=? AND active=1',[$code]);
        if(!$role)return [];
        $permissions=json_decode($role['permissions_json'],true);
        if(!is_array($permissions))return [];
        // Intersect with the server-side registry even if the stored JSON was corrupted.
        return array_values(array_intersect(array_filter($permissions,'is_string'),array_keys(self::catalog())));
    }
    public static function valid(string $code): bool {
        if(isset(self::builtins()[$code]))return true;
        return self::ready()&&(bool)Database::get()->value('SELECT id FROM access_roles WHERE code=? AND active=1',[$code]);
    }
    public static function choices(): array {
        $result=[];
        foreach(array_keys(self::builtins()) as $code)$result[$code]=ucwords(str_replace('_',' ',$code));
        if(self::ready())foreach(Database::get()->all('SELECT code,label FROM access_roles WHERE active=1 ORDER BY label')as$role)$result[$role['code']]=$role['label'];
        return $result;
    }
    public static function migrate(): void {
        if(PHP_SAPI!=='cli')throw new \RuntimeException('Use the reviewed CLI migration.');
        $db=Database::get();
        if(!$db->value('SELECT version FROM schema_migrations WHERE version=?',['001_initial']))throw new \RuntimeException('Install the core HMIS schema first.');
        $mysql=$db->driver==='mysql';
        $lock='hmis_access_'.substr(hash('sha256',(string)env('DB_DATABASE')),0,32);
        if($mysql&&(int)$db->value('SELECT GET_LOCK(?,10)',[$lock])!==1)throw new \RuntimeException('Another access migration is running.');
        try {
            if(self::ready())return;
            $sql=file_get_contents(ROOT.'/database/migrations/004_access_roles.'.$db->driver.'.sql');
            if($sql===false)throw new \RuntimeException('Access migration file is missing.');
            $db->raw($sql);
            $db->transaction(function()use($db):void {
                if(!self::ready())$db->insert('schema_migrations',['version'=>self::VERSION,'applied_at'=>now()]);
            });
        } finally { if($mysql)$db->value('SELECT RELEASE_LOCK(?)',[$lock]); }
    }
}
