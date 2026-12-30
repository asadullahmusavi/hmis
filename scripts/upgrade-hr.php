<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
try{
    if(!in_array('--apply',$argv,true)){echo "Plan: create three additive HR tables and a migration marker. Existing staff and accounting data will not be altered. Back up before applying.\n";exit;}
    if(env('APP_ENV')==='production')throw new RuntimeException('Use a reviewed production migration procedure.');
    \App\Support\HrMigrator::migrate();
    echo "Employee management schema ready. Existing records preserved.\n";
}catch(Throwable $e){fwrite(STDERR,"HR upgrade stopped: ".$e->getMessage()."\n");exit(1);}
