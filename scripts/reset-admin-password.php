<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
try {
    // No password argument or environment variable: receive a bounded UTF-8 JSON message over stdin.
    $raw=stream_get_contents(STDIN,8193);
    if($raw===false||strlen($raw)>8192)throw new RuntimeException('Invalid recovery request.');
    $payload=json_decode($raw,true,512,JSON_THROW_ON_ERROR);unset($raw);
    if(!is_array($payload)||!is_string($payload['email']??null)||!is_string($payload['password']??null))throw new RuntimeException('Use scripts/reset-admin-password.ps1.');
    \App\Support\AdminRecovery::reset($payload['email'],$payload['password']);unset($payload);
    echo "Administrator password reset. All existing sessions were revoked. Change this temporary password at the next sign-in. Existing sign-in rate limits remain in place.\n";
} catch(Throwable $e){fwrite(STDERR,"Administrator recovery failed: ".$e->getMessage()."\n");exit(1);}
