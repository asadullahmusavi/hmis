<?php
declare(strict_types=1);
namespace App\Support;
final class I18n {
    public static function locale(): string { $l=$_SESSION['locale']??env('APP_LOCALE','en');return in_array($l,['en','fa','ps'],true)?$l:'en'; }
    public static function get(string $key): string {
        static $translations=null;
        $translations??=require ROOT.'/config/translations.php';
        return $translations[self::locale()][$key]??$key;
    }
}
