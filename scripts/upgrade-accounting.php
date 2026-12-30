<?php
declare(strict_types=1);

// No web access. The explicit --apply flag is an operator decision.
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/app/bootstrap.php';

try {
    if (env('APP_ENV')==='production') {
        throw new RuntimeException('Use a reviewed production migration procedure, not this evaluation script.');
    }
    if (!is_file(ROOT.'/.env') && env('APP_ENV')!=='testing') {
        throw new RuntimeException('Existing .env is required.');
    }
    if (!in_array('--apply',$argv,true)) {
        echo "Finance migration plan: create eleven new finance tables, indexes and starter chart.\n";
        echo "No legacy records will be altered or imported. No credentials will be reset.\n";
        echo "Back up and review the existing database before using --apply.\n";
        exit(0);
    }
    \App\Support\AccountingMigrator::run();
    echo "Finance schema is ready. No historical transactions have been posted.\n";
} catch (Throwable $error) {
    fwrite(STDERR,"Finance migration stopped: ".$error->getMessage()."\n");
    exit(1);
}
