<?php
declare(strict_types=1);
use App\Support\{Auth,Audit,Database,Security,PatientRecoveryMigration};
use App\Services\{HospitalService,PatientRegistry};

/** Explicit daily fictional scenario, never run by normal web requests. */
final class DashboardTodaySeeder
{
    public static function assertLocal():void {
        if(PHP_SAPI!=='cli'||!in_array(env('APP_ENV'),['local','testing'],true)||env('DEMO_MODE')!=='true')
            throw new RuntimeException('Requires CLI, APP_ENV=local or testing, and DEMO_MODE=true. No data was added.');
        $driver=env('DB_DRIVER','mysql');
        if(!in_array($driver,['mysql','sqlite'],true))throw new RuntimeException('Unsupported demo database driver.');
        if($driver==='mysql'&&!in_array(env('DB_HOST','127.0.0.1'),['127.0.0.1','localhost','::1'],true))
            throw new RuntimeException('Only a local database may receive this synthetic scenario.');
        if($driver==='sqlite'&&!is_file((string)env('DB_DATABASE',ROOT.'/storage/hmis.sqlite')))
            throw new RuntimeException('An existing local SQLite demo database is required.');
    }

    public static function run():array {
        self::assertLocal();
        $db=Database::get();
        $admin=$db->one("SELECT id,auth_version FROM users WHERE role='admin' AND active=1 ORDER BY id LIMIT 1");
        if(!$admin)throw new RuntimeException('An existing active administrator is required.');
        $oldSession=$_SESSION??[];
        $_SESSION=['user_id'=>(int)$admin['id'],'auth_version'=>(int)$admin['auth_version']];
        try {
            return $db->transaction(function()use($db):array {
                Auth::require('patients.write');
                // Same lock ordering as ordinary patient writes; the gate also
                // serializes reruns before the dated marker is checked.
                PatientRegistry::lockGate();
                if((int)$db->value('SELECT COUNT(*) FROM patients WHERE is_demo IS NULL OR is_demo<>1')>0)
                    throw new RuntimeException('Non-demo patients exist. Use a separate local demo database.');
                $day=date('Y-m-d');$tag=date('Ymd');$marker='DASH-'.$tag;
                if($db->value('SELECT id FROM departments WHERE code=?',[$marker]))
                    return ['date'=>$day,'already_seeded'=>true,'message'=>'Daily batch marker already exists; no records added.'];
                $base=['created_at'=>now(),'updated_at'=>now(),'created_by'=>Auth::id()];
                $note='SYNTHETIC TRAINING ONLY — not a real patient event, result, instruction or financial transaction.';
                $dept=$db->insert('departments',['name'=>'Daily training clinic ['.$day.']','code'=>$marker,'status'=>'active',...$base]);
                $doctors=[];
                foreach(['Training doctor A','Training doctor B','Training doctor C','Training lab officer','Training imaging officer'] as $i=>$name){
                    $role=$i<3?'doctor':($i===3?'lab':'radiology');
                    $id=$db->insert('users',['name'=>$name.' ['.$day.']','email'=>'dashboard.'.$tag.'.'.($i+1).'@example.test',
                        'role'=>$role,'active'=>$i<3?1:0,'must_change_password'=>1,
                        'password_hash'=>password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT),'created_at'=>now(),'updated_at'=>now()]);
                    if($i<3)$doctors[]=$id;elseif($i===3)$lab=$id;else $rad=$id;
                }
                // The accounts have unknown random passwords; no credentials
                // are disclosed. Diagnostic actors are disabled.
                $given=['Zahra','Ahmad','Fatima','Omar','Maryam','Hamid','Amina','Farid','Laila','Yousuf','Nadia','Bilal'];
                $family=['Rahimi','Noori','Azizi','Safi','Hakimi','Karimi'];
                $patients=[];
                for($i=0;$i<24;$i++){
                    $patients[]=$db->insert('patients',[
                        'mrn'=>'DEMO-TODAY-'.$tag.'-'.sprintf('%02d',$i+1),
                        'name'=>$given[$i%12].' '.$family[intdiv($i,4)].' [Demo]',
                        'father_name'=>'Training family '.$i,'sex'=>$i%2?'male':'female',
                        'date_of_birth'=>date('Y-m-d',strtotime('-'.(22+$i).' years')),'birth_date_estimated'=>'exact',
                        'province'=>'Kabul','preferred_language'=>$i%3===0?'Pashto':'Dari',
                        'consent_status'=>'not_recorded','is_demo'=>1,'address'=>$note,...$base]);
                }
                $beds=[];
                for($w=0;$w<2;$w++){
                    $ward=$db->insert('wards',['name'=>($w===0?'Training medical ward':'Training surgical ward').' ['.$day.']',
                        'department_id'=>$dept,'floor'=>'Training floor',...$base]);
                    for($j=0;$j<9;$j++){
                        $i=$w*9+$j;
                        $beds[]=$db->insert('beds',['label'=>'DT-'.$tag.'-'.sprintf('%02d',$i+1),'ward_id'=>$ward,
                            'status'=>$i>=8&&$i<11?'cleaning':'available',...$base]);
                    }
                }
                for($i=0;$i<8;$i++){
                    $db->insert('admissions',['patient_id'=>$patients[16+$i],'bed_id'=>$beds[$i],
                        'current_bed_id'=>$beds[$i],'current_patient_id'=>$patients[16+$i],'doctor_id'=>$doctors[$i%3],
                        'reason'=>$note,'admitted_at'=>$day.' 08:00:00','status'=>'active',...$base]);
                }
                for($i=0;$i<18;$i++){
                    $start=$day.' '.sprintf('%02d:%02d:00',8+intdiv($i,3),($i%3)*20);
                    $db->insert('appointments',['patient_id'=>$patients[$i],'doctor_id'=>$doctors[$i%3],'department_id'=>$dept,
                        'starts_at'=>$start,'ends_at'=>date('Y-m-d H:i:s',strtotime($start)+1200),'duration_minutes'=>20,
                        'reason'=>$note,'status'=>$i<4?'completed':($i<10?'arrived':'scheduled'),...$base]);
                }
                $encounters=[];$visitFields=PatientRecoveryMigration::ready();
                for($i=0;$i<12;$i++){
                    $encounters[]=$db->insert('encounters',['patient_id'=>$patients[$i],'clinician_id'=>$doctors[$i%3],
                        'kind'=>'outpatient','chief_complaint'=>$note,'clinical_notes'=>'Fictional workflow example. No actual assessment.',
                        'status'=>'open',...($visitFields?['visit_started_at'=>now(),'follow_up_date'=>$i%3===0?date('Y-m-d',strtotime('+7 days')):null]:[]),...$base]);
                }
                for($i=0;$i<6;$i++){
                    $resulted=$i<3;
                    $db->insert('lab_orders',['patient_id'=>$patients[$i],'encounter_id'=>$encounters[$i],
                        'test_name'=>['Training CBC','Training glucose test','Training urinalysis'][$i%3],
                        'specimen'=>$i%3===2?'Training urine specimen':'Training blood specimen',
                        'priority'=>'routine','clinical_details'=>$note,'status'=>$resulted?'resulted':'ordered',
                        'result_text'=>$resulted?'Simulated result; no actual measurement.':null,
                        'result_flag'=>$i===0?'critical':null,'resulted_by'=>$resulted?$lab:null,...$base]);
                }
                for($i=0;$i<4;$i++){
                    $resulted=$i<2;
                    $db->insert('radiology_orders',['patient_id'=>$patients[6+$i],'encounter_id'=>$encounters[6+$i],
                        'study'=>'Training imaging workflow','modality'=>'Ultrasound','priority'=>'routine',
                        'clinical_details'=>$note,'status'=>$resulted?'resulted':'ordered',
                        'result_text'=>$resulted?'Fictional report. Not patient imaging.':null,
                        'resulted_by'=>$resulted?$rad:null,...$base]);
                }
                $medicine=$db->insert('medicines',['name'=>'Training item — NOT FOR DISPENSING ['.$day.']',
                    'strength'=>'Simulation only','dosage_form'=>'other','unit'=>'training unit','reorder_level'=>0,'status'=>'active',...$base]);
                for($i=0;$i<4;$i++)$db->insert('prescriptions',['patient_id'=>$patients[$i],
                    'encounter_id'=>$encounters[$i],'medicine_id'=>$medicine,'prescriber_id'=>$doctors[$i%3],
                    'quantity'=>1,'instructions'=>$note,'status'=>'prescribed',...$base]);
                $supplier=$db->insert('suppliers',['name'=>'Training supplier ['.$day.']','status'=>'active','address'=>$note,...$base]);
                $db->insert('purchases',['supplier_id'=>$supplier,'medicine_id'=>$medicine,'quantity'=>10,
                    'unit_cost_minor'=>1000,'total_minor'=>10000,'expected_on'=>$day,'notes'=>$note,'status'=>'draft',...$base]);
                for($i=0;$i<2;$i++){
                    $start=$day.' '.($i===0?'11:00:00':'13:00:00');
                    $db->insert('surgeries',['patient_id'=>$patients[20+$i],'doctor_id'=>$doctors[$i],
                        'procedure_name'=>'Training theatre reservation (no procedure)','theatre'=>'Training theatre',
                        'scheduled_at'=>$start,'ends_at'=>date('Y-m-d H:i:s',strtotime($start)+3600),
                        'duration_minutes'=>60,'consent_status'=>'not_recorded','checklist_status'=>'not_recorded',
                        'notes'=>$note,'status'=>'scheduled',...$base]);
                }
                $services=[];
                foreach([['Training consultation',30000],['Training lab service',45000],['Training imaging service',80000]] as [$label,$price])
                    $services[]=$db->insert('service_catalog',['name'=>$label.' ['.$day.']','department_id'=>$dept,'price_minor'=>$price,'status'=>'active',...$base]);
                $hospital=new HospitalService();$collected=0;
                for($i=0;$i<12;$i++){
                    $invoice=$hospital->save('invoices',['patient_id'=>(string)$patients[$i],
                        'items'=>[['service_id'=>(string)$services[$i%3],'quantity'=>'1']],
                        'discount'=>'0','_request_key'=>Security::requestKey()]);
                    if($i<9){
                        $total=(int)$db->value('SELECT total_minor FROM invoices WHERE id=?',[$invoice]);
                        $amount=$i<5?$total:intdiv($total,2);
                        $hospital->save('payments',['invoice_id'=>(string)$invoice,'amount'=>number_format($amount/100,2,'.',''),
                            'method'=>'cash','reference'=>'DEMO-TODAY-'.$tag.'-'.($i+1),'_request_key'=>Security::requestKey()]);
                        $collected+=$amount;
                    }
                }
                Audit::log('seed_demo','dashboard',$dept,['synthetic_daily_batch']);
                return ['date'=>$day,'already_seeded'=>false,'patients'=>24,'appointments'=>18,'arrived'=>6,
                    'encounters'=>12,'active_admissions'=>8,'beds'=>18,'available_beds'=>7,'cleaning_beds'=>3,
                    'lab_orders'=>6,'imaging_orders'=>4,'prescriptions'=>4,'surgeries'=>2,
                    'draft_purchases'=>1,'invoices'=>12,'payments'=>9,'collections_afn'=>number_format($collected/100,2,'.','')];
            });
        } finally {$_SESSION=$oldSession;}
    }
}
