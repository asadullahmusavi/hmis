<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
try {
    if(env('APP_ENV')==='production')throw new RuntimeException('Use a reviewed production migration procedure.');
    \App\Support\TrashMigration::migrate();
    echo "Catalog Trash is ready. No active records were deleted or changed.\n";
}catch(Throwable $e){fwrite(STDERR,"Trash upgrade stopped: ".$e->getMessage()."\n");exit(1);}
