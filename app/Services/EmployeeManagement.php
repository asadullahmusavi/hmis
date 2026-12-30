<?php
declare(strict_types=1);
namespace App\Services;

use App\Support\{Auth,Audit,Database,HrMigrator,AccountingInput as Input,Validator,ValidationException};

/** HR writes share a staff-row lock, preventing concurrent contract, attendance
 * and payroll operations for the same employee from bypassing business rules.
 * Money is stored as integer AFN minor units, never floating-point values.
 */
final class EmployeeManagement
{
    public const ATTENDANCE=['present','absent','leave','holiday','off'];
    public const CONTRACT_TYPES=['permanent','fixed_term','part_time','consultant'];
    public const TABLES=['attendance'=>'hr_attendance','contracts'=>'hr_contracts','payroll'=>'hr_payroll'];
    private Database $db;
    public function __construct(){$this->db=Database::get();}
    private function fail(string $message):never{throw new ValidationException([$message]);}
    public static function period(mixed $month):string
    {
        if(!is_string($month)||!preg_match('/^\d{4}-\d{2}$/D',$month))throw new ValidationException(['Choose a valid payroll month.']);
        return Input::date($month.'-01');
    }
    public static function end(string $period):string{return (new \DateTimeImmutable($period))->format('Y-m-t');}
    public static function permission(string $tab):string{return match($tab){'attendance'=>'hr.attendance.view','contracts'=>'hr.contracts.view','payroll'=>'hr.payroll.view',default=>'hr.view'};}
    private function requireAccess(string $permission):void
    {
        Auth::require('hr.view');Auth::require($permission);
        if(!HrMigrator::ready())$this->fail('Apply the employee management migration first.');
    }
    private function staff(int $id):array
    {
        $r=$this->db->one('SELECT * FROM staff WHERE id=?'.$this->db->lock(),[$id]);
        if(!$r)$this->fail('Employee not found.');
        return $r;
    }
    private function row(string $tab,int $id,bool $lock=false):array
    {
        $table=self::TABLES[$tab]??throw new \InvalidArgumentException('Unknown HR tab.');
        $r=$this->db->one('SELECT * FROM '.$table.' WHERE id=?'.($lock?$this->db->lock():''),[$id]);
        if(!$r)$this->fail('HR record not found.');
        return $r;
    }
    public function get(string $tab,int $id):array
    {
        $this->requireAccess(self::permission($tab));return $this->row($tab,$id);
    }
    private function version(array $row,array $input):void
    {
        if(Input::id($input['version']??null,'Record version')!==(int)$row['record_version'])
            $this->fail('This record changed. Reload it before continuing.');
    }
    private function update(string $tab,array $row,array $data,string $action):void
    {
        $this->db->update(self::TABLES[$tab],(int)$row['id'],$data+['record_version'=>(int)$row['record_version']+1,'updated_at'=>now()]);
        Audit::log($action,self::TABLES[$tab],(int)$row['id'],array_keys($data));
    }
    private function insert(string $tab,array $data):int
    {
        $id=$this->db->insert(self::TABLES[$tab],$data+['created_by'=>Auth::id(),'created_at'=>now(),'updated_at'=>now()]);
        Audit::log('create',self::TABLES[$tab],$id,array_keys($data));return $id;
    }
    private function identity(array $staff):array
    {
        return ['staff_id'=>(int)$staff['id'],'employee_name'=>$staff['name'],'employee_code'=>$staff['staff_code'],'job_title'=>$staff['job_title']];
    }
    public function contract(array $input):int
    {
        $this->requireAccess('hr.contracts.write');Auth::require('hr.contracts.view');
        $staffId=Input::id($input['staff_id']??null,'Employee');
        [$start,$end]=Input::range($input['starts_on']??null,$input['ends_on']??null);
        $type=Input::choice($input['contract_type']??null,self::CONTRACT_TYPES,'contract type');
        $salary=Input::amount($input['salary']??null);
        if($salary<=0)$this->fail('Monthly salary must be greater than zero.');
        $terms=Input::text($input,'terms',4000);
        return $this->db->transaction(function()use($staffId,$start,$end,$type,$salary,$terms):int{
            $s=$this->staff($staffId);
            if($s['started_on']&&$start<$s['started_on'])$this->fail('Contract starts before the recorded employment start.');
            if($s['status']==='inactive'&&$end>=date('Y-m-d'))$this->fail('Reactivate this employee before adding a current contract.');
            return $this->insert('contracts',$this->identity($s)+['contract_type'=>$type,'starts_on'=>$start,'ends_on'=>$end,'salary_minor'=>$salary,'terms'=>$terms,'status'=>'draft']);
        });
    }
    public function contractAction(int $id,string $action,array $input):void
    {
        $this->requireAccess('hr.contracts.write');Auth::require('hr.contracts.view');
        // Resolve the immutable staff ID before beginning the write transaction.
        // The first in-transaction operation locks the employee row.
        $initial=$this->row('contracts',$id);
        $this->db->transaction(function()use($id,$action,$input,$initial):void{
            $this->staff((int)$initial['staff_id']);
            $r=$this->row('contracts',$id,true);$this->version($r,$input);
            if($r['status']!=='draft')$this->fail('Only draft contracts can be signed or cancelled.');
            if($action==='cancel'){$this->update('contracts',$r,['status'=>'cancelled'],'cancel');return;}
            if($action!=='sign')$this->fail('Unknown contract action.');
            Input::confirm($input,'Confirm that the contract was actually signed.');
            $signed=Input::postingDate($input['signed_on']??null);
            if($signed>$r['ends_on'])$this->fail('Signature date cannot be after the contract ends.');
            if($this->db->value("SELECT id FROM hr_contracts WHERE staff_id=? AND status='signed' AND starts_on<=? AND ends_on>=?",[$r['staff_id'],$r['ends_on'],$r['starts_on']]))
                $this->fail('A signed contract already covers part of these dates.');
            $this->update('contracts',$r,['status'=>'signed','signed_on'=>$signed,'signed_by'=>Auth::id()],'sign');
        });
    }
    public function attendance(array $input,?int $id=null):int
    {
        $this->requireAccess('hr.attendance.write');Auth::require('hr.attendance.view');
        $staffId=Input::id($input['staff_id']??null,'Employee');
        $day=Input::postingDate($input['work_date']??null);
        $status=Input::choice($input['status']??null,self::ATTENDANCE,'attendance status');
        $in=$out=null;$minutes=0;
        if($status==='present'){
            $in=Validator::date($input['check_in']??null,true);$out=Validator::date($input['check_out']??null,true);
            $minutes=(int)((strtotime($out)-strtotime($in))/60);
            if(substr($in,0,10)!==$day||$minutes<=0||$minutes>1440||$out>now())
                $this->fail('Enter a completed shift beginning on the work date, lasting no more than 24 hours.');
        }elseif(($input['check_in']??'')!==''||($input['check_out']??'')!==''){
            $this->fail('Clear check-in and check-out for non-working attendance statuses.');
        }
        $notes=Input::text($input,'notes',500,false);
        return $this->db->transaction(function()use($staffId,$day,$status,$in,$out,$minutes,$notes,$id,$input):int{
            $s=$this->staff($staffId);
            if($s['started_on']&&$day<$s['started_on'])$this->fail('Attendance predates employment.');
            $period=substr($day,0,7).'-01';
            if($this->db->value("SELECT id FROM hr_payroll WHERE staff_id=? AND period_start=? AND status IN ('approved','paid')",[$staffId,$period]))
                $this->fail('Attendance is locked for an approved or paid payroll month.');
            $old=$this->db->one('SELECT * FROM hr_attendance WHERE staff_id=? AND work_date=?'.$this->db->lock(),[$staffId,$day]);
            if($status==='present'&&$this->db->value("SELECT id FROM hr_attendance WHERE staff_id=? AND status='present' AND check_in<? AND check_out>? AND id<>?",[$staffId,$out,$in,$id??0]))
                $this->fail('This shift overlaps another recorded working interval.');
            if($id!==null&&$old&&FingerprintAttendance::attendanceSource($id,(int)$old['record_version'])!=='Manual'){
                if(!$notes||$notes===($old['notes']??null))$this->fail('Enter a new correction reason before changing fingerprint-linked attendance.');
            }
            $data=['status'=>$status,'check_in'=>$in,'check_out'=>$out,'worked_minutes'=>$minutes,'notes'=>$notes,'updated_by'=>Auth::id()];
            if($id!==null){
                if(!$old||(int)$old['id']!==$id)$this->fail('Employee and date cannot be changed on an existing attendance record.');
                $this->version($old,$input);$this->update('attendance',$old,$data,'update');return $id;
            }
            if($old)$this->fail('Attendance already exists for this employee and date. Edit the existing record.');
            if($s['status']==='inactive')$this->fail('New attendance cannot be recorded for an inactive employee.');
            return $this->insert('attendance',['staff_id'=>$staffId,'work_date'=>$day]+$data);
        });
    }
    public function attendanceSummary(int $staffId,string $period):array
    {
        $rows=$this->db->all('SELECT id,work_date,status,check_in,check_out,worked_minutes,record_version FROM hr_attendance WHERE staff_id=? AND work_date>=? AND work_date<=? ORDER BY work_date',[$staffId,$period,self::end($period)]);
        $out=['present_days'=>0,'absent_days'=>0,'leave_days'=>0,'holiday_days'=>0,'off_days'=>0,'worked_minutes'=>0];
        foreach($rows as $r){$out[$r['status'].'_days']++;$out['worked_minutes']+=(int)$r['worked_minutes'];}
        // Use only stable string values so SQLite and MySQL integer fetch modes agree.
        $normalized=array_map(static fn($r)=>array_map(static fn($v)=>(string)$v,$r),$rows);
        $out['attendance_fingerprint']=hash('sha256',json_encode($normalized,JSON_THROW_ON_ERROR));
        return $out;
    }
    private function payableContract(int $staffId,string $period):array
    {
        $rows=$this->db->all("SELECT * FROM hr_contracts WHERE staff_id=? AND status='signed' AND starts_on<=? AND ends_on>=? ORDER BY starts_on",[$staffId,self::end($period),$period]);
        if(count($rows)!==1||$rows[0]['starts_on']>$period||$rows[0]['ends_on']<self::end($period))
            $this->fail('Payroll requires one signed contract covering the whole month. Partial or multiple contracts require separate HR review.');
        return $rows[0];
    }
    public function payroll(array $input,?int $id=null):int
    {
        $this->requireAccess('hr.payroll.prepare');Auth::require('hr.payroll.view');
        $staffId=Input::id($input['staff_id']??null,'Employee');$period=self::period($input['month']??null);
        if($period>date('Y-m-01'))$this->fail('Future payroll months are not supported.');
        $allowance=Input::amountOrZero($input['allowance']??null);$deduction=Input::amountOrZero($input['deduction']??null);
        $reason=Input::text($input,'adjustment_reason',500,$allowance>0||$deduction>0);
        return $this->db->transaction(function()use($staffId,$period,$allowance,$deduction,$reason,$id,$input):int{
            $s=$this->staff($staffId);$contract=$this->payableContract($staffId,$period);
            $old=$this->db->one('SELECT * FROM hr_payroll WHERE staff_id=? AND period_start=?'.$this->db->lock(),[$staffId,$period]);
            $base=(int)$contract['salary_minor'];$net=$base+$allowance-$deduction;
            if($net<0||$net>Input::MAX_MINOR)$this->fail('Net salary must be non-negative and within the supported amount limit.');
            $data=$this->identity($s)+['contract_id'=>(int)$contract['id'],'period_start'=>$period,'base_minor'=>$base,'allowance_minor'=>$allowance,'deduction_minor'=>$deduction,'net_minor'=>$net,'adjustment_reason'=>$reason]+$this->attendanceSummary($staffId,$period);
            if($id!==null){
                if(!$old||(int)$old['id']!==$id||$old['status']!=='draft')$this->fail('Only the original draft payroll can be edited.');
                $this->version($old,$input);
                // The final preparer must not be the approver.
                $this->update('payroll',$old,$data+['created_by'=>Auth::id()],'prepare');return $id;
            }
            if($old)$this->fail('Payroll already exists for this employee and month. Open the existing record.');
            return $this->insert('payroll',$data+['status'=>'draft']);
        });
    }
    public function payrollAction(int $id,string $action,array $input):void
    {
        if(!in_array($action,['approve','pay'],true))$this->fail('Unknown payroll action.');
        $this->requireAccess('hr.payroll.'.$action);Auth::require('hr.payroll.view');
        Input::confirm($input,'Confirm the reviewed payroll action.');
        $initial=$this->row('payroll',$id);
        $this->db->transaction(function()use($id,$action,$input,$initial):void{
            $this->staff((int)$initial['staff_id']);
            $r=$this->row('payroll',$id,true);$this->version($r,$input);
            if($action==='approve'){
                if($r['status']!=='draft')$this->fail('Only draft payroll can be approved.');
                if((int)$r['created_by']===Auth::id())$this->fail('A different authorized user must approve this payroll.');
                if(self::end($r['period_start'])>=date('Y-m-d'))$this->fail('Approve payroll only after the month has ended.');
                $contract=$this->payableContract((int)$r['staff_id'],$r['period_start']);
                if(\App\Support\FingerprintMigrator::ready()&&$this->db->value("SELECT id FROM hr_fingerprint_punches WHERE staff_id=? AND status='pending' AND occurred_at>=? AND occurred_at<?",[$r['staff_id'],$r['period_start'],(new \DateTimeImmutable(self::end($r['period_start'])))->modify('+1 day')->format('Y-m-d')]))
                    $this->fail('Mapped fingerprint punches are still pending for this month. Ask HR to review or exclude them before payroll approval.');
                $summary=$this->attendanceSummary((int)$r['staff_id'],$r['period_start']);
                if($summary['attendance_fingerprint']!==$r['attendance_fingerprint']||(int)$contract['id']!==(int)$r['contract_id']||(int)$contract['salary_minor']!==(int)$r['base_minor'])
                    $this->fail('Attendance or contract changed. Refresh and review the draft before approval.');
                $this->update('payroll',$r,['status'=>'approved','approved_by'=>Auth::id(),'approved_at'=>now()],'approve');return;
            }
            if($r['status']!=='approved')$this->fail('Only approved payroll can be recorded as paid.');
            $day=Input::postingDate($input['payment_date']??null);
            if($day<$r['period_start'])$this->fail('Payment cannot predate the payroll month.');
            $reference=Input::text($input,'payment_reference',100);
            $this->update('payroll',$r,['status'=>'paid','paid_by'=>Auth::id(),'paid_at'=>now(),'payment_date'=>$day,'payment_reference'=>$reference],'record_payment');
        });
    }
    public function listing(string $tab,string $period,?int $staffId,string $q,int $page):array
    {
        $this->requireAccess(self::permission($tab));
        $table=self::TABLES[$tab]??throw new \InvalidArgumentException('Unknown HR list.');
        $where=['1=1'];$p=[];
        if($staffId){$where[]='r.staff_id=?';$p[]=$staffId;}
        if($q!==''){$where[]='(s.name LIKE ? OR s.staff_code LIKE ? OR s.job_title LIKE ?)';array_push($p,...array_fill(0,3,'%'.$q.'%'));}
        if($tab==='attendance'){$where[]='r.work_date BETWEEN ? AND ?';array_push($p,$period,self::end($period));}
        if($tab==='payroll'){$where[]='r.period_start=?';$p[]=$period;}
        // Contract history stays visible across months; attendance and payroll use the month filter.
        $from=' FROM '.$table.' r JOIN staff s ON s.id=r.staff_id WHERE '.implode(' AND ',$where);
        $count=(int)$this->db->value('SELECT COUNT(*)'.$from,$p);
        $page=min($page,max(1,(int)ceil($count/25)));
        $rows=$this->db->all('SELECT r.*,s.name AS current_name,s.staff_code AS current_code'.$from.' ORDER BY r.id DESC LIMIT 25 OFFSET '.(($page-1)*25),$p);
        return compact('rows','count','page');
    }
}
