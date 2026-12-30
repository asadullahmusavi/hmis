<?php
declare(strict_types=1);
// A new temporary database only; never use the configured HMIS database.
if(PHP_SAPI!=='cli')exit;
$file=sys_get_temp_dir().'/hmis-finance2030-'.bin2hex(random_bytes(12)).'.sqlite';
putenv('APP_ENV=testing');putenv('DEMO_MODE=true');putenv('DB_DRIVER=sqlite');
putenv('DB_DATABASE='.$file);putenv('APP_KEY='.base64_encode(random_bytes(32)));
require dirname(__DIR__).'/app/bootstrap.php';
require ROOT.'/database/DemoFinance2030.php';
use App\Support\{Database,Migrator,AccountingMigrator};
use App\Services\{AccountingLedger,AccountingReports,AccountingSources};
function expect2030(bool $pass,string $label):void{if(!$pass)throw new RuntimeException($label);}
try{
    Migrator::run();AccountingMigrator::run();$db=Database::get();
    $admin=$db->insert('users',['name'=>'Synthetic test administrator','email'=>'finance2030.test@example.test','role'=>'admin','active'=>1,'must_change_password'=>0,'password_hash'=>password_hash(bin2hex(random_bytes(20)),PASSWORD_DEFAULT),'created_at'=>now(),'updated_at'=>now()]);
    $patient=$db->insert('patients',['mrn'=>'DEMO-TEST','name'=>'Fictional test patient','sex'=>'female','province'=>'Kabul','preferred_language'=>'English','consent_status'=>'not_recorded','is_demo'=>1,'created_by'=>$admin,'created_at'=>now(),'updated_at'=>now()]);
    $_SESSION=['user_id'=>$admin,'auth_version'=>1];$original=$_SESSION;
    $result=DemoFinance2030::run();
    expect2030($result['months']===6&&$result['invoices']===48&&$result['payments']===36&&$result['expenses']===18,'Source counts');
    expect2030($result['supplier_bills']===6&&$result['supplier_payments']===4&&$result['budgets']===18&&$result['journals']===113,'Ledger and budget counts');
    expect2030($_SESSION===$original,'Original session restored');
    foreach(['paid'=>24,'partial'=>12,'unpaid'=>12]as$status=>$count)
        expect2030((int)$db->value('SELECT COUNT(*) FROM invoices WHERE status=?',[$status])===$count,'Invoice status '.$status);
    expect2030((int)$db->value("SELECT COUNT(*) FROM accounting_journals WHERE status='posted' AND prepared_by<>posted_by")===113,'Independent simulated approvals');
    expect2030((int)$db->value("SELECT COUNT(*) FROM users WHERE email LIKE 'demo.finance2030.%@example.test' AND active=1")===0,'Synthetic actors disabled');
    $start=(new DateTimeImmutable('first day of this month'))->modify('-5 months')->format('Y-m-d');$end=date('Y-m-d');
    $ledger=new AccountingLedger();$reports=new AccountingReports($ledger);$sources=new AccountingSources($ledger);
    foreach($reports->trialBalance($start,$end)['metrics']as$metric)
        if($metric['label']==='Difference')expect2030($metric['value']===0,'Balanced trial balance');
    expect2030(array_sum(array_column($sources->coverage($start,$end),'unposted_count'))===0,'New source documents fully posted');
    expect2030($sources->receivables($end)['ledger_difference']===0,'Patient receivables reconcile');
    expect2030(DemoFinance2030::run()===['already_seeded'=>true],'Seed idempotent');
    expect2030((int)$db->value('SELECT COUNT(*) FROM invoices')===48,'No duplicate invoice on rerun');
    $db->update('patients',$patient,['is_demo'=>0]);$blocked=false;
    try{DemoFinance2030::run();}catch(RuntimeException){$blocked=true;}
    expect2030($blocked,'Real-patient guard');
    echo "PASS 2030 training finance source, ledger, approval, reconciliation, and repeat-run checks\n";
}catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
finally{@unlink($file);}
