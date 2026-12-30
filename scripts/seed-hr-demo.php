<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
use App\Support\{Database,HrMigrator,Auth};
use App\Services\EmployeeManagement as HR;
try{
    if(!in_array('--apply',$argv,true)||env('DEMO_MODE')!=='true'||env('APP_ENV')==='production')
        throw new RuntimeException('Use --apply only in an isolated local DEMO_MODE=true database. No real employee identities or paid transactions are created.');
    if(!HrMigrator::ready())throw new RuntimeException('Apply HR migration first.');
    $db=Database::get();$admin=$db->one("SELECT id,auth_version FROM users WHERE role='admin' AND active=1 ORDER BY id LIMIT 1");
    if(!$admin)throw new RuntimeException('An active administrator is required.');
    $_SESSION=['user_id'=>(int)$admin['id'],'auth_version'=>(int)$admin['auth_version']];
    $period=(new DateTimeImmutable('first day of last month'))->format('Y-m-d');$end=HR::end($period);$hr=new HR();
    $db->transaction(function()use($db,$hr,$period,$end):void{
        foreach([['HR-DEMO-001','Training employee — Nurse','Nurse','28000'],['HR-DEMO-002','Training employee — Reception','Receptionist','22000'],['HR-DEMO-003','Training employee — Lab','Laboratory technician','32000']] as [$code,$name,$job,$salary]){
            if($db->value('SELECT id FROM staff WHERE staff_code=?',[$code]))continue;
            $id=$db->insert('staff',['staff_code'=>$code,'name'=>$name,'job_title'=>$job,'started_on'=>$period,'status'=>'active','created_at'=>now(),'updated_at'=>now(),'created_by'=>Auth::id()]);
            $contract=$hr->contract(['staff_id'=>$id,'starts_on'=>$period,'ends_on'=>$end,'contract_type'=>'fixed_term','salary'=>$salary,'terms'=>'Fictional training contract, not an actual employment agreement.']);
            $hr->contractAction($contract,'sign',['version'=>1,'confirm'=>'1','signed_on'=>$period]);
            for($i=0;$i<5;$i++){
                $day=(new DateTimeImmutable($period))->modify('+'.$i.' days')->format('Y-m-d');
                $hr->attendance(['staff_id'=>$id,'work_date'=>$day,'status'=>$i===4?'leave':'present','check_in'=>$i===4?'':$day.'T08:00','check_out'=>$i===4?'':$day.'T16:00','notes'=>'Synthetic training record.']);
            }
            $hr->payroll(['staff_id'=>$id,'month'=>substr($period,0,7),'allowance'=>'500','deduction'=>'0','adjustment_reason'=>'Example training allowance.']);
        }
    });
    echo "Synthetic HR records ready for month ".substr($period,0,7).". No paid payroll created.\n";
}catch(Throwable $e){fwrite(STDERR,"HR demo seeding stopped: ".$e->getMessage()."\n");exit(1);}
