<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
require ROOT.'/database/DashboardTodaySeeder.php';
try {
    if(!in_array('--apply',$argv,true)){
        echo "PLAN ONLY: today's 24 fictional patients, 18 appointments, 8 admissions, 18 beds, 12 encounters, lab/imaging queues, 12 invoices and 9 receipts.\n";
        echo "Run with --apply only in an existing local DEMO_MODE=true database with no non-demo patients.\n";
        exit(0);
    }
    if(!is_file(ROOT.'/.env')&&env('APP_ENV')!=='testing')throw new RuntimeException('Existing .env required.');
    $result=DashboardTodaySeeder::run();
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
    echo "Synthetic training data only. No migrations, credential resets, or existing patient changes.\n";
} catch(Throwable $e){fwrite(STDERR,"Dashboard seed stopped: ".$e->getMessage()."\n");exit(1);}
