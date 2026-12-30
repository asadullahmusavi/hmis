<?php
declare(strict_types=1);
namespace App\Support;
final class Auth {
    private static ?array $user=null;
    public static function user(): ?array {
        if(!isset($_SESSION['user_id'])) return null;
        $u=Database::get()->one('SELECT * FROM users WHERE id=? AND active=1',[(int)$_SESSION['user_id']]);
        if(!$u || (int)($_SESSION['auth_version'] ?? 0)!==(int)$u['auth_version'] || !AccessRoles::valid($u['role'])) return null;
        return $u;
    }
    public static function id(): ?int {return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;}
    public static function can(string $permission): bool {
        $u=self::user(); if(!$u) return false;
        return $u['role']==='admin' || in_array($permission,AccessRoles::permissions($u['role']),true);
    }
    public static function require(string $permission): void {
        if(!self::can($permission)) {Audit::record(self::user() ? self::id():null,'access_denied','authorization',null,[$permission]);http_response_code(403); throw new ValidationException(['You do not have permission for this action.']);}
    }
    public static function attempt(string $email,string $password): bool {
        $db=Database::get(); $email=strtolower(trim($email));
        $emailKey=hash('sha256',$email); $ip=substr($_SERVER['REMOTE_ADDR'] ?? 'cli',0,45); $cutoff=date('Y-m-d H:i:s',time()-900);
        $attempts=(int)$db->value('SELECT COUNT(*) FROM login_attempts WHERE created_at>? AND success=0 AND (email_hash=? OR ip_address=?)',[$cutoff,$emailKey,$ip]);
        if($attempts>=8) throw new ValidationException(['Too many sign-in attempts. Try again after 15 minutes.']);
        $u=$db->one('SELECT * FROM users WHERE email=? AND active=1',[$email]);
        $hash=$u['password_hash'] ?? '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
        $ok=password_verify($password,$hash) && $u!==null && AccessRoles::valid($u['role']);
        $db->insert('login_attempts',['email_hash'=>$emailKey,'ip_address'=>$ip,'success'=>$ok ? 1:0,'created_at'=>now()]);
        if(!$ok) {Audit::record(null,'login_failed','authentication');return false;}
        session_regenerate_id(true); $_SESSION['user_id']=(int)$u['id']; $_SESSION['auth_version']=(int)$u['auth_version']; $_SESSION['_csrf']=bin2hex(random_bytes(32));
        if(password_needs_rehash($u['password_hash'],PASSWORD_DEFAULT)) $db->update('users',(int)$u['id'],['password_hash'=>password_hash($password,PASSWORD_DEFAULT)]);
        Audit::log('login','users',(int)$u['id']); return true;
    }
    /** Step-up authentication for privileged changes, with the login attempt limiter. */
    public static function reauthenticate(string $password): void {
        $u=self::user();if(!$u)throw new ValidationException(['Sign in again.']);
        $db=Database::get();$key=hash('sha256',strtolower($u['email']));
        $ip=substr($_SERVER['REMOTE_ADDR']??'cli',0,45);$cutoff=date('Y-m-d H:i:s',time()-900);
        if((int)$db->value('SELECT COUNT(*) FROM login_attempts WHERE created_at>? AND success=0 AND (email_hash=? OR ip_address=?)',[$cutoff,$key,$ip])>=8)throw new ValidationException(['Too many verification attempts. Try again after 15 minutes.']);
        if(!password_verify($password,$u['password_hash'])){
            $db->insert('login_attempts',['email_hash'=>$key,'ip_address'=>$ip,'success'=>0,'created_at'=>now()]);
            Audit::log('reauth_failed','authentication',(int)$u['id']);
            throw new ValidationException(['Your current administrator password is incorrect.']);
        }
    }
    public static function logout(): void {Audit::log('logout','users',self::id()); $_SESSION=[]; session_regenerate_id(true);}
}
