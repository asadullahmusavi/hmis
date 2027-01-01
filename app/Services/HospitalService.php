<?php
declare(strict_types=1);
namespace App\Services;
use App\Support\{Database,Auth,Audit,Validator,ValidationException,SearchInput};
final class HospitalService {
    private Database $db;
    private array $modules;
    public function __construct() {$this->db=Database::get();$this->modules=require ROOT.'/config/modules.php';}
    public function module(string $key): array {
        if(!isset($this->modules[$key])) {http_response_code(404);throw new ValidationException(['Section not found.']);}
        $module=$this->modules[$key];
        if($key==='encounters'){
            $module['fields']['kind']['label']='Visit type';
            $module['fields']['chief_complaint']['label']='Reason for visit';
            $module['fields']['diagnosis']['label']='Diagnosis (if known)';
            $module['fields']['clinical_notes']['label']='Assessment and treatment plan';
            if(PatientRecovery::ready()){
                $module['fields']['visit_started_at']=['label'=>'Visit date and time (Kabul)','type'=>'datetime-local','required'=>false];
                $module['fields']['follow_up_date']=['label'=>'Follow-up date','type'=>'date','required'=>false];
                $module['columns'][]='visit_started_at';
            }
        }
        return $module;
    }
    public function get(string $key,int $id): array {
        $m=$this->module($key);Auth::require($key.'.view');
        $row=$this->db->one('SELECT * FROM `'.$m['table'].'` WHERE id=?',[$id]);
        if(!$row) {http_response_code(404);throw new ValidationException(['Record not found.']);}
        PatientRecovery::assertVisible($key,$row);
        return $row;
    }
    public function save(string $key,array $input,?int $id=null): int {
        $m=$this->module($key);Auth::require($key.'.write');
        $requestKey=Validator::requestKey($input);
        return $this->db->transaction(function() use($key,$m,$input,$id,$requestKey): int {
            // Per-user serialization also prevents a double-click creating duplicate records.
            $this->db->one('SELECT id FROM users WHERE id=?'.$this->db->lock(),[Auth::id()]);
            // Serialize all patient identity writes before any snapshot read,
            // so a second registration cannot silently miss a concurrent match.
            if($key==='patients'||isset($m['fields']['patient_id'])||$key==='payments') PatientRegistry::lockGate();
            $submission=$this->db->one('SELECT * FROM form_submissions WHERE request_key=?',[$requestKey]);
            if($submission) {
                if((int)$submission['user_id']!==Auth::id() || $submission['module']!==$key) throw new ValidationException(['Invalid form request.']);
                // A replay must not claim that an archived catalog record is still active.
                if(isset(TrashService::MODULES[$key])&&!$this->db->value('SELECT id FROM `'.$m['table'].'` WHERE id=?',[(int)$submission['record_id']]))throw new ValidationException(['This record was removed from the active catalog. Contact the administrator or open Trash.']);
                if($key==='patients'&&PatientRegistry::state((int)$submission['record_id'],true))throw new ValidationException(['This registration is archived or merged. Open the patient profile.']);
                if(PatientRecovery::ready()&&($key==='patients'||PatientRecovery::clinical($key))){
                    $existing=$this->db->one('SELECT * FROM '.$m['table'].' WHERE id=?',[(int)$submission['record_id']]);
                    if(!$existing)throw new ValidationException(['Record not found.']);
                    PatientRecovery::assertVisible($key,$existing);
                }
                return (int)$submission['record_id'];
            }
            $old=null;
            if($id) {
                $old=$this->db->one('SELECT * FROM `'.$m['table'].'` WHERE id=?'.$this->db->lock(),[$id]);
                if(!$old) throw new ValidationException(['Record not found.']);
                PatientRecovery::assertVisible($key,$old);
                if(!$this->editable($key,$old)) throw new ValidationException(['This record is locked. Use its workflow action or append an addendum.']);
                if((int)($input['_version']??0)!==(int)$old['record_version']) throw new ValidationException(['Another person updated this record. Reload it before saving your changes.']);
            }
            if($key==='invoices') $id=$this->invoice($input,$requestKey);
            elseif($key==='payments') $id=$this->payment($input,$requestKey);
            else {
                if($key==='patients')$input=\App\Support\PatientBirthInput::normalize($input);
                $data=Validator::fields($m['fields'],$input);
                if($key==='encounters'&&$id&&(int)$data['patient_id']!==(int)$old['patient_id'])throw new ValidationException(['A saved visit belongs to its original patient. Start a new visit for another patient.']);
                if(isset($data['patient_id']))PatientRegistry::assertActive((int)$data['patient_id']);
                if(isset($data['encounter_id'])) $this->checkEncounter((int)$data['encounter_id'],(int)$data['patient_id']);
                $unique = ['departments'=>'code','beds'=>'label','staff'=>'staff_code','blood'=>'unit_number','assets'=>'asset_tag'];
                if(isset($unique[$key])) {
                    $column=$unique[$key];
                    if($this->db->value('SELECT id FROM `'.$m['table'].'` WHERE `'.$column.'`=? AND id<>?',[$data[$column],$id??0])) throw new ValidationException(['This '.str_replace('_',' ',$column).' is already in use.']);
                }
                if($key==='stock' && $this->db->value('SELECT id FROM medicine_batches WHERE medicine_id=? AND batch_number=?',[$data['medicine_id'],$data['batch_number']])) throw new ValidationException(['This medicine batch already exists. Duplicate batch receipts require a separately reviewed stock-adjustment workflow.']);
                $data['updated_at']=now();
                if(!$id) {$data['created_at']=now();$data['created_by']=Auth::id();}
                $duplicateReviewed=false;
                if($key==='patients') {
                    if(!$id) {
                        $duplicateReviewed=(new PatientIntake())->assertRegistrationReview($input);
                        $data['mrn']='AF-'.date('ym').'-'.strtoupper(bin2hex(random_bytes(4)));
                        $data['is_demo']=env('DEMO_MODE')==='true'?1:0;
                    }
                    elseif(empty($input['national_id'])) unset($data['national_id']);
                    if(!$data['date_of_birth']) $data['birth_date_estimated']='unknown';
                    elseif($data['birth_date_estimated']==='unknown') throw new ValidationException(['Mark the entered birth date as exact or estimated.']);
                }
                if($key==='appointments') {
                    $this->db->one('SELECT id FROM users WHERE id=?'.$this->db->lock(),[$data['doctor_id']]);
                    $data['ends_at']=date('Y-m-d H:i:s',strtotime($data['starts_at'])+$data['duration_minutes']*60);
                    $clash=$this->db->value("SELECT id FROM appointments WHERE doctor_id=? AND status IN ('scheduled','arrived') AND starts_at<? AND ends_at>? AND id<>?",[$data['doctor_id'],$data['ends_at'],$data['starts_at'],$id??0]);
                    if($clash) throw new ValidationException(['This clinician already has an appointment during that time. Choose another slot.']);
                }
                if($key==='encounters'){
                    if(!$id)$data['clinician_id']=Auth::id();
                    if(!empty($data['visit_started_at'])&&$data['visit_started_at']>now())throw new ValidationException(['Visit date and time cannot be in the future.']);
                    if(!empty($data['follow_up_date'])&&!empty($data['visit_started_at'])&&$data['follow_up_date']<substr($data['visit_started_at'],0,10))throw new ValidationException(['Follow-up date cannot precede the visit.']);
                }
                if($key==='admissions') {
                    $this->availableBed((int)$data['bed_id']);
                    $this->db->one('SELECT id FROM patients WHERE id=?'.$this->db->lock(),[$data['patient_id']]);
                    if($this->db->one('SELECT id FROM admissions WHERE current_patient_id=?'.$this->db->lock(),[$data['patient_id']])) throw new ValidationException(['This patient already has an active admission. Use the existing admission or transfer instead.']);
                    $doctor=$this->db->one('SELECT role,active FROM users WHERE id=?'.$this->db->lock(),[$data['doctor_id']]);
                    if(!$doctor||$doctor['role']!=='doctor'||!(int)$doctor['active'])throw new ValidationException(['Choose an active clinician.']);
                    if(($input['_admission_confirm']??null)!=='1')throw new ValidationException(['Confirm the patient identity, clinician and bed assignment before admission.']);
                    $data['current_bed_id']=$data['bed_id'];$data['current_patient_id']=$data['patient_id'];$data['admitted_at']=now();
                }
                if($key==='stock') $data=$this->prepareStock($data);
                if($key==='prescriptions') {
                    $this->activeMedicine((int)$data['medicine_id']);
                    $enc=$this->checkEncounter((int)$data['encounter_id'],(int)$data['patient_id']);
                    if($enc['status']!=='open') throw new ValidationException(['Prescribe during an open encounter; signed records are immutable.']);
                    if(Auth::user()['role']!=='admin' && (int)$enc['clinician_id']!==Auth::id()) throw new ValidationException(['Only the encounter clinician can issue this prescription.']);
                    $data['prescriber_id']=Auth::id();
                }
                if($key==='surgeries') {
                    $this->db->one('SELECT version FROM schema_migrations WHERE version=?'.$this->db->lock(),['001_initial']);
                    $data['ends_at']=date('Y-m-d H:i:s',strtotime($data['scheduled_at'])+$data['duration_minutes']*60);
                    $clash=$this->db->value("SELECT id FROM surgeries WHERE status='scheduled' AND (theatre=? OR doctor_id=?) AND scheduled_at<? AND ends_at>? AND id<>?",[$data['theatre'],$data['doctor_id'],$data['ends_at'],$data['scheduled_at'],$id??0]);
                    if($clash) throw new ValidationException(['The theatre or clinician is already booked in this interval.']);
                }
                if($key==='blood') {
                    if($data['expires_at']<$data['collected_on']) throw new ValidationException(['Expiry must follow collection.']);
                    if($data['status']==='available' && ($data['screening_status']!=='documented'||$data['blood_group']==='unconfirmed'||$data['expires_at']<=now())) throw new ValidationException(['Only unexpired, documented-screening units with a confirmed group can be marked available. This does not establish transfusion compatibility.']);
                }
                if($key==='purchases') {$this->activeMedicine((int)$data['medicine_id']);$data['total_minor']=$data['quantity']*$data['unit_cost_minor'];}
                if($key==='beds' && $id && $this->db->value('SELECT id FROM admissions WHERE current_bed_id=?',[$id])) throw new ValidationException(['An occupied bed cannot be edited. Transfer or discharge the patient first.']);
                if($id) {$data['record_version']=(int)$old['record_version']+1;$this->db->update($m['table'],$id,$data);}
                else $id=$this->db->insert($m['table'],$data);
                if($key==='stock') $this->db->insert('stock_movements',['batch_id'=>$id,'kind'=>'receipt','quantity'=>$data['quantity_received'],'prescription_id'=>null,'user_id'=>Auth::id(),'created_at'=>now()]);
                Audit::log($old?'update':'create',$m['table'],$id,array_keys($data));
                if($duplicateReviewed) Audit::log('duplicate_review_confirmed','patients',$id,['identity_review']);
                if($key==='admissions') Audit::log('admission_confirmed','admissions',$id,['patient_id','doctor_id','bed_id']);
            }
            $this->db->insert('form_submissions',['request_key'=>$requestKey,'user_id'=>Auth::id(),'module'=>$key,'record_id'=>$id,'created_at'=>now()]);
            return $id;
        });
    }
    public function editable(string $key,array $row): bool {
        if(!Auth::can($key.'.write')) return false;
        if($key==='patients'&&PatientRegistry::state((int)$row['id']))return false;
        $m=$this->module($key);
        if(($m['append_only']??false)||in_array($key,['admissions','prescriptions','invoices','payments'],true)) return false;
        if($key==='beds' && $this->db->value('SELECT id FROM admissions WHERE current_bed_id=?',[(int)$row['id']])) return false;
        if(in_array($key,['labs','radiology'],true)) return $row['status']==='ordered';
        if($key==='encounters') return $row['status']==='open' && (Auth::user()['role']==='admin'||(int)$row['clinician_id']===Auth::id());
        if(in_array($key,['appointments','surgeries'],true)) return $row['status']==='scheduled';
        if($key==='purchases') return $row['status']==='draft';
        return true;
    }
    private function checkEncounter(int $id,int $patient): array {
        $row=$this->db->one('SELECT * FROM encounters WHERE id=?',[$id]);
        if(!$row || (int)$row['patient_id']!==$patient) throw new ValidationException(['The selected encounter does not belong to this patient.']);
        return $row;
    }
    private function availableBed(int $id): array {
        $bed=$this->db->one('SELECT b.*,d.status AS department_status FROM beds b JOIN wards w ON w.id=b.ward_id JOIN departments d ON d.id=w.department_id WHERE b.id=?'.$this->db->lock(),[$id]);
        if(!$bed || $bed['status']!=='available' || $bed['department_status']!=='active' || $this->db->one('SELECT id FROM admissions WHERE current_bed_id=?'.$this->db->lock(),[$id])) throw new ValidationException(['That bed is not available. Choose another bed in an active department.']);
        return $bed;
    }
    private function activeMedicine(int $id): void {
        if(!$this->db->value("SELECT id FROM medicines WHERE id=? AND status='active'",[$id])) throw new ValidationException(['Choose an active medicine.']);
    }
    private function prepareStock(array $data): array {
        $this->activeMedicine((int)$data['medicine_id']);
        if($data['expires_on']<date('Y-m-d')) throw new ValidationException(['Expired stock cannot be received into available inventory.']);
        $data['quantity_available']=$data['quantity_received'];return $data;
    }
    private function invoice(array $input,string $key): int {
        $patient=Validator::fields(['patient_id'=>$this->modules['invoices']['fields']['patient_id']],$input)['patient_id'];
        PatientRegistry::assertActive((int)$patient);
        $lines=$input['items']??[];
        if(!is_array($lines)||count($lines)<1||count($lines)>20) throw new ValidationException(['Add between 1 and 20 invoice lines.']);
        $items=[];$subtotal=0;
        foreach($lines as $line) {
            if(!is_array($line)||(!is_string($line['service_id']??null)&&!is_int($line['service_id']??null))||(!is_string($line['quantity']??null)&&!is_int($line['quantity']??null))||!ctype_digit((string)$line['service_id'])||!ctype_digit((string)$line['quantity'])||strlen((string)$line['service_id'])>18||strlen((string)$line['quantity'])>5)throw new ValidationException(['Choose valid services and quantities.']);
            $quantity=(int)$line['quantity'];
            if($quantity<1||$quantity>10000) throw new ValidationException(['Invoice quantities must be between 1 and 10,000.']);
            $service=$this->db->one("SELECT * FROM service_catalog WHERE id=? AND status='active'",[(int)$line['service_id']]);
            if(!$service) throw new ValidationException(['A selected service is unavailable.']);
            $unit=(int)$service['price_minor'];
            $limit=\App\Support\AccountingInput::MAX_MINOR;
            if($unit<0||$unit>intdiv($limit-$subtotal,$quantity))throw new ValidationException(['The invoice exceeds the supported accounting amount limit.']);
            $total=$quantity*$unit;$subtotal+=$total;
            $items[]=['service_id'=>(int)$service['id'],'description'=>$service['name'],'quantity'=>$quantity,'unit_price_minor'=>(int)$service['price_minor'],'total_minor'=>$total];
        }
        $discount=Validator::minor($input['discount']??'0');
        if($discount>0 && Auth::user()['role']!=='admin') throw new ValidationException(['Only an administrator may authorize a discount.']);
        if($discount>$subtotal) throw new ValidationException(['Discount cannot exceed the subtotal.']);
        $total=$subtotal-$discount;
        $id=$this->db->insert('invoices',['number'=>'INV-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(3))),'patient_id'=>$patient,'subtotal_minor'=>$subtotal,'discount_minor'=>$discount,'total_minor'=>$total,'paid_minor'=>0,'status'=>$total===0?'paid':'unpaid','request_key'=>$key,'created_by'=>Auth::id(),'created_at'=>now(),'updated_at'=>now()]);
        foreach($items as $item) $this->db->insert('invoice_items',['invoice_id'=>$id,...$item]);
        Audit::log('issue','invoices',$id,['invoice_items','total_minor']);return $id;
    }
    private function payment(array $input,string $key): int {
        $data=Validator::fields($this->modules['payments']['fields'],$input);
        $invoice=$this->db->one('SELECT * FROM invoices WHERE id=?'.$this->db->lock(),[$data['invoice_id']]);
        if(!$invoice || !in_array($invoice['status'],['unpaid','partial'],true)) throw new ValidationException(['This invoice cannot receive a payment.']);
        if(PatientRecovery::deleted((int)$invoice['patient_id']))throw new ValidationException(['This patient is in Trash. Restore the patient before recording a new payment.']);
        $remaining=(int)$invoice['total_minor']-(int)$invoice['paid_minor'];
        if($data['amount_minor']<=0)throw new ValidationException(['Enter a payment greater than zero.']);
        if($data['amount_minor']>$remaining) throw new ValidationException(['Payment exceeds the outstanding balance of '.money($remaining).'.']);
        $paid=(int)$invoice['paid_minor']+$data['amount_minor'];
        $id=$this->db->insert('payments',[...$data,'receipt_number'=>'RCT-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(3))),'request_key'=>$key,'created_by'=>Auth::id(),'created_at'=>now(),'updated_at'=>now()]);
        $this->db->update('invoices',(int)$invoice['id'],['paid_minor'=>$paid,'status'=>$paid===(int)$invoice['total_minor']?'paid':'partial','updated_at'=>now(),'record_version'=>(int)$invoice['record_version']+1]);
        Audit::log('payment','invoices',(int)$invoice['id'],['paid_minor','status']);return $id;
    }
    public function action(string $key,int $id,string $action,array $input): void {
        $m=$this->module($key);
        $permission=match($action) {'result'=>$key.'.result','release'=>$key.'.release','sign'=>'encounters.sign','dispense'=>'prescriptions.dispense',default=>$key.'.write'};
        Auth::require($permission);
        Validator::requestKey($input);
        $this->db->transaction(function() use($key,$m,$id,$action,$input):void {
            if(PatientRecovery::clinical($key))PatientRegistry::lockGate();
            $row=$this->db->one('SELECT * FROM `'.$m['table'].'` WHERE id=?'.$this->db->lock(),[$id]);
            if(!$row) throw new ValidationException(['Record not found.']);
            PatientRecovery::assertVisible($key,$row);
            $data=['updated_at'=>now(),'record_version'=>(int)$row['record_version']+1];
            if($key==='appointments' && in_array($action,['arrive','complete','cancel'],true)) {
                $allowed=['arrive'=>['scheduled'],'complete'=>['arrived'],'cancel'=>['scheduled','arrived']];
                if(!in_array($row['status'],$allowed[$action],true)) throw new ValidationException(['That appointment transition is no longer available.']);
                $data['status']=['arrive'=>'arrived','complete'=>'completed','cancel'=>'cancelled'][$action];
            } elseif($key==='encounters' && $action==='sign') {
                if($row['status']!=='open') throw new ValidationException(['This encounter is already signed.']);
                if(Auth::user()['role']!=='admin' && (int)$row['clinician_id']!==Auth::id()) throw new ValidationException(['Only the encounter clinician can sign it.']);
                if(!$row['clinical_notes']) throw new ValidationException(['Record the assessment and plan before signing.']);
                if(($input['confirm']??'')!=='1') throw new ValidationException(['Confirm review of this encounter before signing.']);
                $data+=['status'=>'signed','signed_by'=>Auth::id(),'signed_at'=>now()];
            } elseif($key==='admissions' && $action==='transfer') {
                if($row['status']!=='active') throw new ValidationException(['Only an active admission can be transferred.']);
                // Board and record-form previews carry an optimistic version
                // plus the original bed. Verify both under the admission lock.
                // Existing domain callers without a preview retain their API.
                if (isset($input['_source_bed']) || isset($input['_expected_version'])) {
                    foreach (['_source_bed','_expected_version'] as $field) {
                        if (!is_string($input[$field] ?? null) || !ctype_digit($input[$field])) {
                            throw new ValidationException(['Invalid transfer preview. Reload the admission.']);
                        }
                    }
                    if ((int)$input['_source_bed'] !== (int)$row['current_bed_id']
                        || (int)$input['_expected_version'] !== (int)$row['record_version']) {
                        throw new ValidationException(['The admission changed since this transfer was prepared. Reload and review it.']);
                    }
                }
                $target=Validator::fields(['bed_id'=>$this->modules['admissions']['fields']['bed_id']],$input)['bed_id'];
                if((int)$target===(int)$row['bed_id']) throw new ValidationException(['Choose a different bed.']);
                $this->availableBed((int)$target);
                $reason=Validator::text($input,'transfer_reason',4000);
                $this->db->insert('admission_transfers',['admission_id'=>$id,'from_bed_id'=>$row['bed_id'],'to_bed_id'=>$target,'reason'=>$reason,'user_id'=>Auth::id(),'created_at'=>now()]);
                $oldBed=$this->db->one('SELECT * FROM beds WHERE id=?'.$this->db->lock(),[$row['bed_id']]);
                $this->db->update('beds',(int)$row['bed_id'],['status'=>'cleaning','updated_at'=>now(),'record_version'=>(int)$oldBed['record_version']+1]);
                $data+=['bed_id'=>$target,'current_bed_id'=>$target];
            } elseif($key==='admissions' && $action==='discharge') {
                if($row['status']!=='active') throw new ValidationException(['This admission is already closed.']);
                Auth::require('encounters.sign');
                $summary=Validator::text($input,'discharge_summary',12000);
                $data+=['status'=>'discharged','discharged_at'=>now(),'current_bed_id'=>null,'current_patient_id'=>null,'discharge_summary'=>$summary];
                $oldBed=$this->db->one('SELECT * FROM beds WHERE id=?'.$this->db->lock(),[$row['bed_id']]);
                $this->db->update('beds',(int)$row['bed_id'],['status'=>'cleaning','updated_at'=>now(),'record_version'=>(int)$oldBed['record_version']+1]);
            } elseif(in_array($key,['labs','radiology'],true) && $action==='collect') {
                Auth::require($key.'.result');
                if($row['status']!=='ordered') throw new ValidationException(['This order has already progressed.']);
                $data['status']='collected';
            } elseif(in_array($key,['labs','radiology'],true) && $action==='result') {
                if(!in_array($row['status'],['ordered','collected'],true)) throw new ValidationException(['A result has already been entered. Released results are immutable.']);
                $data+=['result_text'=>Validator::text($input,'result_text',12000),'resulted_by'=>Auth::id(),'status'=>'resulted'];
                if($key==='labs') {
                    $data['units']=Validator::text($input,'units',100,false);
                    $data['reference_range']=Validator::text($input,'reference_range',200,false);
                    $flag=$input['result_flag']??'not_flagged';
                    if(!in_array($flag,['not_flagged','abnormal','critical'],true)) throw new ValidationException(['Invalid result flag.']);
                    $data['result_flag']=$flag;
                }
            } elseif(in_array($key,['labs','radiology'],true) && $action==='release') {
                if($row['status']!=='resulted') throw new ValidationException(['Enter a result before verification and release.']);
                if((int)$row['resulted_by']===Auth::id()) throw new ValidationException(['A different authorized staff member must verify and release this result.']);
                if(($input['confirm']??'')!=='1') throw new ValidationException(['Confirm that you reviewed this result.']);
                $data+=['released_by'=>Auth::id(),'released_at'=>now(),'status'=>'released'];
            } elseif($key==='prescriptions' && $action==='dispense') {
                $this->dispense($row,$input);return;
            } elseif($key==='prescriptions' && $action==='cancel') {
                if($row['status']!=='prescribed') throw new ValidationException(['Only an undispensed prescription can be cancelled.']);
                $data['status']='cancelled';
            } elseif($key==='surgeries' && in_array($action,['complete','cancel'],true)) {
                if($row['status']!=='scheduled') throw new ValidationException(['This surgery is already closed.']);
                if($action==='complete' && ($row['consent_status']!=='documented'||$row['checklist_status']!=='documented')) throw new ValidationException(['Document consent and the safety checklist before closing the surgery record.']);
                $data['status']=$action==='complete'?'completed':'cancelled';
            } elseif($key==='purchases' && $action==='approve') {
                if($row['status']!=='draft') throw new ValidationException(['Only a draft purchase order can be approved.']);
                $data['status']='approved';
            } elseif($key==='purchases' && $action==='receive') {
                Auth::require('stock.write');
                if($row['status']!=='approved') throw new ValidationException(['Approve the order before receiving it.']);
                $batch=Validator::text($input,'batch_number',100);
                $expiry=Validator::date($input['expires_on']??'');
                $stock=$this->prepareStock(['medicine_id'=>$row['medicine_id'],'batch_number'=>$batch,'expires_on'=>$expiry,'quantity_received'=>$row['quantity'],'unit_cost_minor'=>$row['unit_cost_minor'],'supplier_id'=>$row['supplier_id'],'created_by'=>Auth::id(),'created_at'=>now(),'updated_at'=>now()]);
                $batchId=$this->db->insert('medicine_batches',$stock);
                $this->db->insert('stock_movements',['batch_id'=>$batchId,'kind'=>'receipt','quantity'=>$row['quantity'],'prescription_id'=>null,'user_id'=>Auth::id(),'created_at'=>now()]);
                $data+=['status'=>'received','batch_id'=>$batchId];
            } else throw new ValidationException(['This action is not available.']);
            $this->db->update($m['table'],$id,$data);Audit::log($action,$m['table'],$id,array_keys($data));
        });
    }
    private function dispense(array $rx,array $input): void {
        $requestKey=Validator::requestKey($input);
        if($rx['status']==='dispensed') {
            if($this->db->value('SELECT id FROM dispensations WHERE prescription_id=? AND request_key=?',[$rx['id'],$requestKey])) return;
            throw new ValidationException(['This prescription has already been dispensed.']);
        }
        if($rx['status']!=='prescribed') throw new ValidationException(['This prescription cannot be dispensed.']);
        if(($input['confirm']??'')!=='1') throw new ValidationException(['Confirm patient identity, prescription instructions, and allergy review.']);
        $this->activeMedicine((int)$rx['medicine_id']);
        $batches=$this->db->all('SELECT * FROM medicine_batches WHERE medicine_id=? AND expires_on>=? AND quantity_available>0 ORDER BY expires_on,id'.$this->db->lock(),[$rx['medicine_id'],date('Y-m-d')]);
        $available=array_sum(array_column($batches,'quantity_available'));
        if($available<(int)$rx['quantity']) throw new ValidationException(['Insufficient unexpired stock. No stock has been deducted.']);
        $left=(int)$rx['quantity'];
        foreach($batches as $batch) {
            if($left===0) break;$take=min($left,(int)$batch['quantity_available']);
            $this->db->update('medicine_batches',(int)$batch['id'],['quantity_available'=>(int)$batch['quantity_available']-$take,'updated_at'=>now(),'record_version'=>(int)$batch['record_version']+1]);
            $this->db->insert('stock_movements',['batch_id'=>$batch['id'],'kind'=>'dispense','quantity'=>-$take,'prescription_id'=>$rx['id'],'user_id'=>Auth::id(),'created_at'=>now()]);$left-=$take;
        }
        $this->db->insert('dispensations',['prescription_id'=>$rx['id'],'dispensed_by'=>Auth::id(),'quantity'=>$rx['quantity'],'request_key'=>$requestKey,'created_at'=>now()]);
        $this->db->update('prescriptions',(int)$rx['id'],['status'=>'dispensed','updated_at'=>now(),'record_version'=>(int)$rx['record_version']+1]);
        Audit::log('dispense','prescriptions',(int)$rx['id'],['status','quantity']);
    }
    public function options(string $key,string $field,string $search='',?int $selected=null): array {
        $search=SearchInput::text($search,100);
        $m=$this->module($key);
        if(!Auth::can($key.'.write')&&!Auth::can($key.'.view')) Auth::require($key.'.view');
        $f=$m['fields'][$field]??null;
        if(!$f || $f['type']!=='reference') throw new ValidationException(['Unknown reference field.']);
        if($key==='admissions'&&in_array($field,['patient_id','bed_id'],true))
            return (new PatientIntake())->admissionOptions($field,$search,$selected);
        if($key==='payments'&&$field==='invoice_id'&&Auth::can('payments.write')){
            $clauses=["i.status IN ('unpaid','partial')","i.total_minor>i.paid_minor",PatientRecovery::scope('i.patient_id')];$params=[];
            $identity=Auth::can('patients.view');
            $join=$identity?' LEFT JOIN patients p ON p.id=i.patient_id':'';
            $columns='i.id,i.number AS label,(i.total_minor-i.paid_minor) AS remaining_minor'.($identity?',p.name AS patient_name,p.mrn AS patient_mrn':'');
            if($search!==''){
                $clauses[]=$identity?'(i.number LIKE ? OR p.name LIKE ? OR p.mrn LIKE ?)':'i.number LIKE ?';
                $params=array_fill(0,$identity?3:1,SearchInput::pattern($search));
            }
            $base="SELECT ".$columns." FROM invoices i".$join." WHERE ";
            $rows=$this->db->all($base.implode(' AND ',array_map([SearchInput::class,'literal'],$clauses)).' ORDER BY i.id DESC LIMIT 100',$params);
            if($selected&&!in_array($selected,array_map('intval',array_column($rows,'id')),true)){
                $r=$this->db->one($base."i.id=? AND i.status IN ('unpaid','partial') AND i.total_minor>i.paid_minor AND ".PatientRecovery::scope('i.patient_id'),[$selected]);
                if($r)array_unshift($rows,$r);
            }
            foreach($rows as &$r){
                $r['remaining_minor']=(int)$r['remaining_minor'];
                $r['label'].=($identity&&isset($r['patient_mrn'])?' · '.$r['patient_mrn'].' · '.$r['patient_name']:'').' · '.money($r['remaining_minor']).' due';
                unset($r['patient_name'],$r['patient_mrn']);
            }
            unset($r);return $rows;
        }
        $table=$f['table'];$display=$f['display'];$clauses=[];$params=[];
        $patientStateFilter=$table==='patients'&&PatientRegistry::ready();
        if($patientStateFilter)$clauses[]='id NOT IN (SELECT patient_id FROM patient_registry_states)';
        if($table==='patients')$clauses[]=PatientRecovery::scope('id');
        if($table==='encounters')$clauses[]=PatientRecovery::scope();
        if($search!==''){
            $clause='(`'.$display.'` LIKE ?';$params[]=SearchInput::pattern($search);
            if($table==='patients'){
                $clause.=' OR mrn LIKE ?';$params[]=SearchInput::pattern($search);
                if(Auth::can('patients.view')){
                    $clause.=' OR father_name LIKE ? OR phone LIKE ?';array_push($params,SearchInput::pattern($search),SearchInput::pattern($search));
                }
            }
            $clauses[]=$clause.')';
        }
        if(($f['filter']??'')==='doctor') $clauses[]="role='doctor' AND active=1";
        if(($f['filter']??'')==='available_bed') $clauses[]="status='available' AND id NOT IN (SELECT current_bed_id FROM admissions WHERE current_bed_id IS NOT NULL)";
        if($table==='service_catalog'||$table==='medicines') $clauses[]="status='active'";
        $sql='SELECT id, `'.$display.'` AS label'.($table==='patients'?',mrn':'').' FROM `'.$table.'`'.($clauses?' WHERE '.implode(' AND ',array_map([SearchInput::class,'literal'],$clauses)):'').' ORDER BY `'.$display.'` LIMIT 100';
        $rows=$this->db->all($sql,$params);
        if($selected && !in_array($selected,array_map('intval',array_column($rows,'id')),true)) {
            $r=$this->db->one('SELECT id,`'.$display.'` AS label'.($table==='patients'?',mrn':'').' FROM `'.$table.'` WHERE id=?'.($patientStateFilter?' AND id NOT IN (SELECT patient_id FROM patient_registry_states)':'').($table==='patients'?' AND '.PatientRecovery::scope('id'):($table==='encounters'?' AND '.PatientRecovery::scope():'')),[$selected]);if($r) array_unshift($rows,$r);
        }
        foreach($rows as &$r) {if(isset($r['mrn'])) $r['label']=$r['mrn'].' · '.$r['label'];elseif($table==='encounters') $r['label']='Encounter #'.$r['label'];}
        return $rows;
    }
}
