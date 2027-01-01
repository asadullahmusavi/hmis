<?php
declare(strict_types=1);
/** Isolated regression suite. Never connects to the configured hospital database. */
if(PHP_SAPI!=='cli') exit;
$testDb=sys_get_temp_dir().'/sehat-test-'.bin2hex(random_bytes(8)).'.sqlite';
putenv('APP_ENV=testing');putenv('DB_DRIVER=sqlite');putenv('DB_DATABASE='.$testDb);putenv('DEMO_MODE=false');putenv('APP_KEY='.base64_encode(random_bytes(32)));
require dirname(__DIR__).'/app/bootstrap.php';
use App\Support\{Database,Auth,Audit,Security,Validator,ValidationException,Migrator};
use App\Services\HospitalService;
session_start();$_SERVER['REMOTE_ADDR']='127.0.0.1';
$results=[];$failures=0;$started=microtime(true);
function check(bool $condition,string $message='Assertion failed'):void {if(!$condition)throw new RuntimeException($message);}
function equal(mixed $actual,mixed $expected,string $message=''):void {if($actual!==$expected)throw new RuntimeException(($message?$message.': ':'').'expected '.var_export($expected,true).', got '.var_export($actual,true));}
function rejects(callable $fn,string $contains=''):void {
    try {$fn();}catch(ValidationException $e){if($contains!==''&&!str_contains(strtolower($e->getMessage()),strtolower($contains))) throw new RuntimeException('Wrong validation error: '.$e->getMessage());http_response_code(200);return;}
    throw new RuntimeException('The invalid action was not rejected.');
}
function test(string $name,callable $fn):void {global $results,$failures;try{$fn();$results[]=['name'=>$name,'passed'=>true];}catch(Throwable $e){$failures++;$results[]=['name'=>$name,'passed'=>false,'error'=>$e->getMessage()];}}
function actor(string $role):void {global $users;$_SESSION['user_id']=$users[$role];$_SESSION['auth_version']=1;}
function saveRecord(string $module,array $data,?int $id=null):int {global $service;return $service->save($module,['_request_key'=>Security::requestKey(),...$data],$id);}
function action(string $module,int $id,string $action,array $data=[]):void {global $service;$service->action($module,$id,$action,['_request_key'=>Security::requestKey(),...$data]);}
try {
Migrator::run();$db=Database::get();$service=new HospitalService();$users=[];$testPassword='Test-only-'.bin2hex(random_bytes(10));$hash=password_hash($testPassword,PASSWORD_DEFAULT);
foreach(['admin','doctor','doctor2','reception','nurse','lab','lab2','radiology','pharmacist','cashier','manager','blood_bank'] as $role) {
 $users[$role]=$db->insert('users',['name'=>'Test '.ucfirst($role),'email'=>$role.'@example.test','password_hash'=>$hash,'role'=>rtrim($role,'2'),'active'=>1,'must_change_password'=>0,'created_at'=>now(),'updated_at'=>now()]);
}
actor('admin');
test('Search input keeps Unicode characters intact at the boundary',function(){equal(\App\Support\SearchInput::text(str_repeat('ز',151)),str_repeat('ز',150));});
test('Search input escapes SQL wildcard and escape characters',function(){equal(\App\Support\SearchInput::pattern('a%_!'),'%a!%!_!!%');});
$patientData=['name'=>'زهرا — Synthetic patient','father_name'=>'Synthetic','sex'=>'female','date_of_birth'=>'1998-05-12','birth_date_estimated'=>'exact','phone'=>'','province'=>'Kabul','district'=>'Test district','address'=>'Test only','national_id'=>'FAKE-TEST-ID','emergency_contact'=>'','preferred_language'=>'Dari','consent_status'=>'not_recorded'];
$p1=saveRecord('patients',$patientData);$p2=saveRecord('patients',[...$patientData,'name'=>'Second synthetic patient','national_id'=>'']);
$department=saveRecord('departments',['name'=>'Test OPD','code'=>'T-OPD','status'=>'active']);
$ward=saveRecord('wards',['name'=>'Test ward','department_id'=>(string)$department,'floor'=>'1']);
$bed1=saveRecord('beds',['label'=>'T-01','ward_id'=>(string)$ward,'status'=>'available']);
$bed2=saveRecord('beds',['label'=>'T-02','ward_id'=>(string)$ward,'status'=>'available']);
$supplier=saveRecord('suppliers',['name'=>'Synthetic supplier','contact_person'=>'','phone'=>'','address'=>'','status'=>'active']);
$medicine=saveRecord('medicines',['name'=>'Synthetic test product','strength'=>'test only','dosage_form'=>'other','unit'=>'unit','reorder_level'=>'5','status'=>'active']);
$catalog=saveRecord('services',['name'=>'Synthetic service','department_id'=>(string)$department,'price'=>'125.75','status'=>'active']);

test('Migration can be rerun without deleting records',function()use($db){Migrator::run();equal((int)$db->value('SELECT COUNT(*) FROM patients'),2);});
test('Exact currency conversion avoids floating-point storage',fn()=>equal(Validator::minor('1234.56'),123456));
test('Currency rejects negative, exponent, and excessive precision',function(){foreach(['-1','1e3','2.001','NaN']as$v)rejects(fn()=>Validator::minor($v));});
test('Calendar validation rejects impossible dates',fn()=>rejects(fn()=>Validator::date('2026-02-30')));
test('Unicode patient names round-trip',fn()=>equal($db->value('SELECT name FROM patients WHERE id=?',[$p1]),$patientData['name']));
test('Unicode list previews and full detail values are readable',function(){
    $text=str_repeat('سلام',50).' FINAL';
    $preview=\App\Support\View::display('address',$text);
    check(preg_match('//u',$preview)===1,'Preview is invalid UTF-8');
    equal($preview,str_repeat('سلام',39).'س…');
    equal(\App\Support\View::display('address',$text,null,true),e($text));
    equal(\App\Support\View::display('address','<b>test</b>',null,true),e('<b>test</b>'));
});
test('Identity number is encrypted at rest',function()use($db,$p1){$stored=$db->value('SELECT national_id FROM patients WHERE id=?',[$p1]);check($stored!=='FAKE-TEST-ID');equal(Security::decrypt($stored),'FAKE-TEST-ID');});
test('Tampered encrypted identity does not decrypt',function(){ $v=Security::encrypt('sample');$raw=base64_decode($v);$raw[30]=chr(ord($raw[30])^1);equal(Security::decrypt(base64_encode($raw)),'[unavailable]');});
test('Registration accepts unknown DOB and optional phone',function()use($patientData,$db){$id=saveRecord('patients',[...$patientData,'name'=>'Unknown birth date','date_of_birth'=>'','birth_date_estimated'=>'unknown','national_id'=>'']);equal($db->value('SELECT date_of_birth FROM patients WHERE id=?',[$id]),null);});
test('Future birth dates are rejected',fn()=>rejects(fn()=>saveRecord('patients',[...$patientData,'date_of_birth'=>'2999-01-01'])));
test('Age entry normalizes calendar months and leap days without inventing exact accuracy',function(){
    $birth=\App\Support\PatientBirthInput::normalize(['_birth_mode'=>'age','_age_years'=>'1','_age_months'=>'0','date_of_birth'=>'2999-01-01','birth_date_estimated'=>'exact'],new DateTimeImmutable('2024-02-29'));
    equal($birth['date_of_birth'],'2023-02-28');equal($birth['birth_date_estimated'],'estimated');
    $infant=\App\Support\PatientBirthInput::normalize(['_birth_mode'=>'age','_age_months'=>'1'],new DateTimeImmutable('2027-03-31'));
    equal($infant['date_of_birth'],'2027-02-28');
    $zero=\App\Support\PatientBirthInput::normalize(['_birth_mode'=>'age','_age_years'=>'0'],new DateTimeImmutable('2027-03-31'));
    equal($zero['date_of_birth'],'2027-03-31');equal($zero['birth_date_estimated'],'estimated');
});
test('Unknown ages stay unknown and explicit DOB preserves exact date',function(){
    $unknown=\App\Support\PatientBirthInput::normalize(['_birth_mode'=>'age','_age_years'=>'','_age_months'=>'']);
    equal($unknown['date_of_birth'],'');equal($unknown['birth_date_estimated'],'unknown');
    $exact=['_birth_mode'=>'dob','date_of_birth'=>'1990-05-12','birth_date_estimated'=>'exact','_age_years'=>'20'];
    equal(\App\Support\PatientBirthInput::normalize($exact),$exact);
    equal(\App\Support\PatientBirthInput::ageParts(null),null);
});
test('Invalid age and birth mode inputs fail closed',function(){
    foreach([['_birth_mode'=>'age','_age_years'=>'131'],['_birth_mode'=>'age','_age_months'=>'12'],['_birth_mode'=>'age','_age_years'=>'-1'],['_birth_mode'=>'age','_age_years'=>['1']],['_birth_mode'=>'invalid']] as $bad)
        rejects(fn()=>\App\Support\PatientBirthInput::normalize($bad));
});
test('Forged select values are rejected',fn()=>rejects(fn()=>saveRecord('patients',[...$patientData,'province'=>'<script>bad</script>'])));
test('Duplicate create token returns the original record',function()use($patientData,$service,$db){$input=[...$patientData,'name'=>'Idempotent synthetic registration','_request_key'=>Security::requestKey(),'national_id'=>''];$id=$service->save('patients',$input);$before=$db->value('SELECT COUNT(*) FROM patients');equal($service->save('patients',$input),$id);equal($db->value('SELECT COUNT(*) FROM patients'),$before);});
test('Possible duplicate needs current review and explicit confirmation',function()use($patientData,$p1,$service,$db){
    $input=[...$patientData,'_request_key'=>Security::requestKey(),'national_id'=>''];
    $before=(int)$db->value('SELECT COUNT(*) FROM patients');
    rejects(fn()=>$service->save('patients',$input),'possible duplicate');
    $review=(new \App\Services\PatientIntake())->duplicates($input);
    check(in_array($p1,array_column($review['candidates'],'id'),true));
    check(!array_key_exists('national_id',$review['candidates'][0]));
    rejects(fn()=>$service->save('patients',[...$input,'_duplicate_ack'=>'1','_duplicate_token'=>str_repeat('0',64)]),'possible duplicate');
    $changed=[...$input,'father_name'=>'Different family name'];
    rejects(fn()=>$service->save('patients',[...$changed,'_duplicate_ack'=>'1','_duplicate_token'=>$review['token']]),'possible duplicate');
    equal((int)$db->value('SELECT COUNT(*) FROM patients'),$before);
    $id=$service->save('patients',[...$input,'_duplicate_ack'=>'1','_duplicate_token'=>$review['token']]);
    check($id!==$p1);
    equal((int)$db->value('SELECT COUNT(*) FROM patients'),$before+1);
    equal((int)$db->value("SELECT COUNT(*) FROM audit_logs WHERE action='duplicate_review_confirmed' AND entity_id=?",[$id]),1);
});
test('Formatted shared phone produces possible candidates without exposing it',function()use($patientData){
    $p=saveRecord('patients',[...$patientData,'name'=>'Synthetic phone owner','phone'=>'+93 (700) 000-123','national_id'=>'']);
    $review=(new \App\Services\PatientIntake())->duplicates([...$patientData,'name'=>'Different synthetic person','phone'=>'93700000123','_request_key'=>Security::requestKey()]);
    check(in_array($p,array_column($review['candidates'],'id'),true));
    check(!array_key_exists('phone',$review['candidates'][0]));
});
test('Stale optimistic edits are rejected',function()use($patientData,$p2,$db){saveRecord('patients',[...$patientData,'name'=>'Updated patient','national_id'=>'','_version'=>'1'],$p2);rejects(fn()=>saveRecord('patients',[...$patientData,'_version'=>'1'],$p2),'another person');equal($db->value('SELECT name FROM patients WHERE id=?',[$p2]),'Updated patient');});
test('Duplicate department codes return validation errors',fn()=>rejects(fn()=>saveRecord('departments',['name'=>'Duplicate','code'=>'T-OPD','status'=>'active']),'already in use'));
test('Reception cannot write clinical encounters',function()use($p1){actor('reception');rejects(fn()=>saveRecord('encounters',['patient_id'=>(string)$p1,'kind'=>'outpatient','chief_complaint'=>'Test']),'permission');actor('admin');});
test('Cashier cannot view clinical encounters or audit data',function(){actor('cashier');check(!Auth::can('encounters.view'));check(!Auth::can('audit.view'));check(Auth::can('payments.write'));actor('admin');});
test('Laboratory role cannot retrieve the patient registry',function(){actor('lab');check(!Auth::can('patients.view'));check(Auth::can('labs.view'));actor('admin');});

$appointmentData=['patient_id'=>(string)$p1,'doctor_id'=>(string)$users['doctor'],'department_id'=>(string)$department,'starts_at'=>'2030-01-10T09:00','duration_minutes'=>'30','reason'=>'Test'];
$appt=saveRecord('appointments',$appointmentData);
test('Overlapping clinician appointments are rejected',fn()=>rejects(fn()=>saveRecord('appointments',[...$appointmentData,'starts_at'=>'2030-01-10T09:15']),'already has'));
test('Adjacent clinician appointments are accepted',function()use($appointmentData){check(saveRecord('appointments',[...$appointmentData,'starts_at'=>'2030-01-10T09:30'])>0);});
test('Appointment cannot complete before check-in',fn()=>rejects(fn()=>action('appointments',$appt,'complete')));
test('Check-in and completion follow the state machine',function()use($appt,$db){action('appointments',$appt,'arrive');action('appointments',$appt,'complete');equal($db->value('SELECT status FROM appointments WHERE id=?',[$appt]),'completed');});
actor('doctor');$enc=saveRecord('encounters',['patient_id'=>(string)$p1,'kind'=>'outpatient','chief_complaint'=>'Test only','clinical_notes'=>'Synthetic assessment and plan','diagnosis'=>'Not a real diagnosis']);
$rxData=['patient_id'=>(string)$p1,'encounter_id'=>(string)$enc,'medicine_id'=>(string)$medicine,'quantity'=>'6','instructions'=>'TEST ONLY — no treatment instruction.'];
$rx=saveRecord('prescriptions',$rxData);
test('Cross-patient encounter association is rejected',fn()=>rejects(fn()=>saveRecord('vitals',['patient_id'=>(string)$p2,'encounter_id'=>(string)$enc,'recorded_at'=>'2030-01-10T09:00']),'does not belong'));
test('Another clinician cannot edit the encounter',function()use($service,$enc){actor('doctor2');$row=$service->get('encounters',$enc);check(!$service->editable('encounters',$row));actor('doctor');});
test('Signing requires explicit review confirmation',fn()=>rejects(fn()=>action('encounters',$enc,'sign'),'confirm'));
test('Signing locks an encounter against edits',function()use($enc,$service){action('encounters',$enc,'sign',['confirm'=>'1']);$row=$service->get('encounters',$enc);check(!$service->editable('encounters',$row));rejects(fn()=>saveRecord('encounters',['_version'=>'2'],$enc),'locked');});
test('Signed encounter accepts a separate addendum',function()use($p1,$enc){check(saveRecord('notes',['patient_id'=>(string)$p1,'encounter_id'=>(string)$enc,'note_type'=>'addendum','body'=>'Synthetic correction; original retained.'])>0);});
test('Prescribing on a signed encounter is blocked',fn()=>rejects(fn()=>saveRecord('prescriptions',$rxData),'signed records'));
actor('admin');
test('Admission requires explicit identity and assignment confirmation',fn()=>rejects(fn()=>saveRecord('admissions',['patient_id'=>(string)$p1,'bed_id'=>(string)$bed1,'doctor_id'=>(string)$users['doctor'],'reason'=>'Test admission']),'confirm'));
$admission=saveRecord('admissions',['patient_id'=>(string)$p1,'bed_id'=>(string)$bed1,'doctor_id'=>(string)$users['doctor'],'reason'=>'Test admission','_admission_confirm'=>'1']);
test('The same bed cannot have two active admissions',fn()=>rejects(fn()=>saveRecord('admissions',['patient_id'=>(string)$p2,'bed_id'=>(string)$bed1,'doctor_id'=>(string)$users['doctor'],'reason'=>'Test']),'not available'));
test('A patient cannot have two active admissions',fn()=>rejects(fn()=>saveRecord('admissions',['patient_id'=>(string)$p1,'bed_id'=>(string)$bed2,'doctor_id'=>(string)$users['doctor'],'reason'=>'Test']),'already has'));
test('Reception cannot clinically discharge a patient',function()use($admission){actor('reception');rejects(fn()=>action('admissions',$admission,'discharge',['discharge_summary'=>'Test']),'permission');actor('admin');});
test('Bed transfer preserves history and requires cleaning',function()use($admission,$bed1,$bed2,$db){action('admissions',$admission,'transfer',['bed_id'=>(string)$bed2,'transfer_reason'=>'Synthetic transfer']);equal((int)$db->value('SELECT current_bed_id FROM admissions WHERE id=?',[$admission]),$bed2);equal($db->value('SELECT status FROM beds WHERE id=?',[$bed1]),'cleaning');equal((int)$db->value('SELECT COUNT(*) FROM admission_transfers WHERE admission_id=?',[$admission]),1);});
test('Discharge releases assignment but marks bed for cleaning',function()use($admission,$bed2,$db){action('admissions',$admission,'discharge',['discharge_summary'=>'Synthetic discharge summary.']);equal($db->value('SELECT current_bed_id FROM admissions WHERE id=?',[$admission]),null);equal($db->value('SELECT current_patient_id FROM admissions WHERE id=?',[$admission]),null);equal($db->value('SELECT status FROM beds WHERE id=?',[$bed2]),'cleaning');});
test('Closed admission cannot be discharged twice',fn()=>rejects(fn()=>action('admissions',$admission,'discharge',['discharge_summary'=>'Test'])));

$lab=saveRecord('labs',['patient_id'=>(string)$p1,'encounter_id'=>'','test_name'=>'Synthetic assay','specimen'=>'Test specimen','priority'=>'routine','clinical_details'=>'Test only']);
actor('lab');
test('Lab result requires result text',fn()=>rejects(fn()=>action('labs',$lab,'result',['result_text'=>''])));
test('Lab technician enters a preliminary result',function()use($lab,$db){action('labs',$lab,'result',['result_text'=>'Synthetic test result','units'=>'test units','reference_range'=>'test only','result_flag'=>'not_flagged']);equal($db->value('SELECT status FROM lab_orders WHERE id=?',[$lab]),'resulted');});
test('Result author cannot release their own result',fn()=>rejects(fn()=>action('labs',$lab,'release',['confirm'=>'1']),'different authorized'));
actor('lab2');
test('Independent reviewer can release a result',function()use($lab,$db){action('labs',$lab,'release',['confirm'=>'1']);equal($db->value('SELECT status FROM lab_orders WHERE id=?',[$lab]),'released');});
test('Released diagnostic results cannot be overwritten',fn()=>rejects(fn()=>action('labs',$lab,'result',['result_text'=>'Overwrite'])));
actor('pharmacist');
$stock=['medicine_id'=>(string)$medicine,'batch_number'=>'TEST-01','expires_on'=>date('Y-m-d',strtotime('+1 month')),'quantity_received'=>'4','unit_cost'=>'10.00','supplier_id'=>(string)$supplier];
$batch1=saveRecord('stock',$stock);$batch2=saveRecord('stock',[...$stock,'batch_number'=>'TEST-02','expires_on'=>date('Y-m-d',strtotime('+2 months')),'quantity_received'=>'5']);
test('Expired stock cannot be received as available',fn()=>rejects(fn()=>saveRecord('stock',[...$stock,'batch_number'=>'EXPIRED','expires_on'=>'2000-01-01']),'expired'));
test('Duplicate manufacturer batch is rejected',fn()=>rejects(fn()=>saveRecord('stock',$stock),'already exists'));
test('Dispensing requires identity and allergy review',fn()=>rejects(fn()=>action('prescriptions',$rx,'dispense'),'confirm'));
$dispenseKey=Security::requestKey();
test('Dispensing consumes earliest expiry batches first',function()use($service,$rx,$dispenseKey,$db,$batch1,$batch2){$service->action('prescriptions',$rx,'dispense',['_request_key'=>$dispenseKey,'confirm'=>'1']);equal((int)$db->value('SELECT quantity_available FROM medicine_batches WHERE id=?',[$batch1]),0);equal((int)$db->value('SELECT quantity_available FROM medicine_batches WHERE id=?',[$batch2]),3);equal((int)$db->value('SELECT SUM(quantity) FROM stock_movements WHERE prescription_id=?',[$rx]),-6);});
test('Retrying the same dispense cannot deduct twice',function()use($service,$rx,$dispenseKey,$db,$batch2){$service->action('prescriptions',$rx,'dispense',['_request_key'=>$dispenseKey,'confirm'=>'1']);equal((int)$db->value('SELECT quantity_available FROM medicine_batches WHERE id=?',[$batch2]),3);});
test('A second distinct dispense request is blocked',fn()=>rejects(fn()=>action('prescriptions',$rx,'dispense',['confirm'=>'1']),'already been'));
actor('doctor');$enc2=saveRecord('encounters',['patient_id'=>(string)$p1,'kind'=>'outpatient','chief_complaint'=>'Test only','clinical_notes'=>'Synthetic plan','diagnosis'=>'Test']);$rx2=saveRecord('prescriptions',[...$rxData,'encounter_id'=>(string)$enc2]);actor('pharmacist');
test('Insufficient stock rolls back all changes',function()use($rx2,$db,$batch2){rejects(fn()=>action('prescriptions',$rx2,'dispense',['confirm'=>'1']),'insufficient');equal((int)$db->value('SELECT quantity_available FROM medicine_batches WHERE id=?',[$batch2]),3);equal($db->value('SELECT status FROM prescriptions WHERE id=?',[$rx2]),'prescribed');});
test('Stock receipt records are append-only',fn()=>rejects(fn()=>saveRecord('stock',[...$stock,'_version'=>'1'],$batch1),'locked'));
actor('admin');
$invoiceInput=['patient_id'=>(string)$p1,'items'=>[['service_id'=>(string)$catalog,'quantity'=>'2','unit_price_minor'=>'1']],'discount'=>'1.50'];
$invoice=saveRecord('invoices',$invoiceInput);
test('Invoice total uses authoritative catalog prices',fn()=>equal((int)$db->value('SELECT total_minor FROM invoices WHERE id=?',[$invoice]),25000));
test('Invoice discount cannot exceed subtotal',fn()=>rejects(fn()=>saveRecord('invoices',[...$invoiceInput,'discount'=>'99999']),'cannot exceed'));
test('Nested invoice identifiers are rejected without invalid array casts',fn()=>rejects(fn()=>saveRecord('invoices',[...$invoiceInput,'items'=>[['service_id'=>['1'],'quantity'=>'1']]]),'valid services'));
test('Invoice total is bounded by the accounting subsystem limit',function()use($db,$catalog,$invoiceInput){
    $old=$db->value('SELECT price_minor FROM service_catalog WHERE id=?',[$catalog]);
    try{$db->update('service_catalog',$catalog,['price_minor'=>\App\Support\AccountingInput::MAX_MINOR]);rejects(fn()=>saveRecord('invoices',[...$invoiceInput,'discount'=>'0']),'accounting amount limit');}
    finally{$db->update('service_catalog',$catalog,['price_minor'=>(int)$old]);}
});
test('Financial status tones agree with their explicit labels',function(){equal(badge_tone('unpaid'),'amber');equal(badge_tone('partial'),'amber');equal(badge_tone('paid'),'green');equal(badge_tone('void'),'red');});
actor('cashier');
test('Cashier cannot authorize a discount',fn()=>rejects(fn()=>saveRecord('invoices',$invoiceInput),'administrator'));
$payment=['invoice_id'=>(string)$invoice,'amount'=>'50.25','method'=>'cash','reference'=>'Test receipt','_request_key'=>Security::requestKey()];
test('Partial payment updates the invoice balance exactly',function()use($service,$payment,$invoice,$db){$service->save('payments',$payment);equal((int)$db->value('SELECT paid_minor FROM invoices WHERE id=?',[$invoice]),5025);equal($db->value('SELECT status FROM invoices WHERE id=?',[$invoice]),'partial');});
test('Payment retry is idempotent',function()use($service,$payment,$invoice,$db){$service->save('payments',$payment);equal((int)$db->value('SELECT COUNT(*) FROM payments WHERE invoice_id=?',[$invoice]),1);});
test('Overpayment is rejected without creating a receipt',function()use($invoice,$db){rejects(fn()=>saveRecord('payments',['invoice_id'=>(string)$invoice,'amount'=>'200.00','method'=>'cash','reference'=>'']),'exceeds');equal((int)$db->value('SELECT COUNT(*) FROM payments WHERE invoice_id=?',[$invoice]),1);});
test('Final payment marks invoice paid',function()use($invoice,$db){saveRecord('payments',['invoice_id'=>(string)$invoice,'amount'=>'199.75','method'=>'cash','reference'=>'']);equal((int)$db->value('SELECT paid_minor FROM invoices WHERE id=?',[$invoice]),25000);equal($db->value('SELECT status FROM invoices WHERE id=?',[$invoice]),'paid');});
test('A paid invoice rejects additional payments',fn()=>rejects(fn()=>saveRecord('payments',['invoice_id'=>(string)$invoice,'amount'=>'0.01','method'=>'cash','reference'=>''])));
 test('Settled invoices are not selectable in payment entry',function()use($service,$invoice){$rows=$service->options('payments','invoice_id','',$invoice);check(!in_array($invoice,array_map('intval',array_column($rows,'id')),true));});
actor('admin');
$po=saveRecord('purchases',['supplier_id'=>(string)$supplier,'medicine_id'=>(string)$medicine,'quantity'=>'10','unit_cost'=>'2.50','expected_on'=>'2030-02-01','notes'=>'Test']);
test('Purchase totals are calculated on the server',fn()=>equal((int)$db->value('SELECT total_minor FROM purchases WHERE id=?',[$po]),2500));
test('Purchase cannot be received before approval',fn()=>rejects(fn()=>action('purchases',$po,'receive',['batch_number'=>'PO-01','expires_on'=>'2031-01-01'])));
test('Purchase receipt creates a batch and stock movement',function()use($po,$db){action('purchases',$po,'approve');action('purchases',$po,'receive',['batch_number'=>'PO-01','expires_on'=>'2031-01-01']);equal($db->value('SELECT status FROM purchases WHERE id=?',[$po]),'received');$batch=(int)$db->value('SELECT batch_id FROM purchases WHERE id=?',[$po]);equal((int)$db->value('SELECT quantity_available FROM medicine_batches WHERE id=?',[$batch]),10);});
test('Purchase receipt cannot be repeated',fn()=>rejects(fn()=>action('purchases',$po,'receive',['batch_number'=>'PO-02','expires_on'=>'2031-01-01'])));
$blood=['unit_number'=>'TEST-BLOOD','blood_group'=>'O+','component'=>'red_cells','collected_on'=>date('Y-m-d'),'expires_at'=>date('Y-m-d\TH:i',strtotime('+2 days')),'screening_status'=>'not_recorded','status'=>'available','notes'=>'Test only'];
test('Unscreened blood cannot be marked available',fn()=>rejects(fn()=>saveRecord('blood',$blood),'documented-screening'));
test('Expired blood cannot be marked available',fn()=>rejects(fn()=>saveRecord('blood',[...$blood,'screening_status'=>'documented','expires_at'=>'2000-01-01T12:00'])));
$surgery=['patient_id'=>(string)$p1,'doctor_id'=>(string)$users['doctor'],'procedure_name'=>'Synthetic reservation','theatre'=>'TEST-OR','scheduled_at'=>'2030-04-01T09:00','duration_minutes'=>'60','consent_status'=>'not_recorded','checklist_status'=>'not_recorded','notes'=>'Test'];$surg=saveRecord('surgeries',$surgery);
test('Overlapping theatre reservations are rejected',fn()=>rejects(fn()=>saveRecord('surgeries',[...$surgery,'doctor_id'=>(string)$users['doctor2'],'scheduled_at'=>'2030-04-01T09:30']),'already booked'));
test('Surgery completion requires recorded consent and checklist',fn()=>rejects(fn()=>action('surgeries',$surg,'complete'),'document'));
test('SQL injection-like text is stored as data',function()use($patientData,$db){$attack="Test'); DROP TABLE patients; --";$id=saveRecord('patients',[...$patientData,'name'=>$attack,'national_id'=>'']);equal($db->value('SELECT name FROM patients WHERE id=?',[$id]),$attack);check((int)$db->value('SELECT COUNT(*) FROM patients')>0);});
test('Output encoding prevents HTML injection',fn()=>equal(e('<script>alert("x")</script>'),'&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;'));
test('Missing CSRF token is rejected',function(){$_POST=[];rejects(fn()=>Security::verify(),'expired');});
test('Correct CSRF token is accepted',function(){$_POST=['_csrf'=>Security::token()];Security::verify();});
test('Audit records the actor, entity, action and field names without clinical text',function()use($db,$users,$p1){
 $event=$db->one("SELECT * FROM audit_logs WHERE entity='patients' AND entity_id=? AND action='create' ORDER BY id LIMIT 1",[$p1]);
 check($event!==null,'Patient creation audit event is missing');
 equal((int)$event['user_id'],$users['admin']);
 check(in_array('name',json_decode($event['field_names'],true),true));
 foreach(['sign','transfer','discharge','release','dispense','issue','payment','receive'] as $action) {
  check((int)$db->value('SELECT COUNT(*) FROM audit_logs WHERE action=?',[$action])>0,'Missing audit action: '.$action);
 }
 $fields=implode(' ',array_column($db->all('SELECT field_names FROM audit_logs'),'field_names'));
 check(!str_contains($fields,'Synthetic assessment')&&!str_contains($fields,'FAKE-TEST-ID'),'Audit contains raw clinical data');
});
test('Password validation preserves leading and trailing spaces',fn()=>equal(Validator::password(['password'=>'  meaningful secret  '],'password'),'  meaningful secret  '));
test('Password validation rejects arrays and null bytes',function(){rejects(fn()=>Validator::password(['password'=>[]],'password'));rejects(fn()=>Validator::password(['password'=>"bad\0value"],'password'));});
test('Session version revocation invalidates authentication',function()use($db,$users){actor('nurse');$db->update('users',$users['nurse'],['auth_version'=>2]);equal(Auth::user(),null);actor('admin');});
test('Disabled accounts cannot authenticate',function()use($db,$users,$testPassword){$db->update('users',$users['nurse'],['active'=>0]);check(!Auth::attempt('nurse@example.test',$testPassword));actor('admin');});
test('Valid credentials authenticate with a regenerated session',function()use($testPassword){check(Auth::attempt('admin@example.test',$testPassword));equal(Auth::user()['role'],'admin');});
test('Repeated failed sign-ins are rate-limited',function(){$_SERVER['REMOTE_ADDR']='198.51.100.24';for($i=0;$i<8;$i++)check(!Auth::attempt('missing@example.test','wrong'));rejects(fn()=>Auth::attempt('missing@example.test','wrong'),'too many');$_SERVER['REMOTE_ADDR']='127.0.0.1';});

/* Catalog trash: all mutations below are on the isolated test database. */
actor('admin');
test('Trash migration is additive and repeatable',function()use($db){
    $before=$db->value('SELECT COUNT(*) FROM patients');
    \App\Support\TrashMigration::migrate();\App\Support\TrashMigration::migrate();
    check(\App\Support\TrashMigration::ready());
    equal($db->value('SELECT COUNT(*) FROM patients'),$before);
});
test('Trash denies linked patients, clinical records and non-admin actions',function()use($p1,$supplier){
    $trash=new \App\Services\TrashService();
    $input=['_version'=>'1','confirm'=>'1','reason'=>'Synthetic test'];
    \App\Support\PatientRegistryMigration::migrate();
    $row=\App\Support\Database::get()->one('SELECT record_version FROM patients WHERE id=?',[$p1]);
    rejects(fn()=>$trash->move('patients',$p1,array_replace($input,['_version'=>(string)$row['record_version']])),'referenced');
    rejects(fn()=>$trash->move('encounters',1,$input),'protected');
    actor('manager');rejects(fn()=>$trash->move('suppliers',$supplier,$input),'permission');actor('admin');
});
test('Trash respects foreign keys even when a dependent table uses cascading deletes',function()use($db){
    $id=saveRecord('medicines',['name'=>'Synthetic unused catalog test','strength'=>'test','dosage_form'=>'other','unit'=>'unit','reorder_level'=>'1','status'=>'active']);
    $db->raw('CREATE TABLE trash_test_reference (id INTEGER PRIMARY KEY, medicine_id INTEGER NOT NULL REFERENCES medicines(id) ON DELETE CASCADE)');
    $db->insert('trash_test_reference',['medicine_id'=>$id]);
    $trash=new \App\Services\TrashService();
    rejects(fn()=>$trash->move('medicines',$id,['_version'=>'1','confirm'=>'1','reason'=>'Synthetic dependency check']),'referenced');
    equal((int)$db->value('SELECT COUNT(*) FROM medicines WHERE id=?',[$id]),1);
    equal((int)$db->value('SELECT COUNT(*) FROM trash_test_reference WHERE medicine_id=?',[$id]),1);
    $db->raw('DROP TABLE trash_test_reference');
});
test('Trash moves, encrypts, restores the original ID and prevents stale retries',function()use($db){
    $id=saveRecord('suppliers',['name'=>'Synthetic private catalog trash test','contact_person'=>'','phone'=>'','address'=>'','status'=>'active']);
    $trash=new \App\Services\TrashService();$input=['_version'=>'1','confirm'=>'1','reason'=>'Synthetic correction'];
    rejects(fn()=>$trash->move('suppliers',$id,array_replace($input,['_version'=>'0'])),'changed');
    rejects(fn()=>$trash->move('suppliers',$id,array_replace($input,['confirm'=>'0'])),'confirm');
    $entry=$trash->move('suppliers',$id,$input);
    equal((int)$db->value('SELECT COUNT(*) FROM suppliers WHERE id=?',[$id]),0);
    check(!str_contains($db->value('SELECT snapshot_cipher FROM record_trash WHERE id=?',[$entry]),'Synthetic private'));
    equal($trash->listing('trashed','suppliers',(string)$id,1)['rows'][0]['label'],'Synthetic private catalog trash test');
    rejects(fn()=>$trash->move('suppliers',$id,$input),'already');
    $restored=$trash->restore($entry,['confirm'=>'1','reason'=>'Synthetic restoration']);
    equal($restored['id'],$id);
    equal((int)$db->value('SELECT record_version FROM suppliers WHERE id=?',[$id]),2);
    equal($db->value('SELECT name FROM suppliers WHERE id=?',[$id]),'Synthetic private catalog trash test');
    equal($db->value('SELECT state FROM record_trash WHERE id=?',[$entry]),'restored');
    equal($db->value('SELECT snapshot_cipher FROM record_trash WHERE id=?',[$entry]),null);
    $history=$trash->listing('restored','suppliers',(string)$id,1)['rows'][0];
    equal($history['reason'],'Synthetic correction');equal($history['closed_reason'],'Synthetic restoration');
    rejects(fn()=>$trash->restore($entry,['confirm'=>'1','reason'=>'Duplicate']),'resolved');
    rejects(fn()=>$trash->move('suppliers',$id,$input),'changed');
});
test('Trash protects the recovery period and requires password and explicit confirmation',function()use($db,$testPassword){
    $id=saveRecord('suppliers',['name'=>'Synthetic permanent trash test','contact_person'=>'','phone'=>'','address'=>'','status'=>'active']);
    $trash=new \App\Services\TrashService();
    $entry=$trash->move('suppliers',$id,['_version'=>'1','confirm'=>'1','reason'=>'Synthetic deletion']);
    $input=['confirm'=>'1','reason'=>'Synthetic purge','confirmation'=>'DELETE','current_password'=>$testPassword];
    rejects(fn()=>$trash->purge($entry,array_replace($input,['confirmation'=>'no'])),'type DELETE');
    rejects(fn()=>$trash->purge($entry,$input),'period');
    $db->update('record_trash',$entry,['retain_until'=>'2000-01-01 00:00:00']);
    rejects(fn()=>$trash->purge($entry,array_replace($input,['current_password'=>'wrong'])),'password');
    equal($db->value('SELECT state FROM record_trash WHERE id=?',[$entry]),'trashed');
    $trash->purge($entry,$input);
    equal($db->value('SELECT state FROM record_trash WHERE id=?',[$entry]),'purged');
    equal($db->value('SELECT snapshot_cipher FROM record_trash WHERE id=?',[$entry]),null);
    equal((int)$db->value("SELECT COUNT(*) FROM audit_logs WHERE entity='suppliers' AND entity_id=? AND action IN ('trash_move','trash_purge')",[$id]),2);
    rejects(fn()=>$trash->restore($entry,['confirm'=>'1','reason'=>'Invalid restoration']),'resolved');
});

/* Patient registry decisions on fictional isolated records. */
test('Patient registry migration is additive and repeatable',function()use($db){
    $before=(int)$db->value('SELECT COUNT(*) FROM patients');
    \App\Support\PatientRegistryMigration::migrate();\App\Support\PatientRegistryMigration::migrate();
    equal((int)$db->value('SELECT COUNT(*) FROM patients'),$before);
});
test('Unused patient registration can move to Trash and restore original MRN and identity',function()use($db){
    $id=$db->insert('patients',['mrn'=>'PAT-TRASH-TEST','name'=>'Synthetic unused patient','sex'=>'female','province'=>'Kabul','preferred_language'=>'Dari','consent_status'=>'not_recorded','created_at'=>now(),'updated_at'=>now()]);
    $trash=new \App\Services\TrashService();
    $entry=$trash->move('patients',$id,['_version'=>'1','confirm'=>'1','reason'=>'Erroneous synthetic registration']);
    equal((int)$db->value('SELECT COUNT(*) FROM patients WHERE id=?',[$id]),0);
    equal($trash->listing('trashed','patients',(string)$id,1)['rows'][0]['mrn'],'PAT-TRASH-TEST');
    equal($trash->restore($entry,['confirm'=>'1','reason'=>'Restore synthetic registration'])['id'],$id);
    equal($db->value('SELECT mrn FROM patients WHERE id=?',[$id]),'PAT-TRASH-TEST');
    equal((int)$db->value('SELECT record_version FROM patients WHERE id=?',[$id]),2);
});
test('Patient purge additionally requires retention review',function()use($db,$testPassword){
    $id=$db->insert('patients',['mrn'=>'PAT-PURGE-TEST','name'=>'Synthetic unused purge patient','sex'=>'female','province'=>'Kabul','preferred_language'=>'Dari','consent_status'=>'not_recorded','created_at'=>now(),'updated_at'=>now()]);
    $trash=new \App\Services\TrashService();
    $entry=$trash->move('patients',$id,['_version'=>'1','confirm'=>'1','reason'=>'Erroneous synthetic registration']);
    $db->update('record_trash',$entry,['retain_until'=>'2000-01-01 00:00:00']);
    $input=['confirm'=>'1','reason'=>'Synthetic retention test','confirmation'=>'DELETE','current_password'=>$testPassword];
    rejects(fn()=>$trash->purge($entry,$input),'retention');
    $trash->purge($entry,$input+['retention_review'=>'1']);
    equal($db->value('SELECT state FROM record_trash WHERE id=?',[$entry]),'purged');
});
test('Archive preserves history, excludes new care and is reversible',function()use($db,$service){
    $id=$db->insert('patients',['mrn'=>'PAT-ARCHIVE-TEST','name'=>'Synthetic archive patient','sex'=>'female','province'=>'Kabul','preferred_language'=>'Dari','consent_status'=>'not_recorded','created_at'=>now(),'updated_at'=>now()]);
    $vital=$db->insert('vitals',['patient_id'=>$id,'recorded_at'=>now(),'pulse_bpm'=>72,'created_at'=>now(),'updated_at'=>now()]);
    $registry=new \App\Services\PatientRegistry();
    $input=['_version'=>'1','confirm'=>'1','reason'=>'Inactive synthetic registration'];
    actor('doctor');rejects(fn()=>$registry->change($id,'archive',$input),'permission');actor('admin');
    equal($registry->change($id,'archive',$input),$id);
    equal(\App\Services\PatientRegistry::state($id)['state'],'archived');
    equal((int)$db->value('SELECT patient_id FROM vitals WHERE id=?',[$vital]),$id);
    equal($service->get('patients',$id)['mrn'],'PAT-ARCHIVE-TEST');
    check(!in_array($id,array_map('intval',array_column($service->options('vitals','patient_id','PAT-ARCHIVE-TEST',$id),'id')),true));
    check(!in_array($id,array_map('intval',array_column($service->options('admissions','patient_id','PAT-ARCHIVE-TEST',$id),'id')),true));
    rejects(fn()=>$db->transaction(fn()=>\App\Services\PatientRegistry::assertActive($id)),'archived');
    rejects(fn()=>(new \App\Services\TrashService())->move('patients',$id,array_replace($input,['_version'=>'2'])),'archived');
    equal($registry->change($id,'reactivate',array_replace($input,['_version'=>'2'])), $id);
    equal(\App\Services\PatientRegistry::state($id),null);
    equal((int)$db->value('SELECT COUNT(*) FROM patient_registry_events WHERE patient_id=?',[$id]),2);
});
test('Patient archive refuses unfinished care',function()use($db,$users,$department){
    $id=$db->insert('patients',['mrn'=>'PAT-ACTIVE-TEST','name'=>'Synthetic active care patient','sex'=>'female','province'=>'Kabul','preferred_language'=>'Dari','consent_status'=>'not_recorded','created_at'=>now(),'updated_at'=>now()]);
    $db->insert('appointments',['patient_id'=>$id,'doctor_id'=>$users['doctor'],'department_id'=>$department,'starts_at'=>now(),'ends_at'=>date('Y-m-d H:i:s',time()+1800),'duration_minutes'=>30,'status'=>'scheduled','created_at'=>now(),'updated_at'=>now()]);
    rejects(fn()=>(new \App\Services\PatientRegistry())->change($id,'archive',['_version'=>'1','confirm'=>'1','reason'=>'Synthetic test']),'unfinished');
    equal(\App\Services\PatientRegistry::state($id),null);
});
test('Merge preserves both identities, refuses identity conflicts and linked sources, and supports undo',function()use($db,$testPassword){
    $identity=['name'=>'Synthetic duplicate identity','father_name'=>'Synthetic family','sex'=>'female','date_of_birth'=>'1990-01-01','birth_date_estimated'=>'exact','province'=>'Kabul','preferred_language'=>'Dari','consent_status'=>'not_recorded','created_at'=>now(),'updated_at'=>now()];
    $a=$db->insert('patients',['mrn'=>'PAT-MERGE-A',...$identity]);$b=$db->insert('patients',['mrn'=>'PAT-MERGE-B',...$identity]);
    $c=$db->insert('patients',['mrn'=>'PAT-MERGE-C',...array_replace($identity,['date_of_birth'=>'1991-01-01'])]);
    $registry=new \App\Services\PatientRegistry();
    $input=['_version'=>'1','_target_version'=>'1','target_id'=>(string)$b,'confirm'=>'1','reason'=>'Verified synthetic duplicate','current_password'=>$testPassword];
    rejects(fn()=>$registry->change($a,'merge',array_replace($input,['target_id'=>(string)$c])),'birth');
    $linked=$db->insert('patients',['mrn'=>'PAT-MERGE-LINKED',...$identity]);
    $db->insert('vitals',['patient_id'=>$linked,'recorded_at'=>now(),'pulse_bpm'=>70,'created_at'=>now(),'updated_at'=>now()]);
    rejects(fn()=>$registry->change($linked,'merge',$input),'referenced');
    equal($registry->change($a,'merge',$input),$b);
    equal(\App\Services\PatientRegistry::state($a)['state'],'merged');
    equal((int)\App\Services\PatientRegistry::state($a)['merged_into_id'],$b);
    equal($db->value('SELECT mrn FROM patients WHERE id=?',[$a]),'PAT-MERGE-A');
    equal($db->value('SELECT mrn FROM patients WHERE id=?',[$b]),'PAT-MERGE-B');
    rejects(fn()=>(new \App\Services\TrashService())->move('patients',$b,['_version'=>'2','confirm'=>'1','reason'=>'Target protected']),'referenced');
    equal($registry->change($a,'unmerge',array_replace($input,['_version'=>'2'])),$a);
    equal(\App\Services\PatientRegistry::state($a),null);
});

/* Finance analytics: fixtures use the same isolated database and normal ledger APIs. */
\App\Support\FinanceMigration::run();
$fl=new \App\Services\FinanceLedger();
$fr=new \App\Services\FinanceReports();
actor('cashier');
$makeJournal=function(string $date,string $memo,string $flow,array $lines)use($fl):int{
    return $fl->draft(['_request_key'=>Security::requestKey(),'journal_date'=>$date,'memo'=>$memo,'cash_flow'=>$flow,'lines'=>$lines]);
};
$capital=$makeJournal('2025-01-01','Synthetic capital evidence','financing',[
    ['account'=>'1000','debit'=>'1000.00'],['account'=>'3000','credit'=>'1000.00'],
]);
$expenseDraft=$makeJournal('2025-02-05','Synthetic expense evidence','operating',[
    ['account'=>'5100','debit'=>'200.00'],['account'=>'1000','credit'=>'200.00'],
]);
$incomeDraft=$makeJournal('2025-02-08','Synthetic operating income','operating',[
    ['account'=>'1000','debit'=>'500.00'],['account'=>'4100','credit'=>'500.00'],
]);
actor('admin');
$fl->post($capital);$fl->post($expenseDraft);$fl->post($incomeDraft);
$fl->budget(['period'=>'2025-02','account'=>'5100','amount'=>'250.00']);
test('Finance comparative report calculates net result and margin from posted journals',function()use($fr){
    $r=$fr->report('analysis','2025-02-01','2025-02-28');
    equal($r['totals']['Net income'],money(50000));
    equal($r['totals']['Expenses'],money(20000));
    equal($r['totals']['Surplus / (deficit)'],money(30000));
    equal($r['totals']['Closing cash'],money(130000));
    equal($r['totals']['Net surplus margin'],'60.00%');
    check(str_contains($r['notes'][0],'2025-01-04 to 2025-01-31'));
});
test('Finance report does not invent ratios with zero income',function()use($fr){
    $r=$fr->report('analysis','2025-01-01','2025-01-31');
    equal($r['totals']['Net surplus margin'],'N/A');
});
test('Finance monthly trend includes empty months and reconciles cash movement',function()use($fr){
    $r=$fr->report('trend','2025-01-01','2025-03-31');
    equal(count($r['rows']),3);
    equal($r['rows'][1][3],money(30000));equal($r['rows'][2][6],'0');
    equal($r['totals']['Net cash movement'],money(130000));
});
test('Finance budget review distinguishes absent budgets from zero and calculates favorable expense variance',function()use($fr){
    $r=$fr->report('budget_review','2025-02-01','2025-02-28');
    equal($r['totals']['Matched favorable / (adverse)'],money(5000));
    equal($r['totals']['Unbudgeted income (net)'],money(50000));
    equal($r['totals']['Unbudgeted account-months'],'1');
    equal($r['rows'][0][2],'Not set');
    equal($r['rows'][1][5],'20.00%');
});
test('Finance rejects reversed dates and partial-month budget comparisons',function()use($fr){
    rejects(fn()=>$fr->report('analysis','2025-03-01','2025-02-01'));
    rejects(fn()=>$fr->report('budget_review','2025-02-02','2025-02-28'));
});
test('Finance aging shows operational and GL amounts separately until all receipts are posted',function()use($fl,$fr,$invoice,$db){
    $end=date('Y-m-d');
    $fl->import('invoice',$invoice);
    $r=$fr->report('aging',$end,$end);
    equal($r['totals']['Operational net receivables'],money(0));
    equal($r['totals']['GL control account 1100'],money(25000));
    equal($r['totals']['Operational less GL'],money(-25000));
    foreach($db->all('SELECT id FROM payments WHERE invoice_id=?',[$invoice]) as $p)$fl->import('payment',(int)$p['id']);
    $r=$fr->report('aging',$end,$end);
    equal($r['totals']['Operational less GL'],money(0));
});
test('Finance control report identifies integrity checks without modifying journal records',function()use($fr,$db){
    $before=$db->value('SELECT COUNT(*) FROM finance_journals');
    $r=$fr->report('controls','2025-01-01',date('Y-m-d'));
    $byName=array_column($r['rows'],1,0);
    equal($byName['Unbalanced or incomplete posted journals'],'0');
    equal($byName['Manual journals without independent approval'],'0');
    equal($byName['Trial balance difference'],money(0));
    equal($db->value('SELECT COUNT(*) FROM finance_journals'),$before);
});

/* Reversible patient deletion and visit fields, isolated SQLite only. */
test('Linked patient recovery preserves signed visits, IDs, financial facts and administrator boundaries',function()use($db,$service,$testPassword,$catalog,$p1){
    actor('admin');
    \App\Support\PatientRecoveryMigration::migrate();\App\Support\PatientRecoveryMigration::migrate();
    $id=$db->insert('patients',['mrn'=>'PAT-RECOVERY-TEST','name'=>'Synthetic recoverable patient','sex'=>'female','province'=>'Kabul','preferred_language'=>'Dari','consent_status'=>'not_recorded','created_at'=>now(),'updated_at'=>now()]);
    $visit=saveRecord('encounters',['patient_id'=>(string)$id,'kind'=>'outpatient','chief_complaint'=>'Synthetic visit reason','diagnosis'=>'Test diagnosis','clinical_notes'=>'Test assessment and plan','visit_started_at'=>date('Y-m-d\TH:i',time()-3600),'follow_up_date'=>date('Y-m-d',strtotime('+1 day'))]);
    equal($db->value('SELECT follow_up_date FROM encounters WHERE id=?',[$visit]),date('Y-m-d',strtotime('+1 day')));
    $visitData=['patient_id'=>(string)$p1,'kind'=>'outpatient','chief_complaint'=>'Synthetic visit reason','diagnosis'=>'Test diagnosis','clinical_notes'=>'Test assessment and plan','_version'=>(string)$db->value('SELECT record_version FROM encounters WHERE id=?',[$visit])];
    rejects(fn()=>saveRecord('encounters',$visitData,$visit),'original patient');
    $invoiceId=saveRecord('invoices',['patient_id'=>(string)$id,'items'=>[['service_id'=>(string)$catalog,'quantity'=>'1']],'discount'=>'0']);
    $total=(int)$db->value('SELECT total_minor FROM invoices WHERE id=?',[$invoiceId]);
    $paymentId=saveRecord('payments',['invoice_id'=>(string)$invoiceId,'amount'=>number_format($total/100,2,'.',''),'method'=>'cash','reference'=>'Synthetic recovery receipt']);
    $trash=new \App\Services\TrashService();
    $input=['_version'=>'1','confirm'=>'1','reason'=>'Synthetic recovery test','current_password'=>$testPassword];
    $_SERVER['REMOTE_ADDR']='127.0.0.42';
    rejects(fn()=>$trash->move('patients_linked',$id,$input),'unfinished');
    action('encounters',$visit,'sign',['confirm'=>'1']);
    actor('doctor');rejects(fn()=>$trash->move('patients_linked',$id,$input),'permission');actor('admin');
    $entry=$trash->move('patients_linked',$id,$input);
    equal((int)$db->value('SELECT is_deleted FROM patients WHERE id=?',[$id]),1);
    equal($db->value('SELECT status FROM encounters WHERE id=?',[$visit]),'signed');
    equal($db->value('SELECT status FROM invoices WHERE id=?',[$invoiceId]),'paid');
    equal((int)$db->value('SELECT paid_minor FROM invoices WHERE id=?',[$invoiceId]),$total);
    equal((int)$db->value('SELECT amount_minor FROM payments WHERE id=?',[$paymentId]),$total);
    check(!in_array($id,array_map('intval',array_column($service->options('encounters','patient_id','PAT-RECOVERY-TEST'),'id')),true));
    rejects(fn()=>$service->get('patients',$id),'active register');
    rejects(fn()=>$service->get('encounters',$visit),'active register');
    rejects(fn()=>saveRecord('vitals',['patient_id'=>(string)$id,'recorded_at'=>date('Y-m-d\TH:i')]),'archived');
    rejects(fn()=>$trash->purge($entry,$input+['confirmation'=>'DELETE']),'cannot be permanently deleted');
    $restored=$trash->restore($entry,['confirm'=>'1','reason'=>'Restore synthetic record','current_password'=>$testPassword]);
    equal($restored,['module'=>'patients','id'=>$id]);
    equal((int)$db->value('SELECT is_deleted FROM patients WHERE id=?',[$id]),0);
    equal((int)$service->get('encounters',$visit)['id'],$visit);
    equal($service->get('encounters',$visit)['status'],'signed');
    equal($db->value('SELECT state FROM record_trash WHERE id=?',[$entry]),'restored');
    $_SERVER['REMOTE_ADDR']='127.0.0.1';
});

test('Report assistant understands the requested wording and inclusive Kabul dates',function(){
    $day=new DateTimeImmutable('2027-01-01',new DateTimeZone('Asia/Kabul'));
    $parse=fn($q)=>\App\Services\ReportAssistant::interpret($q,$day);
    $expected=['sources'=>['patients','appointments'],'start'=>'2026-12-30','end'=>'2027-01-01','today'=>'2027-01-01'];
    equal($parse('gen report of 3 last day appointment and patent'),$expected);
    equal($parse('Generate a report of patients and appointments for the last three days'),$expected);
    equal($parse('گزارش مریضان و نوبت ها از ۳ روز گذشته'),$expected);
    equal($parse('د ناروغانو او نوبتونه تېرو ۳ ورځو راپور'),$expected);
    equal($parse('patients and appointments from 2026-12-30 to 2027-01-01'),$expected);
    equal($parse('appointments yesterday')['start'],'2026-12-31');
    equal($parse('patient visits today')['sources'],['visits']);
    equal($parse('admitted patients today')['sources'],['admissions']);
});
test('Report assistant rejects unknown, unsafe, ambiguous or oversized commands',function(){
    $day=new DateTimeImmutable('2027-01-01');
    foreach(['delete patients','show patient names','patients where id=1','patients last 91 days','patients last 0 days','patients tomorrow','patients today yesterday','patients from 2026-12-31 to 2026-12-30','appointments on 2027-01-02','appointments on 2026-02-30','patients last 3 days; DROP TABLE patients','patients last 3 days and diagnosis','patients age 25',str_repeat('a',401),['patients']] as $query)
        rejects(fn()=>\App\Services\ReportAssistant::interpret($query,$day));
});

} catch(Throwable $e) {$failures++;$results[]=['name'=>'Suite setup / execution','passed'=>false,'error'=>$e->getMessage(),'location'=>$e->getFile().':'.$e->getLine()];}
$report=['suite'=>'HMIS domain and security regression','database'=>'SQLite (isolated); MySQL/MariaDB execution not covered','php'=>PHP_VERSION,'tests'=>count($results),'passed'=>count($results)-$failures,'failed'=>$failures,'duration_seconds'=>round(microtime(true)-$started,3),'results'=>$results];
foreach($results as $r)echo ($r['passed']?'PASS':'FAIL').' '.$r['name'].(isset($r['error'])?' — '.$r['error']:'').PHP_EOL;
echo PHP_EOL.$report['passed'].' passed; '.$failures.' failed; '.$report['tests']." tests.\n";
$reportFile=getenv('HMIS_TEST_REPORT');if($reportFile)file_put_contents($reportFile,json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
@unlink($testDb);session_destroy();exit($failures?1:0);
