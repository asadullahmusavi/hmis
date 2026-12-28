<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli') exit;
echo 'PHP: '.PHP_VERSION.PHP_EOL;
$pass=version_compare(PHP_VERSION,'8.2.0','>=');
foreach(['pdo','pdo_mysql','openssl','session'] as $ext) {$ok=extension_loaded($ext);echo ($ok?'[OK] ':'[MISSING] ').$ext.PHP_EOL;$pass=$pass&&$ok;}
echo (is_writable(dirname(__DIR__).'/storage')?'[OK] ':'[MISSING] ').'storage writable'.PHP_EOL;
echo (is_file(dirname(__DIR__).'/.env')?'[OK] ':'[SETUP NEEDED] ').'.env'.PHP_EOL;
exit($pass?0:1);
