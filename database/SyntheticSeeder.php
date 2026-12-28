<?php
declare(strict_types=1);
use App\Support\{Database,Auth,Security};
use App\Services\HospitalService;
final class SyntheticSeeder {
    public static function run(int $administratorId): array {
        if(env('APP_ENV')==='production' || env('DEMO_MODE')!=='true') throw new RuntimeException('Synthetic seeding requires a non-production DEMO_MODE=true workspace.');
        $db=Database::get();
        if((int)$db->value('SELECT COUNT(*) FROM patients')>0 || (int)$db->value('SELECT COUNT(*) FROM departments')>0) throw new RuntimeException('Demo seeding is only allowed in an empty hospital database. Existing records were not changed.');
        return $db->transaction(function() use($db,$administratorId):array {
            $created=now();$base=['created_at'=>$created,'updated_at'=>$created,'created_by'=>$administratorId];
            $departments=[];
            foreach(['OPD'=>'Outpatient medicine','EMR'=>'Emergency','SUR'=>'General surgery','MAT'=>'Maternity','PED'=>'Pediatrics','LAB'=>'Laboratory','RAD'=>'Radiology','PHA'=>'Pharmacy'] as $code=>$name) $departments[$code]=$db->insert('departments',['name'=>$name,'code'=>$code,'status'=>'active',...$base]);
            $doctors=[];$staff=[];
            foreach([['Laila Rahimi','doctor','OPD'],['Ahmad Zahir','doctor','SUR'],['Farzana Noori','doctor','MAT'],['Omar Hamidi','doctor','PED'],['Maryam Azizi','doctor','EMR'],['Sahar Farahi','lab','LAB'],['Yousuf Hakimi','lab','LAB'],['Nadia Safi','nurse','MAT'],['Ramin Karimi','pharmacist','PHA'],['Fahim Nazari','cashier','OPD'],['Huma Habibi','radiology','RAD'],['Samira Akbari','reception','OPD']] as $i=>$person) {
                [$name,$role,$dept]=$person;
                $uid=$db->insert('users',['name'=>($role==='doctor'?'Dr. ':'').$name.' [Demo]','email'=>'demo.staff.'.($i+1).'@example.test','password_hash'=>password_hash(bin2hex(random_bytes(24)),PASSWORD_DEFAULT),'role'=>$role,'active'=>1,'must_change_password'=>1,'created_at'=>$created,'updated_at'=>$created]);
                if($role==='doctor')$doctors[]=$uid;$staff[$role][]=$uid;
                $db->insert('staff',['name'=>$name.' [Demo]','staff_code'=>'DEMO-ST-'.str_pad((string)($i+1),3,'0',STR_PAD_LEFT),'job_title'=>ucfirst($role),'department_id'=>$departments[$dept],'phone'=>null,'started_on'=>date('Y-m-d',strtotime('-180 days')),'status'=>'active',...$base]);
            }
            $wards=[];$beds=[];
            foreach([['General ward','OPD',12,'G'],['Surgical ward','SUR',8,'S'],['Maternity ward','MAT',8,'M'],['Pediatric ward','PED',8,'P']] as $i=>$ward) {
                $wid=$db->insert('wards',['name'=>$ward[0],'department_id'=>$departments[$ward[1]],'floor'=>'Floor '.($i<2?'1':'2'),...$base]);$wards[]=$wid;
                for($b=1;$b<=$ward[2];$b++) $beds[]=$db->insert('beds',['label'=>$ward[3].'-'.str_pad((string)$b,2,'0',STR_PAD_LEFT),'ward_id'=>$wid,'status'=>'available',...$base]);
            }
            $female=['Zahra','Fatima','Maryam','Amina','Laila','Sahar','Nadia','Huma','Farzana','Samira','Nargis','Roya'];
            $male=['Ahmad','Omar','Hamid','Farid','Yousuf','Ramin','Fahim','Bilal','Naeem','Wahid','Zubair','Latif'];
            $families=['Rahimi','Noori','Azizi','Safi','Hakimi','Karimi','Habibi','Farahi','Nazari','Hamidi','Akbari','Qasimi'];
            $provinces=['Kabul','Herat','Balkh','Nangarhar','Bamyan','Parwan','Kandahar','Baghlan'];$patients=[];
            for($i=0;$i<64;$i++) {
                $sex=$i%2?'male':'female';$given=$sex==='female'?$female[intdiv($i,2)%12]:$male[(int)(($i-1)/2)%12];
                $age=($i%9===0)?(3+$i%10):(21+$i%49);
                $patients[]=$db->insert('patients',['mrn'=>'DEMO-'.str_pad((string)($i+1),5,'0',STR_PAD_LEFT),'name'=>$given.' '.$families[($i*5+intdiv($i,12))%12],
                    'father_name'=>'Synthetic family record','sex'=>$sex,'date_of_birth'=>date('Y-m-d',strtotime('-'.$age.' years -'.($i*3%300).' days')),'birth_date_estimated'=>$i%7===0?'estimated':'exact','phone'=>null,'province'=>$provinces[$i%8],'district'=>'Training district','address'=>'SYNTHETIC TRAINING RECORD — not a real patient address.','national_id'=>null,'emergency_contact'=>null,'preferred_language'=>$i%3===0?'Pashto':'Dari','consent_status'=>'not_recorded','is_demo'=>1,...$base,'created_at'=>date('Y-m-d H:i:s',strtotime('-'.($i%14).' days'))]);
            }
            $encounters=[];$counts=[8,11,9,14,10,12,15];$patientIndex=0;
            for($day=6;$day>=0;$day--) {
                for($i=0;$i<$counts[6-$day];$i++) {
                    $pid=$patients[$patientIndex++%count($patients)];$doc=$doctors[$i%5];$stamp=date('Y-m-d',strtotime('-'.$day.' days')).' '.sprintf('%02d:%02d:00',8+intdiv($i,2),$i%2?30:0);$signed=$i%3===0;
                    $eid=$db->insert('encounters',['patient_id'=>$pid,'clinician_id'=>$doc,'kind'=>$i%8===0?'emergency':'outpatient','chief_complaint'=>'Training encounter — review workflow only.','clinical_notes'=>'Synthetic assessment and plan. No real clinical findings or treatment instructions.','diagnosis'=>'Not assessed — synthetic training record.','status'=>$signed?'signed':'open','signed_at'=>$signed?$stamp:null,'signed_by'=>$signed?$doc:null,...$base,'created_at'=>$stamp,'updated_at'=>$stamp]);$encounters[]=['id'=>$eid,'patient_id'=>$pid,'doctor'=>$doc,'status'=>$signed?'signed':'open'];
                }
            }
            for($i=0;$i<13;$i++) {
                $start=date('Y-m-d').' '.sprintf('%02d:%02d:00',8+intdiv($i,2),$i%2?30:0);
                $db->insert('appointments',['patient_id'=>$patients[$i],'doctor_id'=>$doctors[$i%5],'department_id'=>$departments[['OPD','SUR','MAT','PED','EMR'][$i%5]],'starts_at'=>$start,'ends_at'=>date('Y-m-d H:i:s',strtotime($start)+1200),'duration_minutes'=>20,'reason'=>'Synthetic training appointment.','status'=>$i<2?'arrived':($i===12?'completed':'scheduled'),...$base]);
            }
            foreach([0,1,2,3,4,5,12,13,14,20,21,22,23,28,29] as $i=>$bedIndex) $db->insert('admissions',['patient_id'=>$patients[$i+20],'bed_id'=>$beds[$bedIndex],'current_bed_id'=>$beds[$bedIndex],'current_patient_id'=>$patients[$i+20],'doctor_id'=>$doctors[$i%5],'reason'=>'Synthetic admission for bed-management training.','admitted_at'=>date('Y-m-d H:i:s',strtotime('-'.(1+$i%4).' days')),'status'=>'active',...$base]);
            foreach([0,2,5] as $i) $db->insert('allergies',['patient_id'=>$patients[$i],'substance'=>'Training allergy alert','reaction'=>'Synthetic reaction description — confirm real histories with patients.','status'=>'reported','notes'=>'Not a real clinical allergy.',...$base]);
            for($i=0;$i<9;$i++) $db->insert('lab_orders',['patient_id'=>$patients[$i],'encounter_id'=>null,'test_name'=>['Complete blood count','Blood glucose','Urinalysis'][$i%3],'specimen'=>['Blood','Blood','Urine'][$i%3],'priority'=>$i===0?'urgent':'routine','clinical_details'=>'Synthetic test request.','result_text'=>$i===8?'Synthetic result only — not a measured clinical value.':null,'resulted_by'=>$i===8?$staff['lab'][0]:null,'status'=>$i===8?'resulted':($i<3?'collected':'ordered'),...$base]);
            for($i=0;$i<5;$i++) $db->insert('radiology_orders',['patient_id'=>$patients[$i+10],'study'=>$i%2?'Chest radiograph':'Abdominal ultrasound','modality'=>$i%2?'X-ray':'Ultrasound','priority'=>'routine','clinical_details'=>'Synthetic imaging request. Not a real clinical indication.','status'=>'ordered',...$base]);
            $supplier=$db->insert('suppliers',['name'=>'Training Medical Supply [Synthetic]','contact_person'=>'Demo procurement contact','phone'=>null,'address'=>'Synthetic supplier. Not a real business.','status'=>'active',...$base]);
            $medicines=[];
            foreach([['Paracetamol','500 mg','tablet','tablet',100,250,150],['Amoxicillin','500 mg','capsule','capsule',80,140,500],['Oral rehydration salts','Manufacturer formulation','other','sachet',50,25,1500],['Normal saline','0.9% · 500 mL','injection','bottle',30,20,6500],['Sterile gauze','10 cm × 10 cm','device','pack',40,180,2000],['Disposable syringe','5 mL','device','unit',100,260,800]] as $i=>$med) {
                [$name,$strength,$form,$unit,$reorder,$qty,$cost]=$med;
                $mid=$db->insert('medicines',['name'=>$name,'strength'=>$strength,'dosage_form'=>$form,'unit'=>$unit,'reorder_level'=>$reorder,'status'=>'active',...$base]);$medicines[]=$mid;
                $batch=$db->insert('medicine_batches',['medicine_id'=>$mid,'batch_number'=>'DEMO-BATCH-'.($i+1),'expires_on'=>date('Y-m-d',strtotime('+'.(8+$i).' months')),'quantity_received'=>$qty,'quantity_available'=>$qty,'unit_cost_minor'=>$cost,'supplier_id'=>$supplier,...$base]);
                $db->insert('stock_movements',['batch_id'=>$batch,'kind'=>'receipt','quantity'=>$qty,'prescription_id'=>null,'user_id'=>$administratorId,'created_at'=>$created]);
            }
            $open=array_values(array_filter($encounters,fn($x)=>$x['status']==='open'));
            for($i=0;$i<7;$i++) $db->insert('prescriptions',['patient_id'=>$open[$i]['patient_id'],'encounter_id'=>$open[$i]['id'],'medicine_id'=>$medicines[$i%3],'prescriber_id'=>$open[$i]['doctor'],'quantity'=>6,'instructions'=>'TRAINING ONLY — no treatment instruction. A licensed clinician must author a real prescription.','status'=>'prescribed',...$base]);
            $services=[];
            foreach([['General consultation','OPD',30000],['Specialist consultation','SUR',50000],['Complete blood count','LAB',35000],['Ultrasound service','RAD',80000],['Ward accommodation / day','OPD',120000]] as $s) $services[]=$db->insert('service_catalog',['name'=>$s[0],'department_id'=>$departments[$s[1]],'price_minor'=>$s[2],'status'=>'active',...$base]);
            // Exercise the same financial services as the web forms, never write made-up totals.
            $oldSession=$_SESSION??[];$_SESSION['user_id']=$administratorId;$_SESSION['auth_version']=1;$hospital=new HospitalService();
            for($i=0;$i<12;$i++) {
                $invoice=$hospital->save('invoices',['patient_id'=>(string)$patients[$i],'items'=>[['service_id'=>(string)$services[$i%5],'quantity'=>'1']],'discount'=>'0','_request_key'=>Security::requestKey()]);
                if($i<9) {$total=$db->value('SELECT total_minor FROM invoices WHERE id=?',[$invoice]);$hospital->save('payments',['invoice_id'=>(string)$invoice,'amount'=>number_format((int)$total/100,2,'.',''),'method'=>$i%3?'cash':'bank_transfer','reference'=>'SYNTHETIC-RECEIPT-'.($i+1),'_request_key'=>Security::requestKey()]);}
            }
            $_SESSION=$oldSession;
            foreach([['Utilities','utilities',145000],['Training supplies','supplies',90000]] as $expense) $db->insert('expenses',['category'=>$expense[1],'description'=>$expense[0].' [synthetic]','amount_minor'=>$expense[2],'spent_on'=>date('Y-m-d'),'reference'=>'DEMO-EXP',...$base]);
            $db->insert('surgeries',['patient_id'=>$patients[2],'doctor_id'=>$doctors[1],'procedure_name'=>'Training theatre reservation — no clinical procedure','theatre'=>'Theatre 01','scheduled_at'=>date('Y-m-d',strtotime('+1 day')).' 09:00:00','ends_at'=>date('Y-m-d',strtotime('+1 day')).' 10:00:00','duration_minutes'=>60,'consent_status'=>'not_recorded','checklist_status'=>'not_recorded','notes'=>'Synthetic schedule only.','status'=>'scheduled',...$base]);
            foreach([0,2,4] as $i) $db->insert('maternity',['patient_id'=>$patients[$i],'visit_date'=>date('Y-m-d'),'gestational_weeks'=>null,'visit_type'=>'antenatal','assessment'=>'Synthetic visit; no real assessment.','plan'=>'Training only; no clinical instructions.','next_visit'=>date('Y-m-d',strtotime('+14 days')),...$base]);
            foreach(['A+','O+','B+','AB+'] as $i=>$group) $db->insert('blood_units',['unit_number'=>'DEMO-BLOOD-'.($i+1),'blood_group'=>$group,'component'=>'red_cells','collected_on'=>date('Y-m-d'),'expires_at'=>date('Y-m-d H:i:s',strtotime('+7 days')),'screening_status'=>'not_recorded','status'=>'quarantined','notes'=>'Synthetic inventory unit. Not available for transfusion.',...$base]);
            $db->insert('referrals',['patient_id'=>$patients[4],'destination'=>'Training referral facility [Synthetic]','reason'=>'Workflow demonstration only.','priority'=>'routine','status'=>'draft',...$base]);
            $db->insert('purchases',['supplier_id'=>$supplier,'medicine_id'=>$medicines[2],'quantity'=>100,'unit_cost_minor'=>1500,'total_minor'=>150000,'expected_on'=>date('Y-m-d',strtotime('+3 days')),'notes'=>'Synthetic replenishment order.','status'=>'draft',...$base]);
            foreach([['EQ-001','Ultrasound scanner','RAD','operational',14],['EQ-002','Patient monitor','EMR','operational',30],['EQ-003','Autoclave','SUR','maintenance',-2],['EQ-004','Laboratory centrifuge','LAB','operational',45]] as $asset) $db->insert('assets',['asset_tag'=>$asset[0],'name'=>$asset[1],'department_id'=>$departments[$asset[2]],'serial_number'=>'SYNTHETIC-'.$asset[0],'status'=>$asset[3],'next_service_on'=>date('Y-m-d',strtotime(($asset[4]>=0?'+':'').$asset[4].' days')),'notes'=>'Synthetic equipment record.',...$base]);
            return ['patients'=>count($patients),'departments'=>count($departments),'beds'=>count($beds),'encounters'=>count($encounters),'staff_accounts'=>array_sum(array_map('count',$staff)),'doctors'=>$doctors,'staff'=>$staff];
        });
    }
}
