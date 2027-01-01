<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
try {
    if(env('APP_ENV')==='production')throw new RuntimeException('Use a reviewed production migration procedure.');
    \App\Support\PatientRecoveryMigration::migrate();
    echo "Patient recovery and visit fields ready. No existing records were deleted.\n";
}catch(Throwable $e){fwrite(STDERR,"Patient recovery upgrade stopped: ".$e->getMessage()."\n");exit(1);}
