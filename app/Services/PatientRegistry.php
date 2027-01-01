<?php
declare(strict_types=1);
namespace App\Services;

use App\Support\{Auth,Audit,Database,PatientRegistryMigration,Security,Validator,ValidationException};

/** Administrative registry states. Medical history is never reassigned or deleted by this service. */
final class PatientRegistry {
    private Database $db;
    public function __construct(){ $this->db=Database::get(); }
    public static function ready():bool{return PatientRegistryMigration::ready();}
    public static function canManage():bool{return Auth::can('trash.manage')&&Auth::can('patients.write')&&self::ready();}
    /** Lock the registration gate before snapshot reads, also used by patient-linked saves. */
    public static function lockGate():void{
        $db=Database::get();
        // Match the ordinary save lock order: actor first, registration gate second.
        if(Auth::id())$db->one('SELECT id FROM users WHERE id=?'.$db->lock(),[Auth::id()]);
        $db->one('SELECT version FROM schema_migrations WHERE version=?'.$db->lock(),['001_initial']);
    }
    public static function state(int $id,bool $lock=false):?array {
        if(!self::ready())return null;
        $db=Database::get();
        return $db->one('SELECT state,merged_into_id,changed_at FROM patient_registry_states WHERE patient_id=?'.($lock?$db->lock():''),[$id]);
    }
    /** Called inside the save transaction after the gate lock; existing linked records can still be read. */
    public static function assertActive(int $id):void{
        if(!self::ready())return;
        $db=Database::get();
        if(!$db->one('SELECT id FROM patients WHERE id=?'.$db->lock(),[$id]))throw new ValidationException(['The selected patient is not in the registry.']);
        if(PatientRecovery::deleted($id)||self::state($id,true))throw new ValidationException(['The selected patient is archived or merged. Open the patient profile and use the active record before creating or editing linked records.']);
    }
    private function authorize():void{
        Auth::require('trash.manage');Auth::require('patients.write');Auth::require('patients.view');
        if(!self::ready())throw new ValidationException(['Patient registry management is not installed. Run the CLI upgrade first.']);
    }
    private function row(int $id,bool $lock=false):array{
        $row=$this->db->one('SELECT * FROM patients WHERE id=?'.($lock?$this->db->lock():''),[$id]);
        if(!$row)throw new ValidationException(['Patient not found.']);
        return $row;
    }
    private function version(array $row,mixed $version):void{
        if(!is_string($version)||!ctype_digit($version)||(int)$version!==(int)$row['record_version'])throw new ValidationException(['Patient information changed. Reload and review both records before continuing.']);
    }
    private function recordDecision(int $id,?int $target,string $action,string $reason):void{
        $this->db->insert('patient_registry_events',['patient_id'=>$id,'target_id'=>$target,'action'=>$action,'reason_cipher'=>Security::encrypt($reason),'actor_id'=>Auth::id(),'created_at'=>now()]);
        Audit::log('patient_'.$action,'patients',$id,$target===null?['registry_state']:['registry_state','merged_into_id']);
    }
    private function touch(array $row):void{
        $this->db->update('patients',(int)$row['id'],['record_version'=>(int)$row['record_version']+1,'updated_at'=>now()]);
    }
    public function requireNoOpenCare(int $id):void{
        // Use locking reads. New patient-linked writes are serialized through the gate.
        $checks=[
            'appointments'=>"status IN ('scheduled','arrived')",
            'encounters'=>"status='open'",
            'admissions'=>"status='active' OR current_patient_id IS NOT NULL",
            'lab_orders'=>"status<>'released'",
            'radiology_orders'=>"status<>'released'",
            'prescriptions'=>"status='prescribed'",
            'surgeries'=>"status='scheduled'",
            'referrals'=>"status NOT IN ('completed','cancelled')",
            'invoices'=>"status IN ('unpaid','partial')",
        ];
        foreach($checks as $table=>$condition){
            if($this->db->one('SELECT id FROM '.$table.' WHERE patient_id=? AND ('.$condition.') LIMIT 1'.$this->db->lock(),[$id]))
                throw new ValidationException(['This patient has unfinished care or billing. Resolve it before archiving. Existing clinical records remain unchanged.']);
        }
    }
    private static function norm(?string $value):string{
        return strtolower(trim(preg_replace('/\s+/u',' ',(string)$value)??''));
    }
    private static function phone(?string $value):string{return preg_replace('/\D/','',(string)$value);}
    /** Conservative identity checks. Matching values alone do not establish identity. */
    private function verifyDuplicate(array $source,array $target):void{
        if((int)$source['id']===(int)$target['id'])throw new ValidationException(['Choose a different patient to keep.']);
        if((int)$source['is_demo']!==(int)$target['is_demo'])throw new ValidationException(['Training and non-training records cannot be merged.']);
        if(self::norm($source['name'])!==self::norm($target['name'])||
            !$source['date_of_birth']||$source['date_of_birth']!==$target['date_of_birth']||
            $source['birth_date_estimated']!=='exact'||$target['birth_date_estimated']!=='exact'||
            !in_array($source['sex'],['male','female','other'],true)||$source['sex']!==$target['sex'])
            throw new ValidationException(['The names, exact birth dates and recorded sex must match. Uncertain identity requires manual reconciliation.']);
        $fatherA=self::norm($source['father_name']);$fatherB=self::norm($target['father_name']);
        $phoneA=self::phone($source['phone']);$phoneB=self::phone($target['phone']);
        if($fatherA!==''&&$fatherB!==''&&$fatherA!==$fatherB)throw new ValidationException(['Family-name information conflicts. Manual reconciliation is required.']);
        if($phoneA!==''&&$phoneB!==''&&$phoneA!==$phoneB)throw new ValidationException(['Phone information conflicts. Manual reconciliation is required.']);
        $identityMatch=false;
        if(!empty($source['national_id'])&&!empty($target['national_id'])){
            $a=Security::decrypt($source['national_id']);$b=Security::decrypt($target['national_id']);
            if($a==='[unavailable]'||$b==='[unavailable]'||$a===''||!hash_equals($a,$b))throw new ValidationException(['Identity numbers could not be matched. Manual reconciliation is required.']);
            $identityMatch=true;
        }
        if(!$identityMatch&&!(strlen($phoneA)>=7&&$phoneA===$phoneB)&&!($fatherA!==''&&$fatherA===$fatherB))
            throw new ValidationException(['Additional matching family, phone or identity information is required.']);
    }
    public function preview(int $id,?int $targetId=null):array{
        $this->authorize();$source=$this->row($id);PatientRecovery::assertVisible('patients',$source);$state=self::state($id);
        $target=$targetId?$this->row($targetId):null;if($target)PatientRecovery::assertVisible('patients',$target);
        $candidates=$this->db->all("SELECT p.id,p.mrn,p.name,p.date_of_birth,p.father_name FROM patients p WHERE p.id<>? AND LOWER(TRIM(p.name))=LOWER(TRIM(?)) AND NOT EXISTS(SELECT 1 FROM patient_registry_states r WHERE r.patient_id=p.id) ORDER BY p.id DESC LIMIT 12",[$id,$source['name']]);
        $events=$this->db->all('SELECT e.action,e.target_id,e.created_at,e.reason_cipher,u.name AS actor FROM patient_registry_events e JOIN users u ON u.id=e.actor_id WHERE e.patient_id=? ORDER BY e.id DESC LIMIT 20',[$id]);
        foreach($events as &$event){$event['reason']=Security::decrypt($event['reason_cipher']);unset($event['reason_cipher']);}unset($event);
        // Avoid passing protected identity numbers or contact addresses to the view.
        $safe=static fn(array $row):array=>array_intersect_key($row,array_flip(['id','mrn','name','father_name','sex','date_of_birth','birth_date_estimated','record_version','is_demo']));
        $source=$safe($source);$target=$target?$safe($target):null;
        return compact('source','target','state','candidates','events');
    }
    public function change(int $id,string $action,array $input):int{
        $this->authorize();
        if(!in_array($action,['archive','reactivate','merge','unmerge'],true))throw new ValidationException(['Invalid registry action.']);
        if(($input['confirm']??null)!=='1')throw new ValidationException(['Confirm the registry decision.']);
        $reason=Validator::text($input,'reason',500);
        // Merge/unmerge require explicit reauthentication. No credential is logged.
        if(in_array($action,['merge','unmerge'],true))Auth::reauthenticate(Validator::password($input,'current_password'));
        return $this->db->transaction(function()use($id,$action,$input,$reason):int{
            self::lockGate();
            $source=$this->row($id,true);PatientRecovery::assertVisible('patients',$source);$this->version($source,$input['_version']??null);
            $state=self::state($id,true);$target=null;
            if($action==='archive'){
                if($state)throw new ValidationException(['Only an active patient can be archived.']);
                $this->requireNoOpenCare($id);
                $this->db->insert('patient_registry_states',['patient_id'=>$id,'state'=>'archived','merged_into_id'=>null,'changed_by'=>Auth::id(),'changed_at'=>now()]);
            }elseif($action==='merge'){
                if($state)throw new ValidationException(['Only an active duplicate can be merged.']);
                $targetId=$input['target_id']??null;
                if(!is_string($targetId)||!ctype_digit($targetId)||strlen($targetId)>18||(int)$targetId<1||(int)$targetId===$id)throw new ValidationException(['Choose a different patient to keep.']);
                $target=$this->row((int)$targetId,true);$this->version($target,$input['_target_version']??null);
                if(self::state((int)$target['id'],true))throw new ValidationException(['The patient to keep must be active.']);
                $this->verifyDuplicate($source,$target);
                // Do not transfer, combine or reassign any clinical, financial or other dependent record.
                (new TrashService())->assertPatientUnused($id);
                $this->db->insert('patient_registry_states',['patient_id'=>$id,'state'=>'merged','merged_into_id'=>(int)$target['id'],'changed_by'=>Auth::id(),'changed_at'=>now()]);
                $this->touch($target);
            }else{
                $expected=$action==='reactivate'?'archived':'merged';
                if(($state['state']??null)!==$expected)throw new ValidationException(['This registry action is no longer available.']);
                if($action==='unmerge'){$target=$this->row((int)$state['merged_into_id'],true);$this->touch($target);}
                $this->db->execute('DELETE FROM patient_registry_states WHERE patient_id=?',[$id]);
            }
            $this->touch($source);
            $this->recordDecision($id,$target?(int)$target['id']:null,$action,$reason);
            return $action==='merge'?(int)$target['id']:$id;
        });
    }
}
