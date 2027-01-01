<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Support\{Auth,Audit,Database,View,ValidationException,SearchInput};
use App\Services\{HospitalService,WorkspaceService,CommandCenterService,ClinicalWorkspace,PatientRecovery};
final class HospitalController {
    private HospitalService $service; private Database $db;
    public function __construct() {$this->service=new HospitalService();$this->db=Database::get();}
    public function dashboard(): void {
        Auth::require('dashboard.view');
        $data=(new CommandCenterService())->overview();
        View::render('dashboard',$data+['title'=>'Command center','active'=>'dashboard']);
    }
    public function index(string $key): void {
        $m=$this->service->module($key);
        Auth::require($key.'.view');
        $workspaceConfig=require ROOT.'/config/workspace.php';
        $description=$workspaceConfig['modules'][$key]['description']??'Manage and review records';
        $q=SearchInput::text($_GET['q']??null);
        $pageSize=in_array($_GET['per_page']??null,['20','50','100'],true)?(int)$_GET['per_page']:20;
        $pageRaw=$_GET['page']??'1';
        $page=is_string($pageRaw)&&ctype_digit($pageRaw)?max(1,min(100000,(int)$pageRaw)):1;
        $view=match($_GET['view']??''){'cards'=>'cards','table'=>'table',default=>$key==='staff'?'cards':'table'};
        $sort=in_array($_GET['sort']??'', ['oldest','newest'], true)?$_GET['sort']:'default';
        $where=[PatientRecovery::moduleScope($key)];
        $params=[];
        $clinical=new ClinicalWorkspace();
        $staffOverview=$key==='staff'?$clinical->staff():null;
        $diagnostics=null;
        $sectionFilters=[];
        $careClinicians=[];
        if($key==='patients'&&\App\Services\PatientRegistry::ready()){
            $registry=$_GET['registry']??'active';
            if(!in_array($registry,['active','archived','merged','all'],true))$registry='active';
            if($registry!=='active')$sectionFilters['registry']=$registry;
            if($registry==='active')$where[]='id NOT IN (SELECT patient_id FROM patient_registry_states)';
            elseif($registry!=='all'){$where[]='id IN (SELECT patient_id FROM patient_registry_states WHERE state=?)';$params[]=$registry;}
        }
        $positiveId=static fn($v)=>is_string($v)&&ctype_digit($v)&&strlen($v)<=18&&(int)$v>0?(int)$v:null;
        $patientFilter=null;
        if(isset($m['fields']['patient_id'])&&isset($_GET['patient_id'])){
            $patientFilter=$positiveId($_GET['patient_id']);
            // Fail closed rather than accidentally displaying other patients.
            if($patientFilter===null)throw new ValidationException(['Invalid patient filter.']);
            $where[]='patient_id=?';$params[]=$patientFilter;$sectionFilters['patient_id']=(string)$patientFilter;
        }
        if(in_array($key,['labs','radiology'],true))$diagnostics=$clinical->diagnostics($key,$patientFilter);
        if($key==='staff'&&($departmentFilter=$positiveId($_GET['department_id']??null))){
            $where[]='department_id=?';$params[]=$departmentFilter;$sectionFilters['department_id']=(string)$departmentFilter;
        }
        if($diagnostics!==null){
            $priority=$_GET['priority']??'';
            if(in_array($priority,['routine','urgent'],true)){$where[]='priority=?';$params[]=$priority;$sectionFilters['priority']=$priority;}
            if(($_GET['day']??'')==='today'){
                $where[]='created_at>=? AND created_at<?';$params[]=date('Y-m-d');$params[]=date('Y-m-d',strtotime('+1 day'));$sectionFilters['day']='today';
            }
            if($key==='labs'){
                $flag=$_GET['flag']??'';
                if($flag==='critical'){$where[]="result_flag='critical'";$sectionFilters['flag']='critical';}
                elseif($flag==='other'){$where[]="(result_flag IS NULL OR result_flag<>'critical')";$sectionFilters['flag']='other';}
            }
        }

        // Date ranges use the meaning of the record, not the time the page was opened.
        // Historical visits without a stored start time use their recorded creation date.
        if(in_array($key,['appointments','encounters','invoices','payments'],true)){
            $dateColumn=match($key){
                'appointments'=>'starts_at',
                'encounters'=>PatientRecovery::ready()?'COALESCE(visit_started_at,created_at)':'created_at',
                default=>'created_at',
            };
            $from=($_GET['from']??'')!==''?\App\Support\AccountingInput::date($_GET['from']):null;
            $through=($_GET['through']??'')!==''?\App\Support\AccountingInput::date($_GET['through']):null;
            if($from!==null&&$through!==null&&$from>$through)throw new ValidationException(['The start date must not follow the end date.']);
            if($from!==null){$where[]=$dateColumn.'>=?';$params[]=$from;$sectionFilters['from']=$from;}
            if($through!==null){$where[]=$dateColumn.'<?';$params[]=(new \DateTimeImmutable($through))->modify('+1 day')->format('Y-m-d');$sectionFilters['through']=$through;}
        }
        if(in_array($key,['appointments','encounters'],true)){
            // Filter choices come only from visible records in this permitted
            // module; include former clinicians who have historical records.
            $column=$key==='appointments'?'doctor_id':'clinician_id';
            $careClinicians=$this->db->all('SELECT DISTINCT u.id,u.name FROM '.$m['table'].' r JOIN users u ON u.id=r.'.$column.' WHERE '.PatientRecovery::scope('r.patient_id').' ORDER BY u.name,u.id');
            if(($_GET['clinician']??'')!==''){
                $selectedClinician=$positiveId($_GET['clinician']);
                if($selectedClinician===null)throw new ValidationException(['Invalid clinician filter.']);
                $where[]=$column.'=?';$params[]=$selectedClinician;$sectionFilters['clinician']=(string)$selectedClinician;
            }
            if($key==='encounters'&&($_GET['visit_kind']??'')!==''){
                $kind=$_GET['visit_kind'];
                if(!is_string($kind)||!in_array($kind,$m['fields']['kind']['options'],true))throw new ValidationException(['Invalid visit type filter.']);
                $where[]='kind=?';$params[]=$kind;$sectionFilters['visit_kind']=$kind;
            }
        }
        if($key==='payments'&&isset($_GET['invoice_id'])){
            $invoiceFilter=$positiveId($_GET['invoice_id']);
            if($invoiceFilter===null)throw new ValidationException(['Invalid invoice filter.']);
            $where[]='invoice_id=?';$params[]=$invoiceFilter;$sectionFilters['invoice_id']=(string)$invoiceFilter;
        }
        if($q!=='') {
            $search=$m['search']??[];
            if($key==='invoices'||$key==='payments'){
                $pattern=SearchInput::pattern($q);
                $patientMatch=Auth::can('patients.view');
                $invoiceMatch='number LIKE ?';$invoiceParams=[$pattern];
                if($patientMatch){$invoiceMatch.=' OR patient_id IN (SELECT id FROM patients WHERE name LIKE ? OR mrn LIKE ?)';array_push($invoiceParams,$pattern,$pattern);}
                if($key==='invoices'){$where[]='('.$invoiceMatch.')';array_push($params,...$invoiceParams);}
                else{
                    $where[]='(receipt_number LIKE ? OR reference LIKE ? OR invoice_id IN (SELECT id FROM invoices WHERE '.$invoiceMatch.'))';
                    array_push($params,$pattern,$pattern,...$invoiceParams);
                }
            } elseif($key==='staff') {
                $where[]='(name LIKE ? OR staff_code LIKE ? OR job_title LIKE ? OR department_id IN (SELECT id FROM departments WHERE name LIKE ?))';
                array_push($params,...array_fill(0,4,SearchInput::pattern($q)));
            } elseif($diagnostics!==null) {
                $label=$key==='labs'?'test_name':'study';
                $where[]='('.$label.' LIKE ? OR patient_id IN (SELECT id FROM patients WHERE name LIKE ? OR mrn LIKE ?))';
                array_push($params,...array_fill(0,3,SearchInput::pattern($q)));
            } elseif($key==='encounters') {
                $where[]='(chief_complaint LIKE ? OR diagnosis LIKE ? OR patient_id IN (SELECT id FROM patients WHERE name LIKE ? OR mrn LIKE ?))';
                array_push($params,...array_fill(0,4,SearchInput::pattern($q)));
            } elseif($key==='appointments') {
                $where[]='(reason LIKE ? OR patient_id IN (SELECT id FROM patients WHERE name LIKE ? OR mrn LIKE ?))';
                array_push($params,...array_fill(0,3,SearchInput::pattern($q)));
            } elseif(isset($m['fields']['patient_id'])) {
                $where[]='patient_id IN (SELECT id FROM patients WHERE name LIKE ? OR mrn LIKE ?)';
                $params[]=SearchInput::pattern($q);$params[]=SearchInput::pattern($q);
            } elseif($search) {
                $ors=[];
                foreach($search as $column) {
                    $ors[]=$column.' LIKE ?';
                    $params[]=SearchInput::pattern($q);
                }
                $where[]='('.implode(' OR ',$ors).')';
            } elseif(isset($m['fields']['name'])) {
                $where[]='name LIKE ?';$params[]=SearchInput::pattern($q);
            } else {
                // Non-numeric searches should never become record #0.
                $where[]='id=?';$params[]=ctype_digit($q)?(int)$q:0;
            }
        }

        // An explicit range takes precedence over the Today preset.
        $todayOnly=$key==='appointments'&&($_GET['today']??'')==='1'&&!isset($sectionFilters['from'])&&!isset($sectionFilters['through']);
        if($todayOnly) {
            $where[]='starts_at>=? AND starts_at<?';
            $params[]=date('Y-m-d');
            $params[]=date('Y-m-d',strtotime('+1 day'));
        }

        // The base query is shared by the status summary and the record list.
        // Summary counts retain the search/date filters but ignore the chosen status.
        $table=$m['table'];
        $where=array_map([SearchInput::class,'literal'],$where);
        $baseWhere=$where?' WHERE '.implode(' AND ',$where):'';
        $statuses=[];
        $statusCounts=[];
        $status='';
        if(in_array('status',$m['columns'],true)) {
            $declared=$m['fields']['status']['options']??($workspaceConfig['modules'][$key]['statuses']??[]);
            $actual=array_column($this->db->all('SELECT DISTINCT status FROM '.$table.' ORDER BY status'),'status');
            $statuses=array_values(array_unique(array_filter([...$declared,...$actual],fn($s)=>is_string($s)&&$s!=='')));
            foreach($statuses as $s) $statusCounts[$s]=0;
            foreach($this->db->all('SELECT status, COUNT(*) AS amount FROM '.$table.$baseWhere.' GROUP BY status',$params) as $item) {
                if(isset($statusCounts[$item['status']])) $statusCounts[$item['status']]=(int)$item['amount'];
            }
            $candidate=$_GET['status']??'';
            if(is_string($candidate)&&in_array($candidate,$statuses,true)) {
                $status=$candidate;
                $where[]='status=?';$params[]=$status;
            }
        }

        $sqlWhere=$where?' WHERE '.implode(' AND ',$where):'';
        $count=(int)$this->db->value('SELECT COUNT(*) FROM '.$table.$sqlWhere,$params);
        $page=min($page,max(1,(int)ceil($count/$pageSize)));
        $order=match($sort) {
            'oldest'=>'id ASC',
            'newest'=>'id DESC',
            default=>$key==='appointments'&&($todayOnly||isset($sectionFilters['from'])||isset($sectionFilters['through']))?'starts_at ASC, id ASC':'id DESC',
        };
        $rows=$this->db->all('SELECT * FROM '.$table.$sqlWhere.' ORDER BY '.$order.' LIMIT '.$pageSize.' OFFSET '.(($page-1)*$pageSize),$params);
        if($key==='invoices'){
            // A void invoice has no collectible balance. Do not imply otherwise.
            $m['columns'][]='balance_minor';
            foreach($rows as &$invoiceRow)$invoiceRow['balance_minor']=$invoiceRow['status']==='void'?null:(int)$invoiceRow['total_minor']-(int)$invoiceRow['paid_minor'];
            unset($invoiceRow);
        }
        // Aggregate the same filtered records, not only the current page.
        $billingSummary=null;
        if($key==='invoices'){
            $sumWhere=$sqlWhere? $sqlWhere." AND status<>'void'":" WHERE status<>'void'";
            $billingSummary=$this->db->one('SELECT COUNT(*) AS documents,COALESCE(SUM(total_minor),0) AS billed,COALESCE(SUM(paid_minor),0) AS paid,COALESCE(SUM(total_minor-paid_minor),0) AS balance FROM invoices'.$sumWhere,$params);
        }elseif($key==='payments'){
            $billingSummary=$this->db->one('SELECT COUNT(*) AS documents,COALESCE(SUM(amount_minor),0) AS received FROM payments'.$sqlWhere,$params);
        }
        if($key==='patients'&&\App\Services\PatientRegistry::ready()){
            foreach($rows as &$patientRow)$patientRow['registry_state']=\App\Services\PatientRegistry::state((int)$patientRow['id'])['state']??'active';unset($patientRow);
        }
        // Join display identities only within the already-authorized diagnostic
        // module. No unrelated patient or clinician registry is exposed.
        if($diagnostics!==null&&$rows){
            $ids=array_values(array_unique(array_map('intval',array_column($rows,'patient_id'))));
            $names=[];
            foreach($this->db->all('SELECT id,name,mrn FROM patients WHERE id IN ('.implode(',',array_fill(0,count($ids),'?')).')',$ids) as $p)$names[$p['id']]=$p;
            foreach($rows as &$record){$record['patient_name']=$names[$record['patient_id']]['name']??'Not recorded';$record['patient_mrn']=$names[$record['patient_id']]['mrn']??'';}unset($record);
        }
        // Show identity context only when patient registry read access is granted.
        // One batched lookup avoids additional patient queries for every table cell.
        $patientIdentities=[];$scopePatient=null;
        if(Auth::can('patients.view')){
            $ids=in_array($key,['appointments','encounters'],true)?array_values(array_unique(array_map('intval',array_column($rows,'patient_id')))):[];
            if($patientFilter!==null)$ids[]=$patientFilter;
            $ids=array_values(array_unique(array_filter($ids)));
            if($ids){
                $stateJoin=\App\Services\PatientRegistry::ready()?' LEFT JOIN patient_registry_states s ON s.patient_id=p.id':'';
                $stateColumn=$stateJoin?',s.state AS registry_state':'';
                foreach($this->db->all('SELECT p.id,p.name,p.mrn'.$stateColumn.' FROM patients p'.$stateJoin.' WHERE p.id IN ('.implode(',',array_fill(0,count($ids),'?')).') AND '.PatientRecovery::scope('p.id'),$ids) as $identity)
                    $patientIdentities[(int)$identity['id']]=$identity;
                $scopePatient=$patientFilter===null?null:($patientIdentities[$patientFilter]??null);
            }
        }
        Audit::log('list',$table);
        View::render('index',compact('key','m','q','page','pageSize','count','rows','statuses','status','statusCounts','todayOnly','view','sort','description','staffOverview','diagnostics','sectionFilters','billingSummary','careClinicians','patientIdentities','scopePatient')+['title'=>$m['title'],'active'=>$key]);
    }
    public function form(string $key,?int $id=null): void {
        $m=$this->service->module($key);Auth::require($key.'.write');$row=$id?$this->service->get($key,$id):[];
        if(!$id&&isset($m['fields']['patient_id'])&&is_string($_GET['patient_id']??null)&&ctype_digit($_GET['patient_id'])&&\App\Services\PatientRegistry::state((int)$_GET['patient_id']))throw new ValidationException(['This patient is archived or merged. Open the patient profile before starting new care.']);
        if($id && !$this->service->editable($key,$row)) throw new ValidationException(['This record is locked.']);
        $service=$this->service;
        $catalog=$key==='invoices'?$this->db->all("SELECT * FROM service_catalog WHERE status='active' ORDER BY name"):[];
        $title=$key==='encounters'?($id?'Edit patient visit':'Start patient visit'):($key==='appointments'?($id?'Edit appointment':'Book appointment'):($id?'Edit record':match($key){'patients'=>'New patient','admissions'=>'Admit patient','invoices'=>'Create invoice','payments'=>'Record payment',default=>'Create record'}));
        View::render('form',compact('key','m','id','row','service','catalog','title')+['active'=>$key]);
    }
    public function save(string $key,?int $id=null): void {
        try {
            $record=$this->service->save($key,$_POST,$id);
            $_SESSION['flash']=$key==='patients'&&!$id?'Patient registered successfully.':($key==='admissions'&&!$id?'Admission confirmed.':'Record saved successfully.');
            if($key==='patients'&&!$id&&($_POST['_next']??'')==='admit'&&Auth::can('admissions.write'))
                redirect('/modules/admissions/create?patient_id='.$record);
            if(!$id&&$key==='payments'&&($_POST['_next']??'')==='print'&&Auth::can('payments.view'))
                redirect('/printing/document/receipt/'.$record);
            if(!$id&&$key==='invoices'&&($_POST['_next']??'')==='print'&&Auth::can('invoices.view'))
                redirect('/printing/document/invoice/'.$record);
            redirect('/modules/'.$key.'/'.$record);
        } catch(ValidationException $e) {
            $_SESSION['errors']=$e->errors;$_SESSION['old']=$_POST;unset($_SESSION['old']['national_id'],$_SESSION['old']['_duplicate_ack'],$_SESSION['old']['_admission_confirm']);
            if(in_array($key,['patients','admissions','encounters'],true)){
                // Never redisplay malformed arrays or unexpected submission values.
                $allowed=array_fill_keys([...array_keys($this->service->module($key)['fields']),'_request_key','_version',...($key==='patients'?['_birth_mode','_age_years','_age_months']:[])],true);
                $_SESSION['old']=array_filter(array_intersect_key($_SESSION['old'],$allowed),'is_string');
            }
            if(in_array($key,['invoices','payments'],true)){
                // Restore only expected scalar fields and bounded invoice rows.
                // Malformed nested request data must not reach the template.
                $allowed=array_fill_keys([...array_keys($this->service->module($key)['fields']),'_request_key'],true);
                $safe=array_filter(array_intersect_key($_POST,$allowed),'is_string');
                if($key==='invoices'){
                    if(is_string($_POST['discount']??null))$safe['discount']=$_POST['discount'];
                    $safe['items']=[];
                    foreach(array_slice(is_array($_POST['items']??null)?$_POST['items']:[],0,20) as $line){
                        if(!is_array($line))continue;
                        $safe['items'][]=['service_id'=>is_string($line['service_id']??null)?$line['service_id']:'','quantity'=>is_string($line['quantity']??null)?$line['quantity']:''];
                    }
                    if(!$safe['items'])$safe['items']=[['service_id'=>'','quantity'=>'1']];
                }
                $_SESSION['old']=$safe;
            }
            redirect('/modules/'.$key.($id?'/'.$id.'/edit':'/create'));
        }
    }
    public function show(string $key,int $id): void {
        $m=$this->service->module($key);$row=$this->service->get($key,$id);$service=$this->service;
        Audit::log('view',$m['table'],$id);
        $patientId=$key==='patients'?$id:(int)($row['patient_id']??0);$patient=null;$allergies=[];
        if($patientId) {$patient=$this->db->one('SELECT id,name,mrn,date_of_birth,birth_date_estimated,sex,is_demo FROM patients WHERE id=?',[$patientId]);
            if(!PatientRecovery::deleted($patientId)&&(Auth::can('allergies.view')||Auth::can('prescriptions.dispense'))) $allergies=$this->db->all("SELECT * FROM allergies WHERE patient_id=? AND status<>'resolved'",[$patientId]);}
        $currentAdmission=$key==='patients'&&Auth::can('admissions.view')?$this->db->one('SELECT id,admitted_at FROM admissions WHERE current_patient_id=?',[$id]):null;
        $timeline=[];
        if($key==='patients') {
            foreach(['encounters','appointments','admissions','labs','radiology','prescriptions','invoices','notes','vitals'] as $section) {
                if(!Auth::can($section.'.view')) continue;
                $cm=$service->module($section);
                $timeline[$section]=['title'=>$cm['title'],'rows'=>$this->db->all('SELECT * FROM `'.$cm['table'].'` WHERE patient_id=? ORDER BY id DESC LIMIT 5',[$id])];
            }
        }
        $items=$key==='invoices'?$this->db->all('SELECT * FROM invoice_items WHERE invoice_id=?',[$id]):[];
        $invoicePayments=$key==='invoices'&&Auth::can('payments.view')?$this->db->all('SELECT * FROM payments WHERE invoice_id=? ORDER BY id DESC',[$id]):[];
        $linkedInvoice=$key==='payments'&&Auth::can('invoices.view')?$this->db->one('SELECT id,number,status,total_minor,paid_minor FROM invoices WHERE id=?',[$row['invoice_id']]):null;
        $transfers=$key==='admissions'?$this->db->all('SELECT t.*,b1.label from_bed,b2.label to_bed,u.name user_name FROM admission_transfers t JOIN beds b1 ON b1.id=t.from_bed_id JOIN beds b2 ON b2.id=t.to_bed_id JOIN users u ON u.id=t.user_id WHERE t.admission_id=? ORDER BY t.id',[$id]):[];
        $patientOverview=$key==='patients'?(new ClinicalWorkspace())->patient($id):null;
        $canStartCare=$patient!==null&&in_array($key,['patients','appointments'],true)&&!PatientRecovery::deleted($patientId)&&!\App\Services\PatientRegistry::state($patientId);
        View::render('show',compact('key','m','row','service','patient','allergies','timeline','items','invoicePayments','linkedInvoice','transfers','currentAdmission','patientOverview','canStartCare')+['title'=>$m['title'],'active'=>$key]);
    }
    public function patientHealth(int $id): void {
        Auth::require('patients.view');Auth::require('vitals.view');
        $patient=$this->service->get('patients',$id);
        $range=$_GET['days']??'30';
        $days=is_string($range)&&in_array($range,['7','30','90'],true)?(int)$range:30;
        $clinical=new ClinicalWorkspace();
        $health=$clinical->health($id,$days);
        $patientOverview=$clinical->patient($id);
        Audit::log('health_view','patients',$id);
        View::render('clinical/health',compact('patient','health','patientOverview')+['title'=>'Patient health overview','active'=>'patients']);
    }
    public function action(string $key,int $id,string $action): void {
        try {$this->service->action($key,$id,$action,$_POST);$_SESSION['flash']='Workflow updated successfully.';}
        catch(ValidationException $e) {$_SESSION['errors']=$e->errors;$_SESSION['old']=array_replace($_POST,['_workflow_action'=>$action]);}
        redirect('/modules/'.$key.'/'.$id);
    }
    public function references(): void {
        $key=(string)($_GET['module']??'');$field=(string)($_GET['field']??'');$q=SearchInput::text($_GET['q']??null,100);
        $selected=null;
        if($key==='payments'&&$field==='invoice_id'&&isset($_GET['selected'])){
            Auth::require('payments.write');
            $selected=\App\Support\AccountingInput::optionalId($_GET['selected'],'Invoice');
        }
        $rows=$this->service->options($key,$field,$q,$selected);Audit::log('lookup',$key);
        header('Content-Type: application/json; charset=utf-8');echo json_encode($rows,JSON_THROW_ON_ERROR);
    }
    public function reports(): void {
        if(!Auth::can('reports.operations')&&!Auth::can('reports.finance')) Auth::require('reports.operations');
        $start=(string)($_GET['start']??date('Y-m-01'));$end=(string)($_GET['end']??date('Y-m-d'));
        \App\Support\Validator::date($start);\App\Support\Validator::date($end);
        if($start>$end) throw new ValidationException(['The start date must precede the end date.']);
        $until=date('Y-m-d',strtotime($end.' +1 day'));
        $finance=Auth::can('reports.finance');$rows=[];
        if($finance) {
            $rows=[['Metric'=>'Payments collected','Value'=>money((int)$this->db->value('SELECT COALESCE(SUM(amount_minor),0) FROM payments WHERE created_at>=? AND created_at<?',[$start,$until]))],['Metric'=>'Invoices issued (net)','Value'=>money((int)$this->db->value('SELECT COALESCE(SUM(total_minor),0) FROM invoices WHERE created_at>=? AND created_at<?',[$start,$until]))],['Metric'=>'Expenses recorded','Value'=>money((int)$this->db->value('SELECT COALESCE(SUM(amount_minor),0) FROM expenses WHERE spent_on>=? AND spent_on<=?',[$start,$end]))],['Metric'=>'Current receivables (all dates)','Value'=>money((int)$this->db->value("SELECT COALESCE(SUM(total_minor-paid_minor),0) FROM invoices WHERE status IN ('unpaid','partial')"))]];
        }
        if(Auth::can('reports.operations')) {
            foreach(['patients'=>'Patient registrations','encounters'=>'Clinical encounters','admissions'=>'Admissions','lab_orders'=>'Laboratory orders','radiology_orders'=>'Radiology orders'] as $table=>$name) $rows[]=['Metric'=>$name,'Value'=>(string)$this->db->value('SELECT COUNT(*) FROM `'.$table.'` WHERE created_at>=? AND created_at<? AND '.PatientRecovery::scope($table==='patients'?'id':'patient_id'),[$start,$until])];
        }
        Audit::log(isset($_GET['export'])?'export_summary':'report','reports');
        if(($_GET['export']??'')==='csv') {header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="hmis-summary.csv"');$f=fopen('php://output','w');fwrite($f,"\xEF\xBB\xBF");fputcsv($f,['Metric','Value'],',','"','');foreach($rows as $r) fputcsv($f,array_values($r),',','"','');fclose($f);return;}
        if(($_GET['print']??'')==='1'){
            $permissions=[];if(Auth::can('reports.operations'))$permissions[]='reports.operations';if($finance)$permissions[]='reports.finance';
            \App\Support\PrintCenter::show(\App\Services\PrintDocuments::operational($rows,$start,$end),$permissions,'/reports?'.http_build_query(compact('start','end')),null,['start'=>$start,'end'=>$end,'finance'=>$permissions===['reports.finance']]);return;
        }
        View::render('reports',compact('rows','start','end')+['title'=>'Reports','active'=>'reports']);
    }
    public function audit(): void {
        Auth::require('audit.view');$page=max(1,min(100000,(int)($_GET['page']??1)));
        $rows=$this->db->all('SELECT a.*,u.name user_name FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 50 OFFSET '.(($page-1)*50));
        View::render('audit',compact('rows','page')+['title'=>'Audit trail','active'=>'audit']);
    }
}
