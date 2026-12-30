<?php use App\Support\{Security,Auth,FormLayout}; $fieldGroups=FormLayout::groups($key,$m['fields']); ?>
<a class="back-link" href="/modules/<?=e($key)?><?= $id?'/'.$id:''?>">← <?=e(t('Back'))?> to <?=e(t($m['title']))?></a>
<section class="page-heading"><div><div class="eyebrow"><?=e(t($m['group']))?></div><h1><?=e(t($id?'Edit record':'Create record'))?></h1><p><?=e(t($m['title']))?> · Fields marked <span class="required">*</span> are required.</p></div><span class="privacy-chip"><?=icon('shield')?>Protected workspace</span></section>
<?php if($key==='prescriptions'): ?><div class="notice warning">Prescription details must be entered by an authorized clinician. This system does not calculate doses, screen interactions, or recommend treatment.</div><?php endif; ?>
<?php if(in_array($key,['vitals','notes','maternity','expenses','payments','stock'],true)): ?><div class="notice info">This is an append-only record. Review your entry before saving; corrections require a new, traceable entry.</div><?php endif; ?>
<form method="post" action="/modules/<?=e($key)?><?=$id?'/'.$id:''?>" class="record-form panel">
<?=csrf()?><input type="hidden" name="_request_key" value="<?=e($old['_request_key']??Security::requestKey())?>"><?php if($id): ?><input type="hidden" name="_version" value="<?=e($row['record_version'])?>"><?php endif; ?>
<div class="form-section-heading"><span class="icon-tile purple"><?=icon($m['icon'])?></span><div><h2><?=e(t($m['title']))?> details</h2><p>Dates and times use Asia/Kabul. Amounts use AFN.</p></div></div>
<div class="form-progress" data-form-progress hidden>
    <div><strong><?=e(t('Required fields'))?></strong><span data-form-progress-label aria-live="polite"></span></div>
    <progress value="0" max="1" data-form-progress-bar aria-label="<?=e(t('Required fields'))?>"></progress>
</div>
<?php if(count($fieldGroups)>1||$key==='invoices'): ?>
<nav class="form-section-nav" aria-label="<?=e(t('Form sections'))?>">
    <strong><?=e(t('Form sections'))?></strong>
    <div><?php $sectionIndex=0; foreach($fieldGroups as $groupName=>$fields): ?>
        <a href="#form-section-<?=++$sectionIndex?>"><?=e(t($groupName))?></a>
    <?php endforeach; ?>
    <?php if($key==='invoices'): ?><a href="#invoice-editor"><?=e(t('Invoice lines'))?></a><?php endif; ?></div>
</nav>
<?php endif; ?>
<?php $sectionIndex=0; foreach($fieldGroups as $groupName=>$fields): ++$sectionIndex; ?>
<section class="form-block" id="form-section-<?=$sectionIndex?>" aria-labelledby="form-title-<?=$sectionIndex?>">
<h3 id="form-title-<?=$sectionIndex?>"><?=e(t($groupName))?></h3>
<div class="form-grid">
<?php foreach($fields as $name=>$field):
$type=$field['type'];$value=$old[$name]??($row[$name]??($field['default']??''));
if($type==='money') $value=$old[$name]??(isset($row[$name.'_minor'])?number_format((int)$row[$name.'_minor']/100,2,'.',''):'');
if($type==='secret') $value='';
if(!$id && !$old && $type==='datetime-local') $value=date('Y-m-d\TH:i');
if($type==='datetime-local' && $value) $value=date('Y-m-d\TH:i',strtotime((string)$value));
if(!$id && !$old && isset($_GET[$name]) && (in_array($name,['patient_id','invoice_id','encounter_id'],true)||($key==='admissions'&&$name==='bed_id')||($key==='beds'&&$name==='ward_id')) && is_string($_GET[$name]) && ctype_digit($_GET[$name])) $value=(int)$_GET[$name];
$required=$field['required']; ?>
<div class="field <?=in_array($type,['textarea'],true)?'span-two':''?>"><label for="field-<?=e($name)?>"><?=e(t($field['label']))?><?php if($required):?> <span class="required" aria-hidden="true">*</span><?php else: ?> <span class="optional-label"><?=e(t('Optional'))?></span><?php endif; ?></label>
<?php if($type==='textarea'): ?><textarea id="field-<?=e($name)?>" name="<?=e($name)?>" rows="4" maxlength="<?=e($field['max']??12000)?>" <?=$required?'required':''?>><?=e($value)?></textarea>
<?php elseif($type==='select'): ?><select id="field-<?=e($name)?>" name="<?=e($name)?>" <?=$required?'required':''?>><option value="">Select an option</option><?php foreach($field['options'] as $option): ?><option value="<?=e($option)?>" <?=(string)$value===(string)$option?'selected':''?>><?=e(t(ucwords(str_replace('_',' ',$option))))?></option><?php endforeach; ?></select>
<?php elseif($type==='reference'): ?>
<div class="reference-control" data-reference data-module="<?=e($key)?>" data-field="<?=e($name)?>"><input class="reference-search" type="search" aria-label="Search <?=e($field['label'])?>" placeholder="Type to search <?=e(strtolower($field['label']))?>…" autocomplete="off"><select id="field-<?=e($name)?>" name="<?=e($name)?>" <?=$required?'required':''?>><option value="">Select <?=e(strtolower($field['label']))?></option><?php foreach($service->options($key,$name,'',$value?(int)$value:null) as $option): ?><option value="<?=e($option['id'])?>" <?=(int)$value===(int)$option['id']?'selected':''?>><?=e($option['label'])?></option><?php endforeach; ?></select><small class="reference-status" aria-live="polite">Search to find records beyond the first 100.</small></div>
<?php else: $inputType=match($type){'money','decimal'=>'number','secret'=>'text',default=>$type}; ?><input id="field-<?=e($name)?>" type="<?=e($inputType)?>" name="<?=e($name)?>" value="<?=e($value)?>" <?=$required?'required':''?> <?=isset($field['min'])?'min="'.e($field['min']).'"':''?> <?=isset($field['max'])&&in_array($type,['number','decimal'],true)?'max="'.e($field['max']).'"':''?> <?=in_array($type,['money','decimal'],true)?'step="0.01"':''?> <?=isset($field['max'])&&!in_array($type,['number','decimal'],true)?'maxlength="'.e($field['max']).'"':''?> <?=$type==='secret'?'autocomplete="off"':''?> <?=$type==='date'&&($field['past']??false)?'max="'.date('Y-m-d').'"':''?>>
<?php endif; ?>
<?php if($name==='national_id'): ?><small><?=$id?'Leave blank to keep the encrypted identity number.':'Optional; encrypted before storage. Do not enter identity data in a training workspace.'?></small><?php endif; ?>
<?php if($name==='date_of_birth'): ?><small>Leave blank when unknown. Mark estimated dates explicitly.</small><?php endif; ?>
</div><?php endforeach; ?>
</div>
</section>
<?php endforeach; ?>
<?php if($key==='invoices'): ?>
<div class="invoice-editor" id="invoice-editor"><div class="section-title"><h2><?=e(t('Invoice lines'))?></h2><button type="button" class="button compact" data-add-line><?=icon('plus')?>Add line</button></div><p class="muted">Prices come from the service catalog. Server calculations determine the saved total.</p>
<p class="muted small invoice-line-help" id="invoice-line-help">1–20 lines per invoice. <span data-invoice-line-count role="status"></span></p><div id="invoice-lines" aria-describedby="invoice-line-help"><?php $lines=$old['items']??[['service_id'=>'','quantity'=>1]];foreach($lines as $i=>$line): ?><div class="invoice-line"><div class="field"><label for="invoice-service-<?=$i?>">Service</label><select id="invoice-service-<?=$i?>" name="items[<?=$i?>][service_id]" required data-service><option value="">Choose a service</option><?php foreach($catalog as $s): ?><option value="<?=$s['id']?>" data-price="<?=$s['price_minor']?>" <?=(int)($line['service_id']??0)===(int)$s['id']?'selected':''?>><?=e($s['name'].' · '.money($s['price_minor']))?></option><?php endforeach; ?></select></div><div class="field"><label for="invoice-quantity-<?=$i?>">Quantity</label><input id="invoice-quantity-<?=$i?>" type="number" min="1" max="10000" name="items[<?=$i?>][quantity]" value="<?=e($line['quantity']??1)?>" required data-quantity></div><button type="button" class="icon-button remove-line" data-remove-line aria-label="Remove invoice line <?=$i+1?>">×</button></div><?php endforeach; ?></div>
<?php if(Auth::user()['role']==='admin'): ?><div class="field discount-field"><label for="discount">Authorized discount (AFN)</label><input type="number" min="0" step="0.01" value="<?=e($old['discount']??'0')?>" name="discount" id="discount"></div><?php endif; ?><div class="invoice-preview">Estimated total <strong id="invoice-preview" class="numeric" aria-live="polite" aria-atomic="true">0.00 AFN</strong></div></div>
<?php endif; ?>
<div class="form-footer"><p><?=icon('shield')?>Your changes are recorded in the audit trail.</p><div><a class="button" href="/modules/<?=e($key)?><?=$id?'/'.$id:''?>"><?=e(t('Cancel'))?></a><button type="submit" class="button primary" data-save-button><?=icon('check')?><?=e(t('Save record'))?></button></div></div></form>
