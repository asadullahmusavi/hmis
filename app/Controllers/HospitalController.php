<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Support\{Auth,Audit,Database,View,ValidationException};
use App\Services\{HospitalService,WorkspaceService};
final class HospitalController {
    private HospitalService $service; private Database $db;
    public function __construct() {$this->service=new HospitalService();$this->db=Database::get();}
    public function dashboard(): void {
        Auth::require('dashboard.view');
        $today=date('Y-m-d');$tomorrow=date('Y-m-d',strtotime('+1 day'));$stats=[];
        $stats['appointments']=(int)$this->db->value("SELECT COUNT(*) FROM appointments WHERE starts_at>=? AND starts_at<? AND status<>'cancelled'",[$today,$tomorrow]);
        $stats['admissions']=(int)$this->db->value("SELECT COUNT(*) FROM admissions WHERE status='active'");
        $stats['beds']=(int)$this->db->value("SELECT COUNT(*) FROM beds WHERE status='available' AND id NOT IN (SELECT current_bed_id FROM admissions WHERE current_bed_id IS NOT NULL)");
        $stats['collections']=(int)$this->db->value('SELECT COALESCE(SUM(amount_minor),0) FROM payments WHERE created_at>=? AND created_at<?',[$today,$tomorrow]);
        $stats['patients']=(int)$this->db->value('SELECT COUNT(*) FROM patients');
        $stats['labs']=(int)$this->db->value("SELECT COUNT(*) FROM lab_orders WHERE status<>'released'");
        $stats['rx']=(int)$this->db->value("SELECT COUNT(*) FROM prescriptions WHERE status='prescribed'");
        $stats['low_stock']=(int)$this->db->value("SELECT COUNT(*) FROM medicines m WHERE status='active' AND (SELECT COALESCE(SUM(quantity_available),0) FROM medicine_batches b WHERE b.medicine_id=m.id AND b.expires_on>=?)<=m.reorder_level",[$today]);
        $stats['equipment']=(int)$this->db->value("SELECT COUNT(*) FROM assets WHERE status='maintenance' OR next_service_on<?",[$today]);
        $activity=[];
        for($i=6;$i>=0;$i--) {$date=date('Y-m-d',strtotime('-'.$i.' days'));$activity[]=['date'=>$date,'label'=>date('D',strtotime($date)),'count'=>(int)$this->db->value('SELECT COUNT(*) FROM encounters WHERE created_at>=? AND created_at<?',[$date,date('Y-m-d',strtotime($date.' +1 day'))])];}
        $queue=Auth::can('appointments.view')?$this->db->all("SELECT a.*,p.name patient_name,p.mrn,u.name clinician FROM appointments a JOIN patients p ON p.id=a.patient_id JOIN users u ON u.id=a.doctor_id WHERE starts_at>=? AND starts_at<? AND status IN ('scheduled','arrived') ORDER BY starts_at LIMIT 6",[$today,$tomorrow]):[];
        $wards=Auth::can('beds.view')?$this->db->all("SELECT w.name,COUNT(b.id) total,(SELECT COUNT(*) FROM admissions a JOIN beds bb ON bb.id=a.current_bed_id WHERE bb.ward_id=w.id) occupied FROM wards w LEFT JOIN beds b ON b.ward_id=w.id GROUP BY w.id,w.name ORDER BY w.name LIMIT 4"):[];
        $workspace=(new WorkspaceService())->overview();
        View::render('dashboard',compact('stats','activity','queue','wards','workspace')+['title'=>'Overview','active'=>'dashboard']);
    }
    public function index(string $key): void {
        $m=$this->service->module($key);
        Auth::require($key.'.view');
        $workspaceConfig=require ROOT.'/config/workspace.php';
        $description=$workspaceConfig['modules'][$key]['description']??'Manage and review records';
        $q=is_string($_GET['q']??null)?trim(substr($_GET['q'],0,150)):'';
        $pageRaw=$_GET['page']??'1';
        $page=is_string($pageRaw)&&ctype_digit($pageRaw)?max(1,min(100000,(int)$pageRaw)):1;
        $view=($_GET['view']??'')==='cards'?'cards':'table';
        $sort=in_array($_GET['sort']??'', ['oldest','newest'], true)?$_GET['sort']:'default';
        $where=[];
        $params=[];

        if($q!=='') {
            $search=$m['search']??[];
            if(isset($m['fields']['patient_id'])) {
                $where[]='patient_id IN (SELECT id FROM patients WHERE name LIKE ? OR mrn LIKE ?)';
                $params[]='%'.$q.'%';$params[]='%'.$q.'%';
            } elseif($search) {
                $ors=[];
                foreach($search as $column) {
                    $ors[]=$column.' LIKE ?';
                    $params[]='%'.$q.'%';
                }
                $where[]='('.implode(' OR ',$ors).')';
            } elseif(isset($m['fields']['name'])) {
                $where[]='name LIKE ?';$params[]='%'.$q.'%';
            } else {
                // Non-numeric searches should never become record #0.
                $where[]='id=?';$params[]=ctype_digit($q)?(int)$q:0;
            }
        }

        $todayOnly=$key==='appointments'&&($_GET['today']??'')==='1';
        if($todayOnly) {
            $where[]='starts_at>=? AND starts_at<?';
            $params[]=date('Y-m-d');
            $params[]=date('Y-m-d',strtotime('+1 day'));
        }

        // The base query is shared by the status summary and the record list.
        // Summary counts retain the search/date filters but ignore the chosen status.
        $table=$m['table'];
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
        $page=min($page,max(1,(int)ceil($count/20)));
        $order=match($sort) {
            'oldest'=>'id ASC',
            'newest'=>'id DESC',
            default=>$todayOnly?'starts_at ASC, id ASC':'id DESC',
        };
        $rows=$this->db->all('SELECT * FROM '.$table.$sqlWhere.' ORDER BY '.$order.' LIMIT 20 OFFSET '.(($page-1)*20),$params);
        Audit::log('list',$table);
        View::render('index',compact('key','m','q','page','count','rows','statuses','status','statusCounts','todayOnly','view','sort','description')+['title'=>$m['title'],'active'=>$key]);
    }
    public function form(string $key,?int $id=null): void {
        $m=$this->service->module($key);Auth::require($key.'.write');$row=$id?$this->service->get($key,$id):[];
        if($id && !$this->service->editable($key,$row)) throw new ValidationException(['This record is locked.']);
        $service=$this->service;
        $catalog=$key==='invoices'?$this->db->all("SELECT * FROM service_catalog WHERE status='active' ORDER BY name"):[];
        View::render('form',compact('key','m','id','row','service','catalog')+['title'=>$id?'Edit record':'Create record','active'=>$key]);
    }
    public function save(string $key,?int $id=null): void {
        try {$record=$this->service->save($key,$_POST,$id);$_SESSION['flash']='Record saved successfully.';redirect('/modules/'.$key.'/'.$record);}
        catch(ValidationException $e) {$_SESSION['errors']=$e->errors;$_SESSION['old']=$_POST;unset($_SESSION['old']['national_id']);redirect('/modules/'.$key.($id?'/'.$id.'/edit':'/create'));}
    }
    public function show(string $key,int $id): void {
        $m=$this->service->module($key);$row=$this->service->get($key,$id);$service=$this->service;
        Audit::log('view',$m['table'],$id);
        $patientId=$key==='patients'?$id:(int)($row['patient_id']??0);$patient=null;$allergies=[];
        if($patientId) {$patient=$this->db->one('SELECT id,name,mrn,date_of_birth,sex,is_demo FROM patients WHERE id=?',[$patientId]);
            if(Auth::can('allergies.view')||Auth::can('prescriptions.dispense')) $allergies=$this->db->all("SELECT * FROM allergies WHERE patient_id=? AND status<>'resolved'",[$patientId]);}
        $timeline=[];
        if($key==='patients') {
            foreach(['encounters','appointments','admissions','labs','radiology','prescriptions','invoices','notes','vitals'] as $section) {
                if(!Auth::can($section.'.view')) continue;
                $cm=$service->module($section);
                $timeline[$section]=['title'=>$cm['title'],'rows'=>$this->db->all('SELECT * FROM `'.$cm['table'].'` WHERE patient_id=? ORDER BY id DESC LIMIT 5',[$id])];
            }
        }
        $items=$key==='invoices'?$this->db->all('SELECT * FROM invoice_items WHERE invoice_id=?',[$id]):[];
        $invoicePayments=$key==='invoices'?$this->db->all('SELECT * FROM payments WHERE invoice_id=? ORDER BY id',[$id]):[];
        $transfers=$key==='admissions'?$this->db->all('SELECT t.*,b1.label from_bed,b2.label to_bed,u.name user_name FROM admission_transfers t JOIN beds b1 ON b1.id=t.from_bed_id JOIN beds b2 ON b2.id=t.to_bed_id JOIN users u ON u.id=t.user_id WHERE t.admission_id=? ORDER BY t.id',[$id]):[];
        View::render('show',compact('key','m','row','service','patient','allergies','timeline','items','invoicePayments','transfers')+['title'=>$m['title'],'active'=>$key]);
    }
    public function action(string $key,int $id,string $action): void {
        try {$this->service->action($key,$id,$action,$_POST);$_SESSION['flash']='Workflow updated successfully.';}
        catch(ValidationException $e) {$_SESSION['errors']=$e->errors;$_SESSION['old']=$_POST;}
        redirect('/modules/'.$key.'/'.$id);
    }
    public function references(): void {
        $key=(string)($_GET['module']??'');$field=(string)($_GET['field']??'');$q=is_string($_GET['q']??null)?substr($_GET['q'],0,100):'';
        $rows=$this->service->options($key,$field,$q);Audit::log('lookup',$key);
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
            foreach(['patients'=>'Patient registrations','encounters'=>'Clinical encounters','admissions'=>'Admissions','lab_orders'=>'Laboratory orders','radiology_orders'=>'Radiology orders'] as $table=>$name) $rows[]=['Metric'=>$name,'Value'=>(string)$this->db->value('SELECT COUNT(*) FROM `'.$table.'` WHERE created_at>=? AND created_at<?',[$start,$until])];
        }
        Audit::log(isset($_GET['export'])?'export_summary':'report','reports');
        if(($_GET['export']??'')==='csv') {header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="hmis-summary.csv"');$f=fopen('php://output','w');fwrite($f,"\xEF\xBB\xBF");fputcsv($f,['Metric','Value'],',','"','');foreach($rows as $r) fputcsv($f,array_values($r),',','"','');fclose($f);return;}
        View::render('reports',compact('rows','start','end')+['title'=>'Reports','active'=>'reports']);
    }
    public function audit(): void {
        Auth::require('audit.view');$page=max(1,min(100000,(int)($_GET['page']??1)));
        $rows=$this->db->all('SELECT a.*,u.name user_name FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 50 OFFSET '.(($page-1)*50));
        View::render('audit',compact('rows','page')+['title'=>'Audit trail','active'=>'audit']);
    }
}
