<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
require ROOT.'/database/DemoFinance2030.php';

try {
    DemoFinance2030::assertLocal();
    if(!is_file(ROOT.'/.env')&&env('APP_ENV')!=='testing')throw new RuntimeException('Existing .env is required.');
    $check=DemoFinance2030::check();
    if($check['seeded']){echo "2030 finance training data already added. No duplicate entries created.\n";exit(0);}
    if(!in_array('--apply',$argv,true)){
        echo "PLAN ONLY: six months of fictional training finance, up to 48 invoices, 36 receipts, 18 expenses, 6 supplier bills, 4 supplier settlements, 18 budget records and 113 posted vouchers.\n";
        echo "Only original DEMO patients will be used. Closed or partially overlapping periods are skipped. Existing records, budgets and credentials remain unchanged.\n";
        echo "Stop HMIS, back up the database and APP_KEY, then explicitly rerun with --apply. If needed, the additive accounting schema will be activated separately before the transactional seed.\n";
        exit(0);
    }
    if(!\App\Support\AccountingMigrator::ready())\App\Support\AccountingMigrator::run();
    $result=DemoFinance2030::run();
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
    echo "Training data only. No clinical or financial approval for real-world use.\n";
} catch(Throwable $error){
    fwrite(STDERR,"Finance training seed stopped: ".$error->getMessage()."\nNo existing source records were overwritten. If newly activated, the additive accounting schema may remain.\n");
    exit(1);
}
