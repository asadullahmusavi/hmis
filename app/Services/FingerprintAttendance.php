<?php
declare(strict_types=1);
namespace App\Services;
use App\Support\{Auth,Audit,Database,FingerprintMigrator,AccountingInput as Input,ValidationException};

/** Vendor-neutral terminal register. Fingerprint enrollment/matching stays
 * on the terminal. Never accept biometric images, templates or raw payloads.
 */
final class FingerprintAttendance
{
    public const FIELDS=['event_id','terminal_user_id','occurred_at','direction','verification'];
    public const MAX_EVENTS=200;
    private Database $db;
    public function __construct(){$this->db=Database::get();}
    private function fail(string $message):never{throw new ValidationException([$message]);}
    private function access(string $permission):void
    {
        Auth::require('hr.view');Auth::require('hr.attendance.view');Auth::require('hr.fingerprint.view');Auth::require($permission);
        if(!FingerprintMigrator::ready())$this->fail('Apply the fingerprint attendance upgrade first.');
    }
    private static function code(mixed $v,string $label):string
    {
        if(!is_string($v)||!preg_match('/^[A-Za-z0-9._:-]{1,64}$/D',$v))throw new ValidationException([$label.' must be 1–64 ASCII letters, digits, dots, underscores, colons or hyphens.']);
        return strtoupper($v);
    }
    private function device(int $id):array
    {
        $r=$this->db->one('SELECT * FROM hr_fingerprint_devices WHERE id=?'.$this->db->lock(),[$id]);
        if(!$r)$this->fail('Device not found.');return $r;
    }
    private function staff(int $id):array
    {
        $r=$this->db->one('SELECT id,status,started_on FROM staff WHERE id=?'.$this->db->lock(),[$id]);
        if(!$r)$this->fail('Employee not found.');return $r;
    }
    private function reauth(array $input):void
    {
        $p=$input['current_password']??null;
        if(!is_string($p)||strlen($p)>1024)$this->fail('Enter your current password.');
        Auth::reauthenticate($p);
    }
    public function register(array $input):array
    {
        $this->access('hr.fingerprint.manage');$this->reauth($input);
        $code=self::code($input['code']??null,'Device code');$name=Input::text($input,'name',120);$location=Input::text($input,'location',120,false);$token=bin2hex(random_bytes(32));
        $id=$this->db->transaction(function()use($code,$name,$location,$token):int{
            if($this->db->value('SELECT id FROM hr_fingerprint_devices WHERE code=?',[$code]))$this->fail('Device code already registered.');
            $id=$this->db->insert('hr_fingerprint_devices',['code'=>$code,'name'=>$name,'location'=>$location,'token_hash'=>hash('sha256',$token),'active'=>1,'created_by'=>Auth::id(),'created_at'=>now(),'updated_at'=>now()]);
            Audit::log('create','hr_fingerprint_devices',$id,['code','name','location']);return $id;
        });
        return compact('id','code','token');
    }
    public function rotate(int $id,array $input):array
    {
        $this->access('hr.fingerprint.manage');$this->reauth($input);$token=bin2hex(random_bytes(32));
        return $this->db->transaction(function()use($id,$token):array{
            $r=$this->device($id);if(!(int)$r['active'])$this->fail('Enable this device first.');
            $this->db->update('hr_fingerprint_devices',$id,['token_hash'=>hash('sha256',$token),'updated_at'=>now()]);
            Audit::log('rotate_credential','hr_fingerprint_devices',$id);
            return ['id'=>$id,'code'=>$r['code'],'token'=>$token];
        });
    }
    public function setActive(int $id,array $input):void
    {
        $this->access('hr.fingerprint.manage');$this->reauth($input);
        $active=(int)Input::choice($input['active']??null,['0','1'],'device status');
        $this->db->transaction(function()use($id,$active):void{
            $r=$this->device($id);if((int)$r['active']===$active)return;
            $data=['active'=>$active,'updated_at'=>now()];
            if(!$active)$data['token_hash']=hash('sha256',random_bytes(32));
            $this->db->update('hr_fingerprint_devices',$id,$data);Audit::log($active?'enable':'disable','hr_fingerprint_devices',$id);
        });
    }
    public function map(array $input):void
    {
        $this->access('hr.fingerprint.manage');$d=Input::id($input['device_id']??null,'Device');$s=Input::id($input['staff_id']??null,'Employee');$terminal=self::code($input['terminal_user_id']??null,'Terminal user ID');
        Input::confirm($input,'Confirm the enrolled terminal ID belongs to this employee.');
        $this->db->transaction(function()use($d,$s,$terminal):void{
            $device=$this->device($d);$staff=$this->staff($s);
            if(!(int)$device['active']||$staff['status']==='inactive')$this->fail('Choose an enabled device and a current employee.');
            if($this->db->value('SELECT id FROM hr_fingerprint_mappings WHERE device_id=? AND terminal_user_id=?',[$d,$terminal]))$this->fail('Terminal ID already registered or revoked. Historical IDs cannot be reassigned.');
            if($this->db->value('SELECT id FROM hr_fingerprint_mappings WHERE device_id=? AND staff_id=? AND active=1',[$d,$s]))$this->fail('Employee already has an active ID on this device.');
            $id=$this->db->insert('hr_fingerprint_mappings',['device_id'=>$d,'terminal_user_id'=>$terminal,'staff_id'=>$s,'active'=>1,'created_by'=>Auth::id(),'created_at'=>now()]);
            Audit::log('create','hr_fingerprint_mappings',$id,['device_id','staff_id','terminal_user_id']);
        });
    }
    public function revokeMapping(int $id,array $input):void
    {
        $this->access('hr.fingerprint.manage');Input::confirm($input,'Confirm revocation of this terminal ID.');
        $initial=$this->db->one('SELECT device_id FROM hr_fingerprint_mappings WHERE id=?',[$id]);
        if(!$initial)$this->fail('Mapping not found.');
        $this->db->transaction(function()use($id,$initial):void{
            $this->device((int)$initial['device_id']);
            $r=$this->db->one('SELECT * FROM hr_fingerprint_mappings WHERE id=?'.$this->db->lock(),[$id]);
            if(!(int)$r['active'])return;
            $this->db->update('hr_fingerprint_mappings',$id,['active'=>0,'revoked_by'=>Auth::id(),'revoked_at'=>now()]);
            Audit::log('revoke','hr_fingerprint_mappings',$id);
        });
    }
    private static function event(array $r):array
    {
        $keys=array_keys($r);sort($keys);$expected=self::FIELDS;sort($expected);
        if($keys!==$expected)throw new ValidationException(['Each event must contain exactly the five supported fields.']);
        $eventId=self::code($r['event_id'],'Event ID');$terminal=self::code($r['terminal_user_id'],'Terminal user ID');
        $direction=Input::choice($r['direction'],['in','out'],'punch direction');$verification=Input::choice($r['verification'],['fingerprint'],'verification method');
        $time=$r['occurred_at'];
        if(!is_string($time)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-](?:0[0-9]|1[0-4]):[0-5][0-9])$/D',$time))throw new ValidationException(['Timestamp needs seconds and explicit UTC offset, e.g. 2026-01-15T08:00:00+04:30.']);
        if(str_ends_with($time,'Z'))$time=substr($time,0,-1).'+00:00';
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP',$time);
        if(!$date||$date->format('Y-m-d\TH:i:sP')!==$time||abs($date->getOffset())>14*3600||$date->getTimestamp()>time()||$date->format('Y')<'2000')throw new ValidationException(['Invalid or future terminal timestamp.']);
        return ['event_id'=>$eventId,'terminal_user_id'=>$terminal,'occurred_utc'=>$date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),'occurred_at'=>$date->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s'),'direction'=>$direction,'verification'=>$verification];
    }
    public static function csv(string $text):array
    {
        if(strlen($text)>262144||str_contains($text,"\0"))throw new ValidationException(['CSV must be UTF-8, at most 256 KiB.']);
        $stream=fopen('php://temp','w+');fwrite($stream,$text);rewind($stream);
        try{
            $header=fgetcsv($stream,0,',','"','');
            if(is_array($header)&&is_string($header[0]??null))$header[0]=preg_replace('/^\xEF\xBB\xBF/','',$header[0]);
            if($header!==self::FIELDS)throw new ValidationException(['CSV header must match the provided template.']);
            $out=[];
            while(($row=fgetcsv($stream,0,',','"',''))!==false){
                if($row===[null])continue;
                if(count($row)!==count(self::FIELDS)||count($out)>=self::MAX_EVENTS)throw new ValidationException(['Invalid CSV row or more than 200 events.']);
                $out[]=array_combine(self::FIELDS,$row);
            }
            return $out;
        }finally{fclose($stream);}
    }
    public function import(int $id,array $events):array
    {
        $this->access('hr.fingerprint.import');return $this->ingest($events,'csv',Auth::id(),$id,null);
    }
    public function receive(string $token,array $events):array
    {
        if(!FingerprintMigrator::ready())$this->fail('Fingerprint attendance upgrade required.');
        if(!preg_match('/^[a-f0-9]{64}$/D',$token)){http_response_code(401);$this->fail('Invalid device credential.');}
        return $this->ingest($events,'api',null,null,hash('sha256',$token));
    }
    private function ingest(array $events,string $source,?int $actor,?int $deviceId,?string $hash):array
    {
        if(!array_is_list($events)||count($events)<1||count($events)>self::MAX_EVENTS)$this->fail('Submit 1–200 events per batch.');
        return $this->db->transaction(function()use($events,$source,$actor,$deviceId,$hash):array{
            if($hash!==null){
                $device=$this->db->one('SELECT * FROM hr_fingerprint_devices WHERE token_hash=?'.$this->db->lock(),[$hash]);
                if(!$device||!(int)$device['active']||!hash_equals($device['token_hash'],$hash)){http_response_code(401);$this->fail('Invalid device credential.');}
            }else{$device=$this->device($deviceId);if(!(int)$device['active'])$this->fail('Device is disabled.');}
            $deviceId=(int)$device['id'];$validated=[];$staffIds=[];
            foreach($events as $r){
                if(!is_array($r))$this->fail('Invalid event object.');
                $event=self::event($r);
                $mapped=$this->db->value('SELECT staff_id FROM hr_fingerprint_mappings WHERE device_id=? AND terminal_user_id=? AND active=1'.$this->db->lock(),[$deviceId,$event['terminal_user_id']]);
                $event['staff_id']=$mapped===null?null:(int)$mapped;
                if($mapped!==null)$staffIds[(int)$mapped]=(int)$mapped;
                $validated[]=$event;
            }
            // Coordinate receipt with review and payroll using staff row locks.
            sort($staffIds,SORT_NUMERIC);foreach($staffIds as $id)$this->staff($id);
            $inserted=$duplicates=$unmapped=0;
            foreach($validated as $event){
                $old=$this->db->one('SELECT * FROM hr_fingerprint_punches WHERE device_id=? AND event_id=?'.$this->db->lock(),[$deviceId,$event['event_id']]);
                if($old){
                    foreach(['terminal_user_id','occurred_utc','direction','verification'] as $field)if((string)$old[$field]!==$event[$field])$this->fail('Conflicting event ID. Entire batch rejected.');
                    $duplicates++;continue;
                }
                $this->db->insert('hr_fingerprint_punches',$event+['device_id'=>$deviceId,'source'=>$source,'status'=>'pending','imported_by'=>$actor,'received_at'=>now()]);
                $inserted++;if($event['staff_id']===null)$unmapped++;
            }
            $this->db->update('hr_fingerprint_devices',$deviceId,['last_received_at'=>now(),'last_source'=>$source,'updated_at'=>now()]);
            Audit::record($actor,'fingerprint_batch_received','hr_fingerprint_devices',$deviceId,['source:'.$source,'new:'.$inserted,'duplicates:'.$duplicates,'unmapped:'.$unmapped]);
            return compact('inserted','duplicates','unmapped');
        });
    }
    private function punch(int $id,bool $lock=false):array
    {
        $r=$this->db->one('SELECT * FROM hr_fingerprint_punches WHERE id=?'.($lock?$this->db->lock():''),[$id]);
        if(!$r)$this->fail('Punch not found.');return $r;
    }
    public function resolve(int $id,array $input):void
    {
        $this->access('hr.fingerprint.review');Auth::require('hr.attendance.write');Input::confirm($input,'Confirm the terminal ID and employee match.');
        $initial=$this->punch($id);
        $this->db->transaction(function()use($id,$initial):void{
            $this->device((int)$initial['device_id']);
            $staffId=$this->db->value('SELECT staff_id FROM hr_fingerprint_mappings WHERE device_id=? AND terminal_user_id=? AND active=1'.$this->db->lock(),[$initial['device_id'],$initial['terminal_user_id']]);
            if($staffId===null)$this->fail('Register this terminal identity before resolving.');
            $this->staff((int)$staffId);$r=$this->punch($id,true);
            if($r['staff_id']!==null||$r['status']!=='pending')$this->fail('Only unmapped pending events can be resolved.');
            $this->db->update('hr_fingerprint_punches',$id,['staff_id'=>(int)$staffId]);Audit::log('resolve_identity','hr_fingerprint_punches',$id,['staff_id']);
        });
    }
    public function exclude(int $id,array $input):void
    {
        $this->access('hr.fingerprint.review');Auth::require('hr.attendance.write');Input::confirm($input,'Confirm exclusion from attendance.');
        $reason=Input::text($input,'reason',500);$initial=$this->punch($id);
        $this->db->transaction(function()use($id,$initial,$reason):void{
            if($initial['staff_id']!==null)$this->staff((int)$initial['staff_id']);
            $r=$this->punch($id,true);
            if($r['status']!=='pending'||(string)$r['staff_id']!==(string)$initial['staff_id'])$this->fail('Punch changed or already reviewed.');
            $this->db->update('hr_fingerprint_punches',$id,['status'=>'excluded','reviewed_by'=>Auth::id(),'reviewed_at'=>now(),'review_reason'=>$reason]);Audit::log('exclude','hr_fingerprint_punches',$id,['review_reason']);
        });
    }
    public function applyPair(array $input):int
    {
        $this->access('hr.fingerprint.review');Auth::require('hr.attendance.write');Input::confirm($input,'Confirm both events are one completed shift.');
        $inId=Input::id($input['in_id']??null,'Check-in');$outId=Input::id($input['out_id']??null,'Check-out');
        if($inId===$outId)$this->fail('Select two separate events.');
        $initial=$this->punch($inId);$staffId=(int)$initial['staff_id'];
        if(!$staffId)$this->fail('Resolve employee identity first.');
        return $this->db->transaction(function()use($inId,$outId,$staffId):int{
            $this->staff($staffId);
            $rows=$this->db->all('SELECT * FROM hr_fingerprint_punches WHERE id IN (?,?) ORDER BY id'.$this->db->lock(),[$inId,$outId]);
            $indexed=[];foreach($rows as $r)$indexed[(int)$r['id']]=$r;
            $in=$indexed[$inId]??null;$out=$indexed[$outId]??null;
            if(!$in||!$out||$in['status']!=='pending'||$out['status']!=='pending'||(int)$in['staff_id']!==$staffId||(int)$out['staff_id']!==$staffId||$in['direction']!=='in'||$out['direction']!=='out')$this->fail('Choose pending IN and OUT events for the same employee.');
            $seconds=strtotime($out['occurred_utc'].' UTC')-strtotime($in['occurred_utc'].' UTC');
            if($seconds<60||$seconds>86400)$this->fail('Shift duration must be 1 minute to 24 hours.');
            // HR records retain their existing minute precision; raw seconds stay in the log.
            $start=str_replace(' ','T',substr($in['occurred_at'],0,16));$end=str_replace(' ','T',substr($out['occurred_at'],0,16));
            $id=(new EmployeeManagement())->attendance(['staff_id'=>$staffId,'work_date'=>substr($start,0,10),'status'=>'present','check_in'=>$start,'check_out'=>$end,'notes'=>'Reviewed device-reported fingerprint punches #'.$inId.' / #'.$outId.'.']);
            foreach([$inId,$outId] as $punchId)$this->db->update('hr_fingerprint_punches',$punchId,['status'=>'applied','attendance_id'=>$id,'attendance_version'=>1,'reviewed_by'=>Auth::id(),'reviewed_at'=>now()]);
            Audit::log('apply_pair','hr_attendance',$id,['fingerprint_punches']);return $id;
        });
    }
    public static function attendanceSource(int $id,int $version):string
    {
        if(!FingerprintMigrator::ready())return 'Manual';
        $r=Database::get()->one("SELECT COUNT(*) AS amount, MIN(attendance_version) AS initial_version FROM hr_fingerprint_punches WHERE attendance_id=? AND status='applied'",[$id]);
        if((int)($r['amount']??0)!==2)return 'Manual';
        return (int)$r['initial_version']===$version?'Fingerprint device · reviewed':'Fingerprint device · manually corrected';
    }
    public function dashboard():array
    {
        $this->access('hr.fingerprint.view');$today=date('Y-m-d');$tomorrow=date('Y-m-d',strtotime('+1 day'));
        return ['devices'=>(int)$this->db->value('SELECT COUNT(*) FROM hr_fingerprint_devices WHERE active=1'),
            'today'=>(int)$this->db->value('SELECT COUNT(*) FROM hr_fingerprint_punches WHERE occurred_at>=? AND occurred_at<?',[$today,$tomorrow]),
            'pending'=>(int)$this->db->value("SELECT COUNT(*) FROM hr_fingerprint_punches WHERE status='pending'"),
            'unmapped'=>(int)$this->db->value("SELECT COUNT(*) FROM hr_fingerprint_punches WHERE status='pending' AND staff_id IS NULL"),
            'applied'=>(int)$this->db->value("SELECT COUNT(DISTINCT attendance_id) FROM hr_fingerprint_punches WHERE status='applied' AND occurred_at>=? AND occurred_at<?",[$today,$tomorrow])];
    }
    public function devices():array
    {
        $this->access('hr.fingerprint.view');return $this->db->all('SELECT id,code,name,location,active,last_received_at,last_source FROM hr_fingerprint_devices ORDER BY name,id');
    }
    public function mappings():array
    {
        $this->access('hr.fingerprint.manage');return $this->db->all('SELECT m.id,m.terminal_user_id,m.active,d.name AS device_name,s.name AS staff_name,s.staff_code FROM hr_fingerprint_mappings m JOIN hr_fingerprint_devices d ON d.id=m.device_id JOIN staff s ON s.id=m.staff_id ORDER BY m.id DESC LIMIT 250');
    }
    public function listing(string $start,string $end,string $status,?int $employee,?int $device,int $page):array
    {
        $this->access('hr.fingerprint.view');$until=(new \DateTimeImmutable($end))->modify('+1 day')->format('Y-m-d');$where=['p.occurred_at>=?','p.occurred_at<?'];$params=[$start,$until];
        if($status==='unmapped')$where[]="p.status='pending' AND p.staff_id IS NULL";elseif($status!=='all'){$where[]='p.status=?';$params[]=$status;}
        if($employee){$where[]='p.staff_id=?';$params[]=$employee;}if($device){$where[]='p.device_id=?';$params[]=$device;}
        $from=' FROM hr_fingerprint_punches p JOIN hr_fingerprint_devices d ON d.id=p.device_id LEFT JOIN staff s ON s.id=p.staff_id WHERE '.implode(' AND ',$where);
        $count=(int)$this->db->value('SELECT COUNT(*)'.$from,$params);$page=min($page,max(1,(int)ceil($count/50)));
        $rows=$this->db->all('SELECT p.id,p.event_id,p.terminal_user_id,p.staff_id,p.occurred_at,p.direction,p.status,p.source,p.attendance_id,p.received_at,p.review_reason,d.name AS device_name,s.name AS staff_name,s.staff_code'.$from.' ORDER BY p.occurred_at DESC,p.id DESC LIMIT 50 OFFSET '.(($page-1)*50),$params);
        return compact('rows','count','page');
    }
}
