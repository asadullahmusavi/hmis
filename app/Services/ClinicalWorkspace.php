<?php
declare(strict_types=1);
namespace App\Services;

use App\Support\{Auth,Database,ValidationException};

/**
 * Read models for the five visual workspaces. Every data set is permission
 * checked before querying; these views do not mutate clinical records.
 * The schema has employment status, not a staffed shift roster, and does
 * not contain SLA targets, clinician ratings or wearable observations.
 */
final class ClinicalWorkspace
{
    private Database $db;
    public function __construct() {$this->db=Database::get();}

    public function staff(): array
    {
        Auth::require('staff.view');
        $counts=['active'=>0,'on_leave'=>0,'inactive'=>0];
        foreach($this->db->all('SELECT status,COUNT(*) AS n FROM staff GROUP BY status') as $r)
            $counts[$r['status']]=(int)$r['n'];
        $departments=$this->db->all("SELECT d.id,d.name,COUNT(s.id) AS total,
            SUM(CASE WHEN s.status='active' THEN 1 ELSE 0 END) AS active_count
            FROM departments d LEFT JOIN staff s ON s.department_id=d.id
            GROUP BY d.id,d.name ORDER BY d.name,d.id");
        $unassigned=(int)$this->db->value('SELECT COUNT(*) FROM staff WHERE department_id IS NULL');
        return compact('counts','departments','unassigned')+['total'=>array_sum($counts)];
    }

    public function diagnostics(string $key,?int $patientId=null): array
    {
        if(!in_array($key,['labs','radiology'],true))throw new ValidationException(['Unknown diagnostic workspace.']);
        Auth::require($key.'.view');
        $table=$key==='labs'?'lab_orders':'radiology_orders';
        $titleColumn=$key==='labs'?'test_name':'study';
        $scope=' AND '.PatientRecovery::scope().($patientId===null?'':' AND patient_id=?');
        $scopeParams=$patientId===null?[]:[$patientId];
        $today=date('Y-m-d');$tomorrow=date('Y-m-d',strtotime('+1 day'));
        $todayOrders=(int)$this->db->value("SELECT COUNT(*) FROM $table WHERE created_at>=? AND created_at<?".$scope,[$today,$tomorrow,...$scopeParams]);
        $awaiting=(int)$this->db->value("SELECT COUNT(*) FROM $table WHERE status IN ('ordered','collected')".$scope,$scopeParams);
        $review=(int)$this->db->value("SELECT COUNT(*) FROM $table WHERE status='resulted'".$scope,$scopeParams);
        $released=(int)$this->db->value("SELECT COUNT(*) FROM $table WHERE status='released' AND released_at>=? AND released_at<?".$scope,[$today,$tomorrow,...$scopeParams]);
        $critical=$key==='labs'?(int)$this->db->value("SELECT COUNT(*) FROM lab_orders WHERE result_flag='critical' AND status='resulted'".$scope,$scopeParams):null;
        $trend=[];
        $from=date('Y-m-d',strtotime('-6 days'));
        foreach($this->db->all("SELECT SUBSTR(created_at,1,10) AS day_key,COUNT(*) AS n FROM $table
            WHERE created_at>=? AND created_at<?".$scope." GROUP BY SUBSTR(created_at,1,10)",[$from,$tomorrow,...$scopeParams]) as $r)
            $trend[$r['day_key']]=(int)$r['n'];
        $days=[];
        for($i=6;$i>=0;$i--){$day=date('Y-m-d',strtotime('-'.$i.' days'));$days[]=['date'=>$day,'count'=>$trend[$day]??0];}
        // Only persisted order creation and release timestamps are shown.
        // No invented collection or result-entry time, or cross-patient
        // activity when opened from a specific patient's profile.
        $events=$this->db->all("SELECT id,$titleColumn AS title,created_at AS event_at,'Ordered' AS event_kind
            FROM $table WHERE created_at IS NOT NULL".$scope."
            UNION ALL SELECT id,$titleColumn AS title,released_at AS event_at,'Released' AS event_kind
            FROM $table WHERE status='released' AND released_at IS NOT NULL".$scope."
            ORDER BY event_at DESC,id DESC LIMIT 6",[...$scopeParams,...$scopeParams]);
        return compact('todayOrders','awaiting','review','released','critical','days','events');
    }

    public function patient(int $id): array
    {
        Auth::require('patients.view');
        $data=[];
        if(Auth::can('admissions.view')){
            // Clinician is part of the existing admission record. Ward and
            // bed labels require their respective view grants independently.
            $data['admission']=$this->db->one("SELECT a.id,a.admitted_at,a.status,a.doctor_id,u.name AS doctor_name,
                a.current_bed_id FROM admissions a JOIN users u ON u.id=a.doctor_id
                WHERE a.current_patient_id=? AND a.status='active'",[$id]);
            if($data['admission']&&Auth::can('beds.view')){
                $bed=$this->db->one('SELECT label,ward_id FROM beds WHERE id=?',[$data['admission']['current_bed_id']]);
                $data['admission']['bed']=$bed['label']??null;
                if($bed&&Auth::can('wards.view'))$data['admission']['ward']=$this->db->value('SELECT name FROM wards WHERE id=?',[$bed['ward_id']]);
            }
        }
        if(Auth::can('encounters.view')){
            $data['encounter']=$this->db->one('SELECT e.id,e.diagnosis,e.status,e.created_at,u.name AS clinician FROM encounters e
                JOIN users u ON u.id=e.clinician_id WHERE e.patient_id=? ORDER BY e.created_at DESC,e.id DESC LIMIT 1',[$id]);
        }
        if(Auth::can('appointments.view')){
            $data['nextAppointment']=$this->db->one("SELECT a.id,a.starts_at,u.name AS clinician FROM appointments a
                JOIN users u ON u.id=a.doctor_id WHERE a.patient_id=? AND a.starts_at>=? AND a.status='scheduled'
                ORDER BY a.starts_at,a.id LIMIT 1",[$id,now()]);
        }
        if(Auth::can('vitals.view'))$data['latestVitals']=$this->latestVitals($id);
        if(Auth::can('invoices.view')){
            $data['billing']=$this->db->one("SELECT COUNT(*) AS invoice_count,
                COALESCE(SUM(total_minor),0) AS billed,COALESCE(SUM(paid_minor),0) AS paid
                FROM invoices WHERE patient_id=? AND status<>'void'",[$id]);
        }
        // Return only operational aggregates for explicitly permitted modules.
        $sections=['encounters'=>'encounters','admissions'=>'admissions','appointments'=>'appointments','vitals'=>'vitals',
            'prescriptions'=>'prescriptions','labs'=>'lab_orders','radiology'=>'radiology_orders','notes'=>'notes','invoices'=>'invoices'];
        $data['counts']=[];
        foreach($sections as $module=>$table)if(Auth::can($module.'.view'))
            $data['counts'][$module]=(int)$this->db->value("SELECT COUNT(*) FROM $table WHERE patient_id=?",[$id]);
        return $data;
    }

    private function latestVitals(int $id): ?array
    {
        Auth::require('vitals.view');
        return $this->db->one('SELECT id,recorded_at,temperature_c,pulse_bpm,respirations,systolic,diastolic,spo2,weight_kg,height_cm
            FROM vitals WHERE patient_id=? ORDER BY recorded_at DESC,id DESC LIMIT 1',[$id]);
    }

    public function health(int $id,int $days): array
    {
        Auth::require('patients.view');Auth::require('vitals.view');
        if(!in_array($days,[7,30,90],true))throw new ValidationException(['Choose a supported observation period.']);
        $from=date('Y-m-d',strtotime('-'.($days-1).' days'));
        $through=date('Y-m-d',strtotime('+1 day'));
        $count=(int)$this->db->value('SELECT COUNT(*) FROM vitals WHERE patient_id=? AND recorded_at>=? AND recorded_at<?',[$id,$from,$through]);
        $rows=array_reverse($this->db->all('SELECT id,recorded_at,temperature_c,pulse_bpm,respirations,systolic,diastolic,spo2,weight_kg,height_cm
            FROM vitals WHERE patient_id=? AND recorded_at>=? AND recorded_at<? ORDER BY recorded_at DESC,id DESC LIMIT 200',[$id,$from,$through]));
        $latest=$this->latestVitals($id);
        return compact('days','from','through','count','rows','latest');
    }
}
