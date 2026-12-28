<?php
declare(strict_types=1);
namespace App\Support;
final class Security {
    public static function start(): void {
        if(session_status()!==PHP_SESSION_ACTIVE) {
            ini_set('session.use_strict_mode','1'); ini_set('session.use_only_cookies','1');
            session_name('sehat_session');
            session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>env('SESSION_SECURE')==='true','httponly'=>true,'samesite'=>'Lax']);
            session_start();
        }
        if(isset($_SESSION['last_active']) && time()-(int)$_SESSION['last_active']>1800) {
            $_SESSION=[]; session_regenerate_id(true);
        }
        $_SESSION['last_active']=time();
        header('X-Content-Type-Options: nosniff'); header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer'); header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
        header('Cache-Control: no-store, private');
        if(env('SESSION_SECURE')==='true') header('Strict-Transport-Security: max-age=31536000');
    }
    public static function token(): string { return $_SESSION['_csrf'] ??= bin2hex(random_bytes(32)); }
    public static function verify(): void {
        $token=$_POST['_csrf'] ?? '';
        if(!is_string($token)||!hash_equals(self::token(),$token)) {http_response_code(419); throw new ValidationException(['Your session token expired. Reload the form and try again.']);}
    }
    public static function requestKey(): string { return bin2hex(random_bytes(24)); }
    public static function encrypt(?string $value): ?string {
        if($value===null || $value==='') return null;
        $key=base64_decode((string)env('APP_KEY',''),true);
        if($key===false || strlen($key)!==32) throw new \RuntimeException('A 32-byte APP_KEY is required.');
        $nonce=random_bytes(12); $tag=''; $cipher=openssl_encrypt($value,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$nonce,$tag);
        if($cipher===false) throw new \RuntimeException('Encryption failed.');
        return base64_encode($nonce.$tag.$cipher);
    }
    public static function decrypt(?string $value): string {
        if(!$value) return ''; $raw=base64_decode($value,true); $key=base64_decode((string)env('APP_KEY',''),true);
        if($raw===false || strlen($raw)<28 || $key===false || strlen($key)!==32) return '[unavailable]';
        $plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16));
        return $plain===false ? '[unavailable]' : $plain;
    }
}
