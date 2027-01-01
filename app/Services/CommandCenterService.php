<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\{Auth, Database};

/**
 * Permission-scoped operational read model. Every number is a recorded count,
 * not a clinical prediction, severity score, live staffing roster or estimate.
 * No write operation is performed by this service.
 */
final class CommandCenterService
{
    private Database $db;
    private string $today;
    private string $tomorrow;

    public function __construct()
    {
        $this->db = Database::get();
        $this->today = date('Y-m-d');
        $this->tomorrow = date('Y-m-d', strtotime('+1 day'));
    }

    public function overview(): array
    {
        Auth::require('dashboard.view');
        $workspace = (new WorkspaceService())->overview();
        $capacity = Auth::can('beds.view') ? $this->capacity() : null;
        $appointments = Auth::can('appointments.view') ? $this->appointments() : null;
        $surgery = Auth::can('surgeries.view') ? $this->surgery() : null;
        $finance = Auth::can('payments.view') || Auth::can('reports.finance');
        $metrics = [];

        if ($capacity !== null) {
            $metrics[] = [
                'kind'=>'capacity', 'icon'=>'bed', 'label'=>'Bed occupancy',
                'value'=>$capacity['total'] ? (string)round(100*$capacity['occupied']/$capacity['total']) : '0',
                'unit'=>'%', 'detail'=>$capacity['available'].' '.t('Beds available').' · '.$capacity['occupied'].' / '.$capacity['total'].' '.t('In use'),
                'url'=>'/bed-board',
                'comparison'=>['kind'=>'distribution','label'=>'Current bed distribution','values'=>[
                    ['label'=>'Occupied','value'=>$capacity['occupied']],
                    ['label'=>'Available','value'=>$capacity['available']],
                    ['label'=>'Cleaning','value'=>$capacity['cleaning']],
                    ['label'=>'Unavailable','value'=>$capacity['other']],
                ]],
            ];
        }
        if ($appointments !== null) {
            $metrics[] = [
                'kind'=>'appointments', 'icon'=>'calendar', 'label'=>'Today’s appointments',
                'value'=>(string)$appointments['total'], 'unit'=>'',
                'detail'=>$appointments['arrived'].' '.t('Arrived').' · '.$appointments['scheduled'].' '.t('Scheduled'),
                'url'=>'/modules/appointments?today=1',
                'comparison'=>['kind'=>'trend','label'=>'Last 7 days · appointment totals','values'=>$this->dailyComparison('appointments',(int)$appointments['total'])],
            ];
        }
        if (Auth::can('admissions.view')) {
            $count=(int)$this->db->value("SELECT COUNT(*) FROM admissions WHERE status='active'");
            $metrics[] = [
                'kind'=>'admissions', 'icon'=>'patients', 'label'=>'Active admissions',
                'value'=>(string)$count, 'unit'=>'', 'detail'=>t('Currently admitted'),
                'url'=>'/modules/admissions?status=active',
                'comparison'=>['kind'=>'trend','label'=>'Last 7 days · recorded admission census','values'=>$this->dailyComparison('admissions',$count)],
            ];
        }
        if ($finance) {
            $collected=(int)$this->db->value('SELECT COALESCE(SUM(amount_minor),0) FROM payments WHERE created_at>=? AND created_at<?', [$this->today,$this->tomorrow]);
            $metrics[] = [
                'kind'=>'finance', 'icon'=>'wallet', 'label'=>'Today’s collections',
                'value'=>number_format($collected/100,2), 'unit'=>'AFN', 'detail'=>t('Recorded payments today'),
                'url'=>Auth::can('payments.view')?'/modules/payments?'.http_build_query(['from'=>$this->today,'through'=>$this->today]):'/reports',
                'comparison'=>['kind'=>'trend','label'=>'Last 7 days · collections (AFN)','values'=>$this->dailyComparison('finance',$collected),'minor'=>true],
            ];
        }
        // Roles without hospital-wide access see only their own permitted queues.
        foreach ($workspace['tasks'] as $task) {
            if (count($metrics)>=4) break;
            if (in_array($task['url'],array_column($metrics,'url'),true)) continue;
            $metrics[]=[
                'kind'=>'count','icon'=>$task['icon'],'label'=>$task['label'],
                'value'=>(string)$task['count'],'unit'=>'','detail'=>t($task['module']),
                'url'=>$task['url'],
            ];
        }

        // Priority is a display order, not an inferred medical severity.
        // Critical flags are explicitly recorded by authorized staff.
        $attention=[];
        if(Auth::can('labs.view')){
            $critical=(int)$this->db->value("SELECT COUNT(*) FROM lab_orders WHERE status='resulted' AND result_flag='critical' AND ".PatientRecovery::scope());
            if($critical>0)$attention[]=['label'=>'Critical-flagged results awaiting release','short'=>'Critical labs','count'=>$critical,'icon'=>'alert','url'=>'/modules/labs?status=resulted&flag=critical','tone'=>'critical'];
        }
        if($appointments!==null&&$appointments['arrived']>0)
            $attention[]=['label'=>'Arrived today','short'=>'Arrived','count'=>$appointments['arrived'],'icon'=>'clock','url'=>'/modules/appointments?today=1&status=arrived','tone'=>'action'];
        $queues=[
            ['labs','resulted','Other lab results awaiting release','lab','Other labs'],
            ['radiology','resulted','Imaging reports awaiting release','scan','Imaging'],
            ['prescriptions','prescribed','Prescriptions to dispense','pill','Prescriptions'],
        ];
        $tables=['labs'=>'lab_orders','radiology'=>'radiology_orders','prescriptions'=>'prescriptions'];
        foreach($queues as [$module,$status,$label,$icon,$short]){
            if(!Auth::can($module.'.view'))continue;
            // Critical flagged results are a separate, disjoint release queue.
            $otherLab=$module==='labs';
            $count=(int)$this->db->value('SELECT COUNT(*) FROM '.$tables[$module].' WHERE status=? AND '.PatientRecovery::scope().($otherLab?" AND (result_flag IS NULL OR result_flag<>'critical')":''),[$status]);
            if($count>0)$attention[]=['label'=>$label,'short'=>$short,'count'=>$count,'icon'=>$icon,'url'=>'/modules/'.$module.'?status='.$status.($otherLab?'&flag=other':''),'tone'=>'action'];
        }
        if($capacity!==null&&$capacity['cleaning']>0)
            $attention[]=['label'=>'Beds awaiting cleaning','short'=>'Bed cleaning','count'=>$capacity['cleaning'],'icon'=>'bed','url'=>'/bed-board?state=cleaning','tone'=>'action'];
        if(Auth::can('invoices.view')){
            foreach(['unpaid'=>'Unpaid invoices','partial'=>'Partially paid invoices'] as $status=>$label){
                $count=(int)$this->db->value('SELECT COUNT(*) FROM invoices WHERE status=? AND total_minor>paid_minor',[$status]);
                if($count>0)$attention[]=['label'=>$label,'short'=>$status==='unpaid'?'Unpaid bills':'Partial bills','count'=>$count,'icon'=>'wallet','url'=>'/modules/invoices?status='.$status,'tone'=>'neutral'];
            }
        }
        if(Auth::can('purchases.view')){
            $count=(int)$this->db->value("SELECT COUNT(*) FROM purchases WHERE status='draft'");
            if($count>0)$attention[]=['label'=>'Purchase orders to approve','short'=>'Purchases','count'=>$count,'icon'=>'box','url'=>'/modules/purchases?status=draft','tone'=>'neutral'];
        }

        $activity=[];
        if (Auth::can('encounters.view') || Auth::can('reports.operations')) {
            for ($i=6;$i>=0;$i--) {
                $day=date('Y-m-d',strtotime('-'.$i.' days'));
                $next=date('Y-m-d',strtotime($day.' +1 day'));
                $activity[]=['label'=>date('D',strtotime($day)),
                    'count'=>(int)$this->db->value('SELECT COUNT(*) FROM encounters WHERE created_at>=? AND created_at<? AND '.PatientRecovery::scope(),[$day,$next])];
            }
        }

        return compact('workspace','capacity','appointments','surgery','metrics','attention','activity');
    }

    /**
     * Comparison series are scoped by the same permissions as their metric.
     * Historical admissions are reconstructed from recorded admission/discharge
     * intervals, not past bed capacity. Today's point is the headline value.
     * Collections use integer minor units until rendering.
     */
    private function dailyComparison(string $kind,int $current): array
    {
        $days=[];
        for($i=6;$i>=0;$i--){
            $day=date('Y-m-d',strtotime($this->today.' -'.$i.' days'));
            $next=date('Y-m-d',strtotime($day.' +1 day'));
            $value=$i===0?$current:match($kind){
                'appointments'=>(int)$this->db->value("SELECT COUNT(*) FROM appointments WHERE starts_at>=? AND starts_at<? AND status IN ('scheduled','arrived','completed') AND ".PatientRecovery::scope(),[$day,$next]),
                'admissions'=>(int)$this->db->value("SELECT COUNT(*) FROM admissions WHERE status IN ('active','discharged') AND admitted_at<? AND (discharged_at IS NULL OR discharged_at>=?) AND ".PatientRecovery::scope(),[$next,$next]),
                'finance'=>(int)$this->db->value('SELECT COALESCE(SUM(amount_minor),0) FROM payments WHERE created_at>=? AND created_at<?',[$day,$next]),
                default=>throw new \LogicException('Unknown dashboard comparison'),
            };
            $days[]=['label'=>$day,'value'=>$value];
        }
        return $days;
    }

    private function capacity(): array
    {
        // No patient identifiers are fetched for this dashboard capacity map.
        $wards=$this->db->all(
            "SELECT w.id,w.name,w.floor,COUNT(b.id) AS total,
                SUM(CASE WHEN a.id IS NOT NULL THEN 1 ELSE 0 END) AS occupied,
                SUM(CASE WHEN b.id IS NOT NULL AND a.id IS NULL AND b.status='available' THEN 1 ELSE 0 END) AS available,
                SUM(CASE WHEN b.id IS NOT NULL AND a.id IS NULL AND b.status='cleaning' THEN 1 ELSE 0 END) AS cleaning
             FROM wards w
             LEFT JOIN beds b ON b.ward_id=w.id
             LEFT JOIN admissions a ON a.current_bed_id=b.id
             GROUP BY w.id,w.name,w.floor ORDER BY w.name,w.id"
        );
        $total=$occupied=$available=$cleaning=0;
        foreach ($wards as &$ward) {
            foreach (['total','occupied','available','cleaning'] as $key) $ward[$key]=(int)$ward[$key];
            $total+=$ward['total']; $occupied+=$ward['occupied'];
            $available+=$ward['available']; $cleaning+=$ward['cleaning'];
        }
        unset($ward);
        $other=max(0,$total-$occupied-$available-$cleaning);
        return compact('wards','total','occupied','available','cleaning','other');
    }

    private function appointments(): array
    {
        $rows=$this->db->all('SELECT status,COUNT(*) AS amount FROM appointments WHERE starts_at>=? AND starts_at<? AND '.PatientRecovery::scope().' GROUP BY status',[$this->today,$this->tomorrow]);
        $counts=['scheduled'=>0,'arrived'=>0,'completed'=>0,'cancelled'=>0];
        foreach ($rows as $row) {
            if (isset($counts[$row['status']])) $counts[$row['status']]=(int)$row['amount'];
        }
        $total=$counts['scheduled']+$counts['arrived']+$counts['completed'];

        // The existing appointment-view permission controls this queue.
        $queue=$this->db->all(
            "SELECT a.id,a.starts_at,a.ends_at,a.status,p.name AS patient_name,p.mrn,
                u.name AS clinician,d.name AS department
             FROM appointments a JOIN patients p ON p.id=a.patient_id
             JOIN users u ON u.id=a.doctor_id JOIN departments d ON d.id=a.department_id
             WHERE a.starts_at>=? AND a.starts_at<? AND a.status IN ('scheduled','arrived') AND ".PatientRecovery::scope('a.patient_id')."
             ORDER BY CASE WHEN a.status='arrived' THEN 0 ELSE 1 END,a.starts_at,a.id LIMIT 6",
            [$this->today,$this->tomorrow]
        );
        $schedule=$this->db->all(
            "SELECT a.id,a.doctor_id,a.starts_at,a.ends_at,a.status,p.name AS patient_name,
                u.name AS clinician,d.name AS department
             FROM appointments a JOIN patients p ON p.id=a.patient_id
             JOIN users u ON u.id=a.doctor_id JOIN departments d ON d.id=a.department_id
             WHERE a.starts_at>=? AND a.starts_at<? AND a.status<>'cancelled' AND ".PatientRecovery::scope('a.patient_id')."
             ORDER BY a.starts_at,a.id LIMIT 7",
            [$this->today,$this->tomorrow]
        );
        return $counts+compact('total','queue','schedule');
    }

    private function surgery(): array
    {
        return $this->db->all(
            "SELECT id,procedure_name,theatre,scheduled_at AS starts_at,ends_at,status
             FROM surgeries WHERE scheduled_at>=? AND scheduled_at<? AND status<>'cancelled' AND ".PatientRecovery::scope()."
             ORDER BY scheduled_at,id LIMIT 7", [$this->today,$this->tomorrow]
        );
    }
}
