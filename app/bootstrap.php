<?php
declare(strict_types=1);
define('ROOT', dirname(__DIR__));
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = ROOT.'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) require $file;
    }
});
if (is_file(ROOT.'/.env')) {
    foreach (file(ROOT.'/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key); $value = trim($value);
        if (strlen($value) >= 2 && (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'")))) {
            $value = substr($value, 1, -1);
        }
        if (getenv($key) === false) putenv($key.'='.$value);
    }
}
function env(string $key, mixed $default = null): mixed { $v = getenv($key); return $v === false ? $default : $v; }
date_default_timezone_set((string)env('APP_TIMEZONE', 'Asia/Kabul'));
function initial(string $name): string { preg_match('/^./us',trim($name),$m); return strtoupper($m[0] ?? '?'); }
function e(mixed $value): string { return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function url(string $path = ''): string { return '/'.ltrim($path, '/'); }
function redirect(string $path): never { header('Location: '.url($path), true, 303); exit; }
function now(): string { return date('Y-m-d H:i:s'); }
function money(int|string|null $minor): string { return number_format((int)$minor / 100, 2).' AFN'; }
function t(string $key): string { return \App\Support\I18n::get($key); }
function csrf(): string { return '<input type="hidden" name="_csrf" value="'.e(\App\Support\Security::token()).'">'; }
function badge_tone(mixed $value): string {
    return match((string)($value ?? '')) {
        'active','completed','available','paid','released','verified','signed','approved','received','discharged' => 'green',
        'cancelled','critical','expired','void','quarantined','out_of_service' => 'red',
        'pending','scheduled','ordered','collected','draft','low','in_progress','occupied','unpaid','partial','urgent','cleaning' => 'amber',
        default => 'blue'
    };
}
function badge(mixed $value): string {
    $text=(string)($value??'');
    return '<span class="badge '.badge_tone($text).'">'.e(t(ucwords(str_replace('_',' ',$text)))).'</span>';
}
function icon(string $name, string $class = ''): string {
    $paths = require ROOT.'/config/icons.php';
    return '<svg class="icon '.e($class).'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.($paths[$name] ?? $paths['grid']).'</svg>';
}
