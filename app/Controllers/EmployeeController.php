<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Services\{EmployeeManagement as HR,PrintDocuments};
use App\Support\{Auth,Audit,Database,HrMigrator,AccountingInput as Input,PrintCenter,ValidationException,View};

final class EmployeeController
{
    public function dispatch(string $method,string $path):void
    {
        Auth::require('hr.view');
        $db=Database::get();$service=new HR();
        if(!HrMigrator::ready()){
            if($method!=='GET')throw new ValidationException(['Apply the HR schema upgrade first.']);
            View::render('hr/setup',['title'=>'Employee management','active'=>'hr']);return;
        }
        if($method==='GET'&&preg_match('#^/hr/print/(employee|attendance|contracts|payroll)/([1-9][0-9]{0,17})$#',$path,$m)){
            $this->print($m[1],(int)$m[2]);return;
        }
        if($method==='GET'&&preg_match('#^/hr/report/(attendance|payroll)$#',$path,$m)){
            $this->report($m[1]);return;
        }
        $tab=$path==='/hr'?'overview':substr($path,4);
        if(!in_array($tab,['overview','attendance','contracts','payroll'],true)){
            http_response_code(404);throw new ValidationException(['Unknown employee management page.']);
        }
        Auth::require(HR::permission($tab));
        if($method==='POST'&&$tab!=='overview'){
            $id=Input::optionalId($_POST['id']??null,'Record');
            $action=Input::choice($_POST['action']??null,['save','sign','cancel','approve','pay'],'HR action');
            try{
                if($tab==='attendance'&&$action==='save')$service->attendance($_POST,$id);
                elseif($tab==='contracts'&&$action==='save'&&$id===null)$service->contract($_POST);
                elseif($tab==='contracts'&&$id!==null&&in_array($action,['sign','cancel'],true))$service->contractAction($id,$action,$_POST);
                elseif($tab==='payroll'&&$action==='save')$service->payroll($_POST,$id);
                elseif($tab==='payroll'&&$id!==null&&in_array($action,['approve','pay'],true))$service->payrollAction($id,$action,$_POST);
                else throw new ValidationException(['Invalid HR action.']);
                $_SESSION['flash']='Employee record saved.';
            }catch(ValidationException $e){
                if(http_response_code()===403)throw $e;
                $_SESSION['errors']=$e->errors;
                // Preserve only scalar draft fields. Never persist a confirmation.
                if($action==='save')$_SESSION['old']=array_filter(array_intersect_key($_POST,array_flip(['staff_id','work_date','status','check_in','check_out','notes','contract_type','starts_on','ends_on','salary','terms','month','allowance','deduction','adjustment_reason'])),'is_string');
                $month=is_string($_POST['month']??null)&&preg_match('/^\d{4}-\d{2}$/D',$_POST['month'])?$_POST['month']:date('Y-m');
                redirect('/hr/'.$tab.'?'.http_build_query(['month'=>$month]+($id&&$action==='save'?['edit'=>$id]:[])));
            }
            $month=is_string($_POST['month']??null)&&preg_match('/^\d{4}-\d{2}$/D',$_POST['month'])?$_POST['month']:date('Y-m');
            if($tab==='attendance'&&is_string($_POST['work_date']??null))$month=substr($_POST['work_date'],0,7);
            redirect('/hr/'.$tab.'?'.http_build_query(['month'=>$month]));
        }
        if($method!=='GET'){http_response_code(405);throw new ValidationException(['Method not allowed.']);}
        $period=HR::period($_GET['month']??date('Y-m'));
        $staffId=Input::optionalId($_GET['employee']??null,'Employee');
        $q=is_string($_GET['q']??null)?trim(substr($_GET['q'],0,150)):'';
        $page=Input::page($_GET['page']??null);
        $staff=$db->all('SELECT s.id,s.name,s.staff_code,s.job_title,s.status,d.name AS department FROM staff s LEFT JOIN departments d ON d.id=s.department_id ORDER BY s.name,s.id');
        $stats=['employees'=>count($staff),'active'=>0,'on_leave'=>0,'inactive'=>0];
        foreach($staff as $s)if(isset($stats[$s['status']]))$stats[$s['status']]++;
        if(Auth::can('hr.attendance.view'))$stats['present_today']=(int)$db->value("SELECT COUNT(*) FROM hr_attendance WHERE work_date=? AND status='present'",[date('Y-m-d')]);
        if(Auth::can('hr.contracts.view'))$stats['expiring']=(int)$db->value("SELECT COUNT(*) FROM hr_contracts WHERE status='signed' AND ends_on>=? AND ends_on<=?",[date('Y-m-d'),date('Y-m-d',strtotime('+30 days'))]);
        if(Auth::can('hr.payroll.view'))$stats['draft_payroll']=(int)$db->value("SELECT COUNT(*) FROM hr_payroll WHERE period_start=? AND status='draft'",[$period]);
        $rows=[];$count=0;$edit=null;$summary=null;
        if($tab!=='overview'){
            extract($service->listing($tab,$period,$staffId,$q,$page),EXTR_OVERWRITE);
            $editId=Input::optionalId($_GET['edit']??null,'Edit record');
            if($editId){
                if(!in_array($tab,['attendance','payroll'],true))throw new ValidationException(['This record cannot be edited.']);
                Auth::require($tab==='attendance'?'hr.attendance.write':'hr.payroll.prepare');
                $edit=$service->get($tab,$editId);
                if($tab==='payroll'&&$edit['status']!=='draft')throw new ValidationException(['Approved payroll is locked.']);
            }
            if($tab==='attendance'&&$staffId)$summary=$service->attendanceSummary($staffId,$period);
        }
        Audit::log('list','hr_'.$tab);
        View::render('hr/index',compact('tab','period','staffId','staff','stats','q','rows','count','page','edit','summary')+['title'=>'Employee management','active'=>'hr']);
    }
    private function report(string $tab):void
    {
        $permission=HR::permission($tab);Auth::require($permission);
        $period=HR::period($_GET['month']??date('Y-m'));$end=HR::end($period);
        $employee=Input::optionalId($_GET['employee']??null,'Employee');
        $db=Database::get();
        $staff=$employee?$db->one('SELECT name,staff_code FROM staff WHERE id=?',[$employee]):null;
        if($employee&&!$staff)throw new ValidationException(['Employee not found.']);
        $kind=$tab==='attendance'?'employee-attendance-register':'employee-payroll-register';
        $doc=['kind'=>$kind,'title'=>\App\Support\PrintSettings::TYPES[$kind],'reference'=>substr($period,0,7),'status'=>'Recorded snapshot','meta'=>['Month'=>substr($period,0,7),'Employee scope'=>$staff?$staff['name'].' · '.$staff['staff_code']:'All employees'],'sections'=>[],'totals'=>[],'notes'=>[],'signatures'=>['Prepared by'=>'','Reviewed by'=>'']];
        if($tab==='attendance'){
            $rows=$db->all('SELECT a.work_date,s.staff_code,s.name,a.status,a.check_in,a.check_out,a.worked_minutes,a.id,a.record_version FROM hr_attendance a JOIN staff s ON s.id=a.staff_id WHERE a.work_date BETWEEN ? AND ?'.($employee?' AND a.staff_id=?':'').' ORDER BY s.staff_code,a.work_date LIMIT 501',$employee?[$period,$end,$employee]:[$period,$end]);
            if(count($rows)>500)throw new ValidationException(['This register exceeds 500 records. Select an employee before printing.']);
            $doc['sections'][]=PrintDocuments::table('Recorded attendance',['Code','Employee','Date','Status','Check-in','Check-out','Minutes','Source'],array_map(static fn($r)=>[$r['staff_code'],$r['name'],$r['work_date'],$r['status'],$r['check_in'],$r['check_out'],$r['worked_minutes'],\App\Services\FingerprintAttendance::attendanceSource((int)$r['id'],(int)$r['record_version'])],$rows),[6]);
            $doc['totals']=['Recorded entries'=>(string)count($rows),'Worked minutes'=>(string)array_sum(array_column($rows,'worked_minutes'))];
            $doc['notes'][]='Unrecorded dates are not assumed absent. Only the selected scope is included.';
        }else{
            $rows=$db->all('SELECT employee_code,employee_name,base_minor,allowance_minor,deduction_minor,net_minor,status FROM hr_payroll WHERE period_start=?'.($employee?' AND staff_id=?':'').' ORDER BY employee_code LIMIT 501',$employee?[$period,$employee]:[$period]);
            if(count($rows)>500)throw new ValidationException(['This register exceeds 500 records. Select an employee before printing.']);
            $doc['sections'][]=PrintDocuments::table('Recorded payroll',['Code','Employee','Base AFN','Allowances AFN','Deductions AFN','Net AFN','Status'],array_map(static fn($r)=>[$r['employee_code'],$r['employee_name'],Input::display((int)$r['base_minor']),Input::display((int)$r['allowance_minor']),Input::display((int)$r['deduction_minor']),Input::display((int)$r['net_minor']),$r['status']],$rows),[2,3,4,5]);
            $totals=['draft'=>0,'approved'=>0,'paid'=>0];foreach($rows as $r)$totals[$r['status']]+=(int)$r['net_minor'];
            $doc['totals']=['Draft net'=>money($totals['draft']),'Approved unpaid net'=>money($totals['approved']),'Recorded paid net'=>money($totals['paid'])];
            $doc['notes'][]='Draft and approved amounts are not payment receipts. This register does not post accounting transactions.';
        }
        $doc['notes'][]='Snapshot generated at preview time. Reopen the source report for updated records.';
        PrintCenter::show($doc,['hr.view',$permission],'/hr/'.$tab.'?'.http_build_query(['month'=>substr($period,0,7),'employee'=>$employee]),null,['start'=>$period,'end'=>$end,'employee'=>$employee]);
    }
    private function print(string $tab,int $id):void
    {
        $db=Database::get();$service=new HR();$permissions=['hr.view',HR::permission($tab)];
        if($tab==='employee')Auth::require('staff.view');
        foreach($permissions as $p)Auth::require($p);
        $kind=match($tab){'employee'=>'employee-profile','attendance'=>'employee-attendance','contracts'=>'employee-contract','payroll'=>'employee-payslip'};
        $table=$tab==='employee'?'staff':HR::TABLES[$tab];
        $r=$tab==='employee'?$db->one('SELECT * FROM staff WHERE id=?',[$id]):$service->get($tab,$id);
        if(!$r)throw new ValidationException(['Employee record not found.']);
        $doc=['kind'=>$kind,'title'=>\App\Support\PrintSettings::TYPES[$kind],'reference'=>'HR-'.$id,'status'=>ucwords(str_replace('_',' ',$r['status'])),'meta'=>[],'sections'=>[],'totals'=>[],'notes'=>[],'signatures'=>[]];
        if($tab==='employee'){
            $permissions[]='staff.view';
            $doc['meta']=['Employee'=>$r['name'],'Employee code'=>$r['staff_code'],'Job title'=>$r['job_title'],'Department'=>$r['department_id']?$db->value('SELECT name FROM departments WHERE id=?',[$r['department_id']]):'Not assigned','Started on'=>$r['started_on']];
        }elseif($tab==='attendance'){
            $staff=$db->one('SELECT name,staff_code FROM staff WHERE id=?',[$r['staff_id']]);
            $doc['meta']=['Employee'=>$staff['name'],'Employee code'=>$staff['staff_code'],'Work date'=>$r['work_date']];
            $doc['sections'][]=PrintDocuments::table('Recorded shift',['Check-in','Check-out','Worked minutes'],[[$r['check_in'],$r['check_out'],$r['worked_minutes']]]);
            if($r['notes'])$doc['sections'][]=['title'=>'Recorded notes','text'=>$r['notes']];
            $doc['meta']['Attendance source']=\App\Services\FingerprintAttendance::attendanceSource($id,(int)$r['record_version']);
            $doc['notes'][]='Recorded attendance only; not independent proof of biometric verification.';
        }else{
            $doc['meta']=['Employee'=>$r['employee_name'],'Employee code'=>$r['employee_code'],'Job title'=>$r['job_title']];
            if($tab==='contracts'){
                $doc['meta']+=['Type'=>ucwords(str_replace('_',' ',$r['contract_type'])),'Start'=>$r['starts_on'],'End'=>$r['ends_on'],'Signed on'=>$r['signed_on']];
                $doc['totals']=['Monthly salary'=>money($r['salary_minor'])];$doc['sections'][]=['title'=>'Recorded employment terms','text'=>$r['terms']];
                $doc['notes'][]=$r['status']==='signed'?'Copy of recorded contract details; no digital signature is implied.':'Not an executed employment contract.';
                $doc['signatures']=['Employee'=>$r['employee_name'],'Authorized hospital representative'=>''];
            }else{
                $doc['meta']+=['Payroll month'=>substr($r['period_start'],0,7),'Contract reference'=>'HR-'.$r['contract_id'],'Approved at'=>$r['approved_at'],'Payment date'=>$r['payment_date'],'Payment reference'=>$r['payment_reference']];
                $doc['sections'][]=PrintDocuments::table('Attendance summary',['Present','Absent','Leave','Holiday','Off','Worked minutes'],[[$r['present_days'],$r['absent_days'],$r['leave_days'],$r['holiday_days'],$r['off_days'],$r['worked_minutes']]]);
                $doc['totals']=['Base salary'=>money($r['base_minor']),'Allowances'=>money($r['allowance_minor']),'Deductions'=>money($r['deduction_minor']),'Net salary'=>money($r['net_minor'])];
                if($r['adjustment_reason'])$doc['sections'][]=['title'=>'Recorded adjustment reason','text'=>$r['adjustment_reason']];
                $doc['notes'][]=$r['status']==='paid'?'Copy of recorded payment; not proof of external settlement.':'NOT PAID — not a receipt or authorization to transfer money.';
                $doc['signatures']=['Employee'=>$r['employee_name'],'Payroll reviewer'=>''];
            }
        }
        if(str_starts_with((string)($r['employee_code']??$r['staff_code']??$staff['staff_code']??''),'HR-DEMO-'))$doc['sample']=true;
        PrintCenter::show($doc,$permissions,$tab==='employee'?'/modules/staff/'.$id:'/hr/'.$tab,$id,['version'=>$r['record_version']],[$table,$id,$r['record_version']]);
    }
}
