<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
try{
    if(!in_array('--apply',$argv,true)){echo "Plan: add fingerprint devices, mappings and punch history. Existing records are preserved. Back up first.\n";exit;}
    if(env('APP_ENV')==='production')throw new RuntimeException('Use a reviewed production migration procedure.');
    \App\Support\HrMigrator::migrate();\App\Support\FingerprintMigrator::migrate();
    echo "Fingerprint attendance schema ready. Existing records preserved.\n";
}catch(Throwable $e){fwrite(STDERR,"Fingerprint upgrade stopped: ".$e->getMessage()."\n");exit(1);}
