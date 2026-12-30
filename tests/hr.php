<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
$file=sys_get_temp_dir().'/hmis-hr-'.bin2hex(random_bytes(12)).'.sqlite';
putenv('APP_ENV=testing');putenv('DB_DRIVER=sqlite');putenv('DB_DATABASE='.$file);putenv('APP_KEY='.base64_encode(random_bytes(32)));
require dirname(__DIR__).'/app/bootstrap.php';
use App\Support\{Database,Migrator,HrMigrator,ValidationException};
use App\Services\EmployeeManagement as HR;
function check(bool $condition,string $label):void{if(!$condition)throw new RuntimeException($label);echo "PASS $label\n";}
function rejects(callable $fn,string $label):void{try{$fn();}catch(ValidationException $e){http_response_code(200);echo "PASS $label\n";return;}throw new RuntimeException('Accepted: '.$label);}
try{
    Migrator::run();$db=Database::get();HrMigrator::migrate();HrMigrator::migrate();check(HrMigrator::ready(),'Idempotent migration');
    $actors=[];foreach(['admin','finance_controller','doctor'] as $role)$actors[$role]=$db->insert('users',['name'=>'Test '.$role,'email'=>$role.'@example.test','password_hash'=>password_hash('Synthetic-only-test-password',PASSWORD_DEFAULT),'role'=>$role,'active'=>1,'auth_version'=>1,'must_change_password'=>0,'created_at'=>now(),'updated_at'=>now()]);
    $_SESSION=['user_id'=>$actors['admin'],'auth_version'=>1];
    $hr=new HR();$period=(new DateTimeImmutable('first day of last month'))->format('Y-m-d');$end=HR::end($period);$month=substr($period,0,7);
    $staff=$db->insert('staff',['name'=>'Synthetic employee','staff_code'=>'TEST-HR-001','job_title'=>'Nurse','started_on'=>$period,'status'=>'active','created_at'=>now(),'updated_at'=>now(),'created_by'=>$actors['admin']]);
    $data=['staff_id'=>$staff,'starts_on'=>$period,'ends_on'=>$end,'contract_type'=>'fixed_term','salary'=>'25000.25','terms'=>'Synthetic test terms'];
    $contract=$hr->contract($data);$hr->contractAction($contract,'sign',['version'=>1,'confirm'=>'1','signed_on'=>$period]);
    $overlap=$hr->contract($data);rejects(fn()=>$hr->contractAction($overlap,'sign',['version'=>1,'confirm'=>'1','signed_on'=>$period]),'Overlapping signed contract rejected');
    $a=['staff_id'=>$staff,'work_date'=>$period,'status'=>'present','check_in'=>$period.'T08:00','check_out'=>$period.'T16:00','notes'=>'Test'];
    $attendance=$hr->attendance($a);rejects(fn()=>$hr->attendance($a),'Duplicate attendance rejected');
    $p=['staff_id'=>$staff,'month'=>$month,'allowance'=>'100.10','deduction'=>'50.05','adjustment_reason'=>'Test adjustment'];
    $payroll=$hr->payroll($p);$r=$hr->get('payroll',$payroll);
    check((int)$r['net_minor']===2505030,'Exact payroll arithmetic');check((int)$r['worked_minutes']===480,'Attendance linked to payroll');
    rejects(fn()=>$hr->payroll($p),'Duplicate payroll rejected');
    rejects(fn()=>$hr->payrollAction($payroll,'approve',['version'=>1,'confirm'=>'1']),'Self-approval rejected');
    $hr->attendance(array_replace($a,['check_out'=>$period.'T17:00','version'=>1]),$attendance);
    $_SESSION['user_id']=$actors['finance_controller'];rejects(fn()=>$hr->payrollAction($payroll,'approve',['version'=>1,'confirm'=>'1']),'Stale attendance snapshot rejected');
    $_SESSION['user_id']=$actors['admin'];$hr->payroll($p+['version'=>1],$payroll);
    $_SESSION['user_id']=$actors['finance_controller'];$hr->payrollAction($payroll,'approve',['version'=>2,'confirm'=>'1']);
    $_SESSION['user_id']=$actors['admin'];rejects(fn()=>$hr->attendance($a+['version'=>2],$attendance),'Approved month attendance locked');
    $_SESSION['user_id']=$actors['finance_controller'];$hr->payrollAction($payroll,'pay',['version'=>3,'confirm'=>'1','payment_date'=>date('Y-m-d'),'payment_reference'=>'TEST-PAID']);
    check($hr->get('payroll',$payroll)['status']==='paid','Payment workflow');
    rejects(fn()=>$hr->payrollAction($payroll,'pay',['version'=>4,'confirm'=>'1','payment_date'=>date('Y-m-d'),'payment_reference'=>'DUPLICATE']),'Double payment rejected');
    $_SESSION['user_id']=$actors['doctor'];rejects(fn()=>$hr->get('payroll',$payroll),'Unauthorized salary access rejected');
    echo "HR tests completed.\n";
}catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}finally{@unlink($file);}
