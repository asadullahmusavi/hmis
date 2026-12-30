<?php
declare(strict_types=1);
namespace App\Support;

/** Offline recovery requires operating-system access to the application and its database. */
final class AdminRecovery {
    public static function reset(string $email,#[\SensitiveParameter] string $password): void {
        if(PHP_SAPI!=='cli')throw new \RuntimeException('Administrator recovery is CLI-only.');
        $credentials=InstallerCredentials::resolve($email,$password);
        $db=Database::get();
        $db->transaction(function()use($db,$credentials):void {
            $db->one('SELECT version FROM schema_migrations WHERE version=?'.$db->lock(),['001_initial']);
            $u=$db->one('SELECT * FROM users WHERE email=?'.$db->lock(),[$credentials['email']]);
            if(!$u||$u['role']!=='admin'||(int)$u['active']!==1)throw new \RuntimeException('No active administrator matches that email. No account was changed or created.');
            if(password_verify($credentials['password'],$u['password_hash']))throw new \RuntimeException('Choose a new temporary password.');
            $db->update('users',(int)$u['id'],['password_hash'=>password_hash($credentials['password'],PASSWORD_DEFAULT),'auth_version'=>(int)$u['auth_version']+1,'must_change_password'=>1,'updated_at'=>now()]);
            Audit::record(null,'password_reset_cli','users',(int)$u['id'],['password_hash','auth_version','must_change_password']);
        });
    }
}
