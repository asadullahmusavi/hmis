<?php
declare(strict_types=1);
namespace App\Support;

/** First-install credentials only; this class never resets existing accounts. */
final class InstallerCredentials
{
    /** @return array{email:string,password:string} */
    public static function resolve(string $email, string $password, bool $generate = false): array
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('Enter a valid administrator email, or pass -AdminEmail to setup-xampp.ps1.');
        }
        // 16 random bytes become 32 printable ASCII characters (128 bits of entropy).
        // Generate inside PHP so no password travels in a command-line argument.
        if ($generate) $password = bin2hex(random_bytes(16));
        $length = strlen($password);
        if ($length < 12 || $length > 72 || str_contains($password, "\0")) {
            throw new \RuntimeException('Administrator password must contain 12-72 bytes and no null characters. Use at least 12 English letters/numbers/symbols, or run setup-xampp.ps1 -GeneratePassword.');
        }
        return ['email' => $email, 'password' => $password];
    }
}
