<?php use App\Services\TrashService;
$moving=$operation==='move';$purging=$operation==='purge';$linked=$entry['module_key']==='patients_linked';
$allowed=$moving||(($entry['readable']??false)&&(!$purging||$entry['retain_until']<=now()));
$back=$moving?'/modules/'.($linked?'patients':$entry['module_key']).'/'.$entry['record_id']:'/trash';
?>
<a class="back-link" href="<?=e($back)?>">← Back</a>
<section class="page-heading"><div><div class="eyebrow">Trash / Confirmation</div><h1><?=e(t($title))?></h1><p>Review the record and confirm your decision.</p></div></section>
<section class="panel record-form"><div class="panel-heading"><div><h2><?=e($entry['label'])?></h2><p><?=e(t(TrashService::MODULES[$entry['module_key']]['label']))?> · Original record #<?=e($entry['record_id'])?><?php if(!empty($entry['mrn'])): ?> · <?=e($entry['mrn'])?><?php endif; ?></p></div></div>
<div class="panel-body">
<?php if($linked): ?>
<div class="notice warning"><strong><?=e(t($moving?'Force delete patient (recoverable)':'Recover patient and linked records'))?></strong>
<p><?=$moving?'The patient and linked clinical records will disappear from active registers. The original data and IDs remain in the database with a deletion marker. Unfinished care, open billing, and retained merge identities block this action. Financial and stock history remain intact.':'The patient and all linked clinical records will reappear with their original IDs. Check for duplicate registrations before recovery. Financial and stock history was never removed.'?></p></div>
<?php if(!empty($entry['linked_counts'])): ?><dl class="detail-list"><?php foreach($entry['linked_counts'] as $label=>$count): ?><div><dt><?=e(t($label))?></dt><dd class="numeric"><?=e($count)?></dd></div><?php endforeach; ?></dl><?php endif; ?>
<?php elseif($moving): ?><div class="notice warning">This removes the unused record from its live module and selectors. Existing dependencies will block the action. The original data is retained in an encrypted archive for restoration.</div>
<?php elseif($purging): ?><div class="notice warning"><strong>Permanent deletion.</strong> This removes the recoverable archive from the application. It cannot be restored here afterward. Audit metadata and existing backups remain. This action is not secure physical erasure or a legal retention determination.</div>
<?php else: ?><div class="notice info">The original ID and registration or catalog data will be restored, including its previous status. Identity conflicts or missing dependencies block the restoration. Verify the entry is still suitable for use. For a patient, review the active registry for possible duplicates before restoring the original registration.</div><?php endif; ?>
<?php if(!$allowed): ?><p>This archive is unreadable or its minimum recovery period has not expired. No changes can be made here.</p><a class="button" href="/trash">Return to Trash</a>
<?php else: ?><form method="post" action="<?=e($path)?>" class="stack-form"><?=csrf()?>
<?php if($moving): ?><input type="hidden" name="_version" value="<?=e($row['record_version'])?>"><?php endif; ?>
<div class="field"><label for="trash-reason">Reason <span class="required">*</span></label><textarea id="trash-reason" name="reason" rows="3" maxlength="500" required><?=e($old['reason']??'')?></textarea><small>Use an administrative explanation. Do not enter patient information.</small></div>
<?php if($linked): ?><div class="field"><label for="recovery-password"><?=e(t('Current administrator password'))?></label><input id="recovery-password" name="current_password" type="password" autocomplete="current-password" required></div><?php endif; ?>
<?php if($purging&&$entry['module_key']==='patients'): ?><label class="checkbox-label"><input name="retention_review" type="checkbox" value="1" required><span>I verified the applicable retention policy, legal holds and authorization for permanent removal of this erroneous unused registration.</span></label><?php endif; ?><?php if($purging): ?><div class="field"><label for="trash-confirmation">Type DELETE to confirm</label><input id="trash-confirmation" name="confirmation" required pattern="DELETE" autocomplete="off"></div><div class="field"><label for="trash-password">Current administrator password</label><input id="trash-password" name="current_password" type="password" autocomplete="current-password" required></div><?php endif; ?>
<label class="checkbox-label"><input name="confirm" type="checkbox" value="1" required><span>I have reviewed this record and confirm this action.</span></label>
<div class="heading-actions"><a class="button" href="<?=e($back)?>">Cancel</a><button type="submit" class="button <?=$operation==='restore'?'primary':'danger-outline'?>"><?=e(t($title))?></button></div></form><?php endif; ?>
</div></section>
