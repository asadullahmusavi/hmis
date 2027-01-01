<?php
declare(strict_types=1);
namespace App\Services;

use App\Support\{Auth,Audit,Database,Validator,ValidationException};

/**
 * Patient identity and admission capture, separate from the clinical record.
 * Uses existing schema; no demographic value or national ID is added to logs.
 * Candidate matches are advisory, not automatic merges or diagnoses.
 */
final class PatientIntake
{
    private Database $db;
    public function __construct() { $this->db=Database::get(); }

    private static function normalizedPhone(string $phone): string {
        return preg_replace('/[^0-9]/','',$phone);
    }
    public static function optionalId(mixed $value): ?int {
        if($value===null||$value==='')return null;
        if(!is_scalar($value)||!ctype_digit((string)$value)||(int)$value<1)
            throw new ValidationException(['Choose a valid record.']);
        return (int)$value;
    }
    /** Validate only searchable attributes; do not accept/decrypt identity numbers. */
    private function identity(array $input): array {
        $fields=(require ROOT.'/config/modules.php')['patients']['fields'];
        $identity=[];
        foreach(['name','father_name','sex','date_of_birth','birth_date_estimated','phone','province'] as $field) {
            $identity[$field]=$fields[$field];
            $identity[$field]['required']=$field==='name';
        }
        return Validator::fields($identity,\App\Support\PatientBirthInput::normalize($input));
    }
    /** A token is tied to the current user, this form, its identity and candidate versions. */
    public function duplicates(array $input): array {
        Auth::require('patients.write'); Auth::require('patients.view');
        $key=Validator::requestKey($input);
        $identity=$this->identity($input);
        $phone=self::normalizedPhone((string)($identity['phone']??''));
        $where=['LOWER(TRIM(name))=LOWER(?)'];$params=[$identity['name']];
        if(strlen($phone)>=7) {
            $where[]="REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone,'+',''),' ',''),'-',''),'(',''),')','')=?";
            $params[]=$phone;
        }
        // Shared names and shared telephone numbers produce candidates, not hard duplicate identities.
        // Bounded result set, stable order, no wildcard scans initiated by arbitrary empty queries.
        $rows=$this->db->all('SELECT id,mrn,name,father_name,sex,date_of_birth,birth_date_estimated,province,phone,record_version FROM patients WHERE ('.implode(' OR ',$where).') AND '.PatientRecovery::scope('id').' ORDER BY id DESC LIMIT 13',$params);
        $more=count($rows)>12;
        $versions=array_map(static fn($r)=>[(int)$r['id'],(int)$r['record_version']],$rows);
        $secret=base64_decode((string)env('APP_KEY',''),true);
        if($secret===false||strlen($secret)!==32)throw new ValidationException(['Registration review is not configured. Contact the local administrator.']);
        $token=hash_hmac('sha256',json_encode([Auth::id(),$key,$identity,$versions,$more],JSON_THROW_ON_ERROR),$secret);
        $candidates=[];
        foreach(array_slice($rows,0,12) as $r) {
            // Show sufficient information to distinguish people; never disclose phone or Tazkira in results.
            $candidates[]=[
                'id'=>(int)$r['id'],'mrn'=>$r['mrn'],'name'=>$r['name'],
                'father_name'=>$r['father_name'],'sex'=>$r['sex'],'date_of_birth'=>$r['date_of_birth'],
                'birth_date_estimated'=>$r['birth_date_estimated'],'province'=>$r['province'],
                'phone_match'=>strlen($phone)>=7&&hash_equals($phone,self::normalizedPhone((string)$r['phone'])),
                'registry_state'=>PatientRegistry::state((int)$r['id'])['state']??'active',
            ];
        }
        return ['candidates'=>$candidates,'more'=>$more,'token'=>$token];
    }
    /**
     * Called again inside the registration transaction, after the shared
     * registration lock. A stale token or a checkbox alone cannot override.
     */
    public function assertRegistrationReview(array $input): bool {
        $review=$this->duplicates($input);
        if(!$review['candidates'])return false;
        $token=$input['_duplicate_token']??'';
        if(($input['_duplicate_ack']??null)!=='1'||!is_string($token)||!hash_equals($review['token'],$token))
            throw new ValidationException(['Possible duplicate patients found. Review the candidates below. Open the existing record if it is the same person, or confirm registration of a separate person.']);
        return true;
    }
    /** The admission module may identify a patient but not read restricted clinical details. */
    public function admissionContext(?int $patientId,?int $bedId): array {
        Auth::require('admissions.write');
        $patient=$patientId&&!PatientRegistry::state($patientId)?$this->db->one('SELECT id,mrn,name,sex,date_of_birth,birth_date_estimated FROM patients WHERE id=?',[$patientId]):null;
        $active=$patientId?$this->db->one('SELECT id,admitted_at FROM admissions WHERE current_patient_id=?',[$patientId]):null;
        $bed=$bedId?$this->db->one("SELECT b.id,b.label,b.status,w.name AS ward,d.name AS department,d.status AS department_status,
            CASE WHEN b.status='available' AND d.status='active' AND NOT EXISTS(SELECT 1 FROM admissions a WHERE a.current_bed_id=b.id) THEN 1 ELSE 0 END AS available
            FROM beds b JOIN wards w ON w.id=b.ward_id JOIN departments d ON d.id=w.department_id WHERE b.id=?",[$bedId]):null;
        return ['patient'=>$patient,'active'=>$active,'bed'=>$bed];
    }
    /** Admission labels are identity-specific; beds include real organizational context. */
    public function admissionOptions(string $field,string $search='',?int $selected=null): array {
        $search=\App\Support\SearchInput::text($search,100);
        if(!Auth::can('admissions.write'))Auth::require('admissions.view');
        if($field==='patient_id') {
            $where='';$params=[];
            if($search!==''){
                $where=' WHERE (name LIKE ? OR mrn LIKE ?';
                $params=array_fill(0,2,\App\Support\SearchInput::pattern($search));
                if(Auth::can('admissions.write')){$where.=' OR father_name LIKE ? OR phone LIKE ?';$params=[...$params,...array_fill(0,2,\App\Support\SearchInput::pattern($search))];}
                $where.=')';
            }
            $query='SELECT id,mrn,name,date_of_birth,birth_date_estimated FROM patients';
            $registryFilter=PatientRegistry::ready()?'id NOT IN (SELECT patient_id FROM patient_registry_states)':'';
            if($registryFilter!=='')$where.=$where===''?' WHERE '.$registryFilter:' AND '.$registryFilter;
            $rows=$this->db->all($query.\App\Support\SearchInput::literal($where).' ORDER BY name,id LIMIT 100',$params);
            if($selected&&!in_array($selected,array_map('intval',array_column($rows,'id')),true)){
                $row=$this->db->one($query.' WHERE id=?'.($registryFilter!==''?' AND '.$registryFilter:''),[$selected]);
                if($row)array_unshift($rows,$row);
            }
            return array_map(static fn($r)=>['id'=>(int)$r['id'],
                'label'=>$r['mrn'].' · '.$r['name'].' · DOB '.($r['date_of_birth']??'not recorded').
                ($r['date_of_birth']&&$r['birth_date_estimated']==='estimated'?' (estimated)':'')],$rows);
        }
        if($field!=='bed_id')throw new ValidationException(['Unknown admission reference.']);
        $base="SELECT b.id,b.label,w.name AS ward,d.name AS department FROM beds b JOIN wards w ON w.id=b.ward_id JOIN departments d ON d.id=w.department_id
            WHERE b.status='available' AND d.status='active' AND NOT EXISTS(SELECT 1 FROM admissions a WHERE a.current_bed_id=b.id)";
        $where='';$params=[];
        if($search!==''){
            $where=' AND (b.label LIKE ? OR w.name LIKE ? OR d.name LIKE ?)';
            $params=array_fill(0,3,\App\Support\SearchInput::pattern($search));
        }
        $rows=$this->db->all($base.\App\Support\SearchInput::literal($where).' ORDER BY d.name,w.name,b.label,b.id LIMIT 100',$params);
        // Unlike generic references, do not insert an unavailable preselected bed.
        if($selected&&!in_array($selected,array_map('intval',array_column($rows,'id')),true)){
            $row=$this->db->one($base.' AND b.id=?',[$selected]);
            if($row)array_unshift($rows,$row);
        }
        return array_map(static fn($r)=>['id'=>(int)$r['id'],'label'=>$r['label'].' · '.$r['ward'].' · '.$r['department']],$rows);
    }
}
