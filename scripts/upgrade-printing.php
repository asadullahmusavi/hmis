<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
try{
    if(!in_array('--apply',$argv,true)){echo "Plan: add print_settings and migration marker. No existing clinical, financial or account records will be changed. Back up the database first; use --apply to proceed.\n";exit;}
    if(env('APP_ENV')==='production')throw new RuntimeException('Use a reviewed production migration procedure.');
    \App\Support\PrintSettings::migrate();
    echo "Print settings schema ready. Existing data preserved.\n";
}catch(Throwable $e){fwrite(STDERR,"Print upgrade stopped: ".$e->getMessage()."\n");exit(1);}
