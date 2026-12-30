<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
try{
    if(env('APP_ENV')==='production')throw new RuntimeException('Use a reviewed production migration procedure.');
    \App\Support\PatientRegistryMigration::migrate();
    echo "Patient registry and Trash ready. No existing patient was changed or removed.\n";
}catch(Throwable $e){fwrite(STDERR,"Patient registry upgrade stopped: ".$e->getMessage()."\n");exit(1);}
