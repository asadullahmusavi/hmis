<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
try {
    if(!in_array('--apply',$argv,true)){echo "Plan: create access_roles and record migration 004_access_roles. No existing users, permissions, passwords or finance records are changed. Back up the database before applying. Run with --apply after review.\n";exit;}
    if(env('APP_ENV')==='production')throw new RuntimeException('Use a reviewed production migration procedure.');
    \App\Support\AccessRoles::migrate();echo "Custom role schema ready. Existing records preserved.\n";
} catch(Throwable $e){fwrite(STDERR,"Access upgrade stopped: ".$e->getMessage()."\n");exit(1);}
