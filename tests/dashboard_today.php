<?php
declare(strict_types=1);
// Isolated, disposable database. Never touches the configured hospital.
if(PHP_SAPI!=='cli')exit;
$file=sys_get_temp_dir().'/hmis-today-'.bin2hex(random_bytes(10)).'.sqlite';
putenv('APP_ENV=testing');putenv('DEMO_MODE=true');putenv('DB_DRIVER=sqlite');putenv('DB_DATABASE='.$file);
putenv('APP_KEY='.base64_encode(random_bytes(32)));
require dirname(__DIR__).'/app/bootstrap.php';
require ROOT.'/database/DashboardTodaySeeder.php';
use App\Support\{Database,Migrator};
use App\Services\CommandCenterService;
function dailyCheck(bool $ok,string $name):void{if(!$ok)throw new RuntimeException($name);echo "PASS ".$name."\n";}
$exit=0;
try {
    Migrator::run();\App\Support\PatientRecoveryMigration::migrate();$db=Database::get();
    $admin=$db->insert('users',['name'=>'Training administrator','email'=>'today.test@example.test',
        'password_hash'=>password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT),'role'=>'admin','active'=>1,
        'must_change_password'=>0,'created_at'=>now(),'updated_at'=>now()]);
    $existing=$db->insert('patients',['mrn'=>'DEMO-EXISTING','name'=>'Existing training record','sex'=>'unknown',
        'province'=>'Kabul','preferred_language'=>'Dari','consent_status'=>'not_recorded','is_demo'=>1,
        'created_at'=>now(),'updated_at'=>now()]);
    $before=$db->one('SELECT * FROM patients WHERE id=?',[$existing]);
    $_SESSION=['user_id'=>$admin,'auth_version'=>1];$session=$_SESSION;
    $seed=DashboardTodaySeeder::run();
    dailyCheck($seed['patients']===24&&$seed['appointments']===18&&$seed['invoices']===12&&$seed['payments']===9,'Daily source counts');
    dailyCheck($_SESSION===$session&&$before===$db->one('SELECT * FROM patients WHERE id=?',[$existing]),'Existing patient and session unchanged');
    dailyCheck((int)$db->value('SELECT COUNT(*) FROM patients')===25,'New patients only');
    dailyCheck((int)$db->value('SELECT COUNT(*) FROM encounters WHERE visit_started_at IS NOT NULL')===12&&(int)$db->value('SELECT COUNT(*) FROM encounters WHERE follow_up_date IS NOT NULL')===4,'Demo patient visits use new visit and follow-up fields');
    dailyCheck((int)$db->value("SELECT COUNT(*) FROM invoices WHERE status='paid'")===5&&(int)$db->value("SELECT COUNT(*) FROM invoices WHERE status='partial'")===4&&(int)$db->value("SELECT COUNT(*) FROM invoices WHERE status='unpaid'")===3,'Actual financial workflow status');
    dailyCheck((int)$db->value('SELECT SUM(paid_minor) FROM invoices')===(int)$db->value('SELECT SUM(amount_minor) FROM payments'),'Invoice and receipt balances reconcile');
    $data=(new CommandCenterService())->overview();
    dailyCheck($data['appointments']['total']===18&&$data['appointments']['arrived']===6,'Today appointment totals');
    dailyCheck($data['capacity']['occupied']===8&&$data['capacity']['available']===7&&$data['capacity']['cleaning']===3,'Actual bed capacity counts');
    $metricByKind=array_column($data['metrics'],null,'kind');
    dailyCheck(array_column($metricByKind['capacity']['comparison']['values'],'value')===[8,7,3,0],'Bed comparison represents the real current distribution');
    foreach(['appointments','admissions','finance'] as $kind){
        $series=$metricByKind[$kind]['comparison']['values'];
        dailyCheck(count($series)===7&&$series[6]['label']===date('Y-m-d'),'Seven dated values for '.$kind);
    }
    dailyCheck($metricByKind['appointments']['comparison']['values'][6]['value']===18&&$metricByKind['admissions']['comparison']['values'][6]['value']===8&&
        $metricByKind['finance']['comparison']['values'][6]['value']===(int)$db->value('SELECT SUM(amount_minor) FROM payments'),'Comparison endpoints equal recorded metric totals');
    dailyCheck(count($data['attention'])>=7&&$data['attention'][0]['tone']==='critical','Priority queues populated and recorded critical flag first');
    $queues=array_column($data['attention'],'count','url');
    dailyCheck(($queues['/modules/labs?status=resulted&flag=critical']??0)===1&&($queues['/modules/labs?status=resulted&flag=other']??0)===2&&
        !isset($queues['/modules/labs?status=resulted']),'Critical and other lab release queues are disjoint');
    dailyCheck(DashboardTodaySeeder::run()['already_seeded']===true&&(int)$db->value('SELECT COUNT(*) FROM invoices')===12,'Same-day rerun creates no duplicates');
    $db->update('patients',$existing,['is_demo'=>0]);
    $blocked=false;try{DashboardTodaySeeder::run();}catch(RuntimeException $e){$blocked=str_contains($e->getMessage(),'Non-demo patients');}
    dailyCheck($blocked&&(int)$db->value('SELECT COUNT(*) FROM patients')===25,'Non-demo patient safety gate');
    putenv('DEMO_MODE=false');$blocked=false;try{DashboardTodaySeeder::run();}catch(RuntimeException){$blocked=true;}
    dailyCheck($blocked,'Non-demo environment safety gate');
} catch(Throwable $e){fwrite(STDERR,"FAIL ".$e->getMessage()."\n");$exit=1;}
finally {if(is_file($file))unlink($file);}
exit($exit);
