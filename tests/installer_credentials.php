<?php
declare(strict_types=1);
/** Standalone tests; no configured database is read or written. No secrets printed. */
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__).'/app/Support/InstallerCredentials.php';
use App\Support\InstallerCredentials;
$passed = 0;
function credentialCheck(bool $ok, string $name): void {
    global $passed;
    if (!$ok) throw new RuntimeException($name);
    $passed++;
    echo "[PASS] $name\n";
}
function credentialReject(string $email, string $password, bool $generate = false): bool {
    try { InstallerCredentials::resolve($email, $password, $generate); }
    catch (RuntimeException) { return true; }
    return false;
}
try {
    foreach ([0, 6, 8, 11, 73, 100] as $length) {
        credentialCheck(credentialReject('admin@example.test', str_repeat('x', $length)), "Reject $length-byte password");
    }
    foreach ([12, 72] as $length) {
        $password = str_repeat('x', $length);
        credentialCheck(InstallerCredentials::resolve('admin@example.test', $password)['password'] === $password, "Accept $length-byte boundary without changing password");
    }
    credentialCheck(credentialReject('admin@example.test', str_repeat('x', 12)."\0"), 'Reject null byte');
    credentialCheck(credentialReject('invalid-email', '', true), 'Generation still requires a valid email');
    credentialCheck(InstallerCredentials::resolve(' ADMIN@EXAMPLE.TEST ', '', true)['email'] === 'admin@example.test', 'Trim and normalize email');
    $seen = []; $valid = true;
    for ($i = 0; $i < 256; $i++) {
        $password = InstallerCredentials::resolve('admin@example.test', 'short', true)['password'];
        $valid = $valid && strlen($password) === 32 && (bool)preg_match('/^[a-f0-9]{32}$/D', $password);
        $seen[$password] = true;
    }
    credentialCheck($valid, 'All 256 generated passwords are 32 printable ASCII bytes, overriding short input');
    credentialCheck(count($seen) === 256, 'Generated sample has no duplicate passwords');
    $hash = password_hash($password, PASSWORD_DEFAULT);
    credentialCheck(password_verify($password, $hash), 'Generated password verifies against the stored password hash');
    credentialCheck(!password_verify('wrong', $hash), 'Incorrect password does not verify');
    $unicode = str_repeat("\xD8\xA7", 6);
    credentialCheck(InstallerCredentials::resolve('admin@example.test', $unicode)['password'] === $unicode, 'Length is checked in UTF-8 bytes, not character count');
    echo "Installer credential checks: $passed passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, '[FAIL] '.$e->getMessage()."\n");
    exit(1);
}
