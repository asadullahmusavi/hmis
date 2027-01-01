<?php use App\Support\{Security,Auth,FormLayout,ValidationException};
use App\Services\PatientIntake;
$fieldGroups=FormLayout::groups($key,$m['fields']);
$hasFormRail=count($fieldGroups)>1||$key==='invoices';
$intake=!$id&&in_array($key,['patients','admissions'],true);
$requestKey=is_string($old['_request_key']??null)&&preg_match('/^[a-f0-9]{48}$/',$old['_request_key'])?$old['_request_key']:Security::requestKey();
$duplicateReview=null;$admissionContext=null;
if($intake&&$key==='patients'&&!empty($old['name'])&&Auth::can('patients.view')){
    try{$duplicateReview=(new PatientIntake())->duplicates([...$old,'_request_key'=>$requestKey]);}catch(ValidationException){}
}
if($intake&&$key==='admissions'){
    try{
        $selection=static fn($name)=>PatientIntake::optionalId($old[$name]??(!$old?($_GET[$name]??null):null));
        $admissionContext=(new PatientIntake())->admissionContext($selection('patient_id'),$selection('bed_id'));
    }catch(ValidationException){}
}
?>
<a class="back-link" href="/modules/<?=e($key)?><?= $id?'/'.$id:''?>">← <?=e(t('Back'))?> to <?=e(t($m['title']))?></a>
<section class="page-heading"><div><div class="eyebrow"><?=e(t($m['group']))?></div><h1><?=e(t($title))?></h1><p><?=e(t($m['title']))?> · Fields marked <span class="required">*</span> are required.</p></div><span class="privacy-chip"><?=icon('shield')?>Protected workspace</span></section>
<?php if($key==='encounters'): ?>
<section class="panel visit-guide" aria-label="<?=e(t('Patient visit workflow'))?>">
    <span class="icon-tile blue"><?=icon('heart')?></span>
    <div><strong><?=e(t('A visit is a consultation or treatment with a patient.'))?></strong>
    <p><?=e(t('Choose the patient, record why they came, and add your assessment and plan. Save the visit first; sign it when the documentation is complete.'))?></p></div>
</section>
<?php endif; ?>
<?php if($key==='prescriptions'): ?><div class="notice warning">Prescription details must be entered by an authorized clinician. This system does not calculate doses, screen interactions, or recommend treatment.</div><?php endif; ?>
<?php if(in_array($key,['vitals','notes','maternity','expenses','payments','stock'],true)): ?><div class="notice info">This is an append-only record. Review your entry before saving; corrections require a new, traceable entry.</div><?php endif; ?>
<?php if($intake): ?><div class="intake-intro panel"><span class="icon-tile blue"><?=icon($key==='patients'?'patients':'bed')?></span><div>
<strong><?=e(t($key==='patients'?'One patient, one permanent record':'Admission belongs to an existing patient'))?></strong>
<p><?=e(t($key==='patients'?'Search existing records first. A medical record number is assigned only after saving.':'Identify the patient, record the authorized clinician and reason, then choose an available bed.'))?></p></div>
<?php if(Auth::can('patients.view')): ?><a class="button compact" href="/modules/patients"><?=icon('search')?><?=e(t('Search patients'))?></a><?php endif; ?></div><?php endif; ?>
<form method="post" action="/modules/<?=e($key)?><?=$id?'/'.$id:''?>" class="record-form panel<?=$intake?' intake-form':''?>" <?=$intake?'data-intake="'.e($key).'"':''?>>
<?=csrf()?><input type="hidden" name="_request_key" value="<?=e($requestKey)?>"><?php if($id): ?><input type="hidden" name="_version" value="<?=e($row['record_version'])?>"><?php endif; ?>
<div class="form-section-heading"><span class="icon-tile purple"><?=icon($m['icon'])?></span><div><h2><?=e(t($m['title']))?> details</h2><p><?=$intake?e(t($key==='patients'?'Patient profile and contact details':'Inpatient episode · Kabul time')):'Dates and times use Asia/Kabul. Amounts use AFN.'?></p></div></div>
<div class="form-workbench<?=$hasFormRail?' has-form-rail':''?>"><div class="form-rail">
<div class="form-progress" data-form-progress hidden>
    <div><strong><?=e(t('Required fields'))?></strong><span data-form-progress-label aria-live="polite"></span></div>
    <progress value="0" max="1" data-form-progress-bar aria-label="<?=e(t('Required fields'))?>"></progress>
</div>
<?php if($hasFormRail): ?>
<nav class="form-section-nav" aria-label="<?=e(t('Form sections'))?>">
    <strong><?=e(t('Form sections'))?></strong>
    <div><?php $sectionIndex=0; foreach($fieldGroups as $groupName=>$fields): ?>
        <a href="#form-section-<?=++$sectionIndex?>"><span class="form-nav-step" aria-hidden="true"><?=$sectionIndex?></span><span><?=e(t($groupName))?></span></a>
    <?php endforeach; ?>
    <?php if($intake&&$key==='patients'): ?><a href="#duplicate-review"><?=e(t('Check existing patients'))?></a><?php endif; ?>
    <?php if($key==='invoices'): ?><a href="#invoice-editor"><?=e(t('Invoice lines'))?></a><?php endif; ?></div>
</nav>
<?php endif; ?>
</div><div class="form-workbench-body">
<?php $sectionIndex=0; foreach($fieldGroups as $groupName=>$fields): ++$sectionIndex; ?>
<section class="form-block" id="form-section-<?=$sectionIndex?>" aria-labelledby="form-title-<?=$sectionIndex?>">
<h3 id="form-title-<?=$sectionIndex?>"><span class="interface-section-step" aria-hidden="true"><?=$sectionIndex?></span><?=e(t($groupName))?></h3>
<div class="form-grid">
<?php foreach($fields as $name=>$field):
$type=$field['type'];$value=$old[$name]??($row[$name]??($field['default']??''));
if($type==='money') $value=$old[$name]??(isset($row[$name.'_minor'])?number_format((int)$row[$name.'_minor']/100,2,'.',''):'');
if($type==='secret') $value='';
if(!$id && !$old && $type==='datetime-local') $value=date('Y-m-d\TH:i');
if($type==='datetime-local' && $value) $value=date('Y-m-d\TH:i',strtotime((string)$value));
if(!$id && !$old && isset($_GET[$name]) && (in_array($name,['patient_id','invoice_id','encounter_id'],true)||($key==='admissions'&&$name==='bed_id')||($key==='beds'&&$name==='ward_id')) && is_string($_GET[$name]) && ctype_digit($_GET[$name])) $value=(int)$_GET[$name];
$required=$field['required'];
$visitHints=$key==='encounters'?['chief_complaint'=>'Example: Patient reports headache for two days.','diagnosis'=>'Only enter a diagnosis based on your clinical assessment.','clinical_notes'=>'Record your examination, assessment, treatment and next steps.','follow_up_date'=>'Leave blank if no follow-up date has been arranged.']:[]; ?>
<div class="field <?=in_array($type,['textarea'],true)?'span-two':''?>"><label for="field-<?=e($name)?>"><?=e(t($field['label']))?><?php if($required):?> <span class="required" aria-hidden="true">*</span><?php else: ?> <span class="optional-label"><?=e(t('Optional'))?></span><?php endif; ?></label>
<?php if($type==='textarea'): ?><textarea id="field-<?=e($name)?>" name="<?=e($name)?>" rows="4" maxlength="<?=e($field['max']??12000)?>" <?=$required?'required':''?>><?=e($value)?></textarea>
<?php elseif($type==='select'): ?><select id="field-<?=e($name)?>" name="<?=e($name)?>" <?=$required?'required':''?>><option value="">Select an option</option><?php foreach($field['options'] as $option): ?><option value="<?=e($option)?>" <?=(string)$value===(string)$option?'selected':''?>><?=e(t(ucwords(str_replace('_',' ',$option))))?></option><?php endforeach; ?></select>
<?php elseif($key==='encounters'&&$id&&$name==='patient_id'): $visitPatient=\App\Support\Database::get()->one('SELECT mrn,name FROM patients WHERE id=?',[(int)$row['patient_id']]); ?>
<input id="field-patient_id" type="text" value="<?=e(($visitPatient['mrn']??'').' · '.($visitPatient['name']??''))?>" readonly><input type="hidden" name="patient_id" value="<?=e($row['patient_id'])?>">
<small><?=e(t('A saved visit belongs to its original patient. Start a new visit for another patient.'))?></small>
<?php elseif($type==='reference'): ?>
<?php $lookupHint=match(true){
    $name==='invoice_id'&&$key==='payments'=>Auth::can('patients.view')?'Invoice number, patient name or MRN':'Invoice number',
    $field['table']==='patients'&&($key==='admissions'||Auth::can('patients.view'))=>'Name, patient ID (MRN), family name or phone',
    $field['table']==='patients'=>'Patient name or MRN',
    $key==='admissions'&&$name==='bed_id'=>'Bed, ward or department',
    default=>t($field['label'])
}; ?>
<div class="reference-control" data-reference data-module="<?=e($key)?>" data-field="<?=e($name)?>" data-search-pending="<?=e(t('Searching… Current selection is unchanged.'))?>" data-search-results="<?=e(t('matching records. Select a record below.'))?>" data-search-empty="<?=e(t('No matches. Refine your search.'))?>" data-selection-preserved="<?=e(t('Current selection is unchanged until you select another record.'))?>" data-search-failed="<?=e(t('Search failed. Your selection was preserved; try again.'))?>" data-choose-record="<?=e(t('Select a record'))?>" data-invoice-unavailable="<?=e(t('The selected invoice is no longer payable. Choose another invoice.'))?>"><input class="reference-search" aria-describedby="reference-status-<?=e($name)?>" type="search" aria-label="<?=e(t('Search by').' '.t($lookupHint))?>" placeholder="<?=e(t($lookupHint))?>" autocomplete="off"><span class="reference-select-caption"><?=e(t('Choose a matching record'))?></span><select id="field-<?=e($name)?>" name="<?=e($name)?>" aria-describedby="reference-status-<?=e($name)?>" <?=$required?'required':''?>><option value="">Select <?=e(strtolower($field['label']))?></option><?php foreach($service->options($key,$name,'',$value?(int)$value:null) as $option): ?><option value="<?=e($option['id'])?>" <?=(int)$value===(int)$option['id']?'selected':''?> <?=isset($option['remaining_minor'])?'data-remaining-minor="'.e((string)$option['remaining_minor']).'"':''?>><?=e($option['label'])?></option><?php endforeach; ?></select><small id="reference-status-<?=e($name)?>" class="reference-status" role="status"><?=e(t('Type to narrow the list, then select the correct record.'))?></small></div>
<?php else: $inputType=match($type){'money','decimal'=>'number','secret'=>'text',default=>$type}; ?><input id="field-<?=e($name)?>" type="<?=e($inputType)?>" name="<?=e($name)?>" value="<?=e($value)?>" <?=$required?'required':''?> <?=isset($field['min'])?'min="'.e($field['min']).'"':''?> <?=isset($field['max'])&&in_array($type,['number','decimal'],true)?'max="'.e($field['max']).'"':''?> <?=in_array($type,['money','decimal'],true)?'step="0.01"':''?> <?=isset($field['max'])&&!in_array($type,['number','decimal'],true)?'maxlength="'.e($field['max']).'"':''?> <?=$type==='secret'?'autocomplete="off"':''?> <?=$type==='date'&&($field['past']??false)?'max="'.date('Y-m-d').'"':''?>>
<?php endif; ?>
<?php if(isset($visitHints[$name])): ?><small class="visit-field-hint"><?=e(t($visitHints[$name]))?></small><?php endif; ?>
<?php if($key==='appointments'&&$name==='duration_minutes'): ?><div class="appointment-time-preview" data-appointment-time-preview hidden><span><?=e(t('Estimated end time (Kabul)'))?></span><output data-appointment-end dir="ltr" aria-live="polite">—</output><small><?=e(t('The server checks clinician availability when you save.'))?></small></div><?php endif; ?>
<?php if($key==='payments'&&$name==='invoice_id'): ?>
<div class="payment-context" data-payment-context hidden data-choose="<?=e(t('Choose an unpaid or partially paid invoice.'))?>" data-exceeds="<?=e(t('Amount exceeds the displayed balance.'))?>" data-recheck="<?=e(t('Balance will be checked again when saving.'))?>" data-unavailable="<?=e(t('This invoice is no longer payable. No payment was saved.'))?>">
    <div><span><?=e(t('Outstanding balance'))?></span><strong data-payment-balance dir="ltr">—</strong></div>
    <div class="payment-context-actions"><button type="button" class="button compact" data-pay-full disabled><?=e(t('Use full balance'))?></button><button type="button" class="button compact" data-pay-refresh disabled><?=e(t('Refresh balance'))?></button></div>
    <div class="payment-after"><span><?=e(t('Estimated balance after payment'))?></span><strong data-payment-after dir="ltr">—</strong></div>
    <p data-payment-status role="status"><?=e(t('Choose an unpaid or partially paid invoice.'))?></p>
</div>
<?php endif; ?>
<?php if($name==='national_id'): ?><small><?=$id?'Leave blank to keep the encrypted identity number.':'Optional; encrypted before storage. Do not enter identity data in a training workspace.'?></small><?php endif; ?>
<?php if($name==='date_of_birth'): ?><small><?=e(t('Leave blank when unknown. Mark estimated dates explicitly.'))?></small><small data-age-preview data-age="<?=e(t('Age'))?>" data-estimated="<?=e(t('Estimated age'))?>" data-years="<?=e(t('years'))?>" aria-live="polite"></small><?php endif; ?>
<?php if($intake&&$key==='admissions'&&$name==='patient_id'): ?><small><?=e(t('Find by medical record number, name, family name or phone. Confirm identity before continuing.'))?></small><?php endif; ?>
<?php if($intake&&$key==='admissions'&&$name==='bed_id'): ?><small><?=e(t('Search by bed, ward or department. Availability is checked again when saving.'))?></small><?php endif; ?>
</div><?php endforeach; ?>
</div>
<?php if($intake&&$key==='patients'&&$groupName==='Contact information'): ?><?php require ROOT.'/resources/views/partials/intake-duplicates.php'; ?><?php endif; ?>
<?php if($intake&&$key==='admissions'&&$groupName==='Patient identification'): ?><?php require ROOT.'/resources/views/partials/intake-patient.php'; ?><?php endif; ?>
<?php if($intake&&$key==='admissions'&&$groupName==='Bed assignment'): ?><?php require ROOT.'/resources/views/partials/intake-bed.php'; ?><?php endif; ?>
</section>
<?php endforeach; ?>
<?php if($key==='invoices'): ?>
<div class="invoice-editor" id="invoice-editor"><div class="section-title"><h2><?=e(t('Invoice lines'))?></h2><button type="button" class="button compact" data-add-line><?=icon('plus')?>Add line</button></div><p class="muted">Prices come from the service catalog. Server calculations determine the saved total.</p>
<p class="muted small invoice-line-help" id="invoice-line-help">1–20 lines per invoice. <span data-invoice-line-count role="status"></span></p><div id="invoice-lines" aria-describedby="invoice-line-help"><?php $lines=array_values(array_filter(is_array($old['items']??null)?array_slice($old['items'],0,20):[],'is_array'));if(!$lines)$lines=[['service_id'=>'','quantity'=>1]];foreach($lines as $i=>$line): ?><div class="invoice-line"><div class="field"><label for="invoice-service-<?=$i?>">Service</label><select id="invoice-service-<?=$i?>" name="items[<?=$i?>][service_id]" required data-service><option value="">Choose a service</option><?php foreach($catalog as $s): ?><option value="<?=$s['id']?>" data-price="<?=$s['price_minor']?>" <?=(int)($line['service_id']??0)===(int)$s['id']?'selected':''?>><?=e($s['name'].' · '.money($s['price_minor']))?></option><?php endforeach; ?></select></div><div class="field"><label for="invoice-quantity-<?=$i?>">Quantity</label><input id="invoice-quantity-<?=$i?>" type="number" min="1" max="10000" name="items[<?=$i?>][quantity]" value="<?=e($line['quantity']??1)?>" required data-quantity></div><div class="invoice-line-amount"><span><?=e(t('Line total'))?></span><output data-line-total dir="ltr">—</output></div><button type="button" class="icon-button remove-line" data-remove-line aria-label="Remove invoice line <?=$i+1?>">×</button></div><?php endforeach; ?></div>
<?php if(Auth::user()['role']==='admin'): ?><div class="field discount-field"><label for="discount">Authorized discount (AFN)</label><input type="number" min="0" max="999999999.99" step="0.01" value="<?=e($old['discount']??'0')?>" name="discount" id="discount"></div><?php endif; ?><div class="invoice-summary-editor" data-estimate-valid="<?=e(t('The saved total is calculated by the server.'))?>" data-estimate-limit="<?=e(t('The invoice exceeds the supported accounting amount limit.'))?>" data-estimate-discount="<?=e(t('Enter a valid discount not exceeding the subtotal.'))?>" data-estimate-incomplete="<?=e(t('Select every service and a valid quantity to preview the total.'))?>"><dl><div><dt><?=e(t('Subtotal'))?></dt><dd data-invoice-subtotal dir="ltr">0.00 AFN</dd></div><div><dt><?=e(t('Discount'))?></dt><dd data-invoice-discount dir="ltr">0.00 AFN</dd></div></dl><div class="invoice-preview"><?=e(t('Estimated total'))?> <strong id="invoice-preview" class="numeric" dir="ltr" aria-live="polite" aria-atomic="true">0.00 AFN</strong></div><p class="muted" data-invoice-estimate-note><?=e(t('The saved total is calculated by the server.'))?></p></div></div>
<?php endif; ?>
<?php if($intake&&$key==='admissions'): ?>
<section class="intake-confirm"><h3><?=e(t('Review and confirm admission'))?></h3>
<p class="muted"><?=e(t('This creates an active inpatient episode and assigns the selected bed at the current Kabul time. It does not create a diagnosis or clinical order.'))?></p>
<label class="checkbox-label"><input type="checkbox" name="_admission_confirm" value="1" required><span><?=e(t('I verified the patient identity, responsible clinician and intended bed.'))?></span></label></section>
<?php elseif($intake&&$key==='patients'): ?><section class="intake-confirm"><h3><?=e(t('Review and register'))?></h3><p class="muted"><?=e(t('Verify identity and contact details. Register a separate person only when no existing record belongs to them.'))?></p></section><?php endif; ?>
</div></div>
<div class="form-footer"><p><?=icon('shield')?>Your changes are recorded in the audit trail.</p><div><a class="button" href="/modules/<?=e($key)?><?=$id?'/'.$id:''?>"><?=e(t('Cancel'))?></a>
<?php if($intake&&$key==='patients'&&Auth::can('admissions.write')): ?><button type="submit" class="button" name="_next" value="admit"><?=icon('arrow')?><?=e(t('Register and admit'))?></button><?php endif; ?>
<?php if(!$id&&in_array($key,['invoices','payments'],true)&&Auth::can($key.'.view')): ?><button type="submit" class="button" name="_next" value="print"><?=icon('print')?><?=e(t($key==='invoices'?'Save and print invoice':'Save and print receipt'))?></button><?php endif; ?>
<button type="submit" class="button primary" data-save-button><?=icon('check')?><?=e(t($key==='encounters'?'Save patient visit':($intake?($key==='patients'?'Register patient':'Confirm admission'):($key==='invoices'?'Issue invoice':($key==='payments'?'Record payment':'Save record')))))?></button></div></div></form>
