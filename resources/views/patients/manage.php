<?php
$id=(int)$source['id'];$base='/patients/manage/'.$id;$status=$state['state']??'active';
$identity=static function(array $person):void{ ?>
<dl class="detail-list">
<div><dt>Patient ID</dt><dd><bdi><?=e($person['mrn'])?></bdi> · #<?=e($person['id'])?></dd></div>
<div><dt>Full name</dt><dd dir="auto"><?=e($person['name'])?></dd></div>
<div><dt>Father / family name</dt><dd dir="auto"><?=e($person['father_name']??'Not recorded')?></dd></div>
<div><dt>Recorded sex</dt><dd><?=e(t(ucfirst($person['sex'])))?></dd></div>
<div><dt>Birth date</dt><dd><?=e($person['date_of_birth']??'Not recorded')?> · <?=e(t($person['birth_date_estimated']))?></dd></div>
<div><dt>Record version</dt><dd><?=e($person['record_version'])?></dd></div>
</dl>
<?php }; ?>
<a class="back-link" href="/modules/patients/<?=$id?>">← <?=e(t('Patient record'))?></a>
<section class="page-heading"><div><div class="eyebrow">Patients / Registry</div><h1>Patient management</h1><p>Review the identity, preserve medical history and record administrative decisions.</p></div><?=badge($status)?></section>
<section class="panel record-details"><div class="panel-heading"><div><h2>Patient registration</h2><p>Verify the original medical record number before taking an action.</p></div></div><?php $identity($source); ?></section>
<?php if($status==='active'): ?>
<div class="notice info">Archive keeps all existing records accessible. Move to Trash is only for a registration without dependent records. A duplicate merge keeps both registration identities, marks the unused one as merged, and links it to an active patient; it never transfers clinical or financial records.</div>
<section class="panel record-form"><div class="panel-heading"><div><h2>Archive patient</h2><p>Hide this patient from active registration and new-care selections. Unfinished care or billing blocks this action.</p></div></div>
<div class="panel-body"><form class="stack-form" method="post" action="<?=$base?>/archive"><?=csrf()?><input type="hidden" name="_version" value="<?=e($source['record_version'])?>">
<div class="field"><label for="archive-reason">Reason</label><textarea id="archive-reason" name="reason" maxlength="500" rows="3" required></textarea></div>
<label class="checkbox-label"><input type="checkbox" name="confirm" value="1" required><span>I reviewed the patient identity and confirm that active care is not required.</span></label><div class="heading-actions"><button type="submit" class="button">Archive patient</button></div></form></div></section>
<section class="panel record-form"><div class="panel-heading"><div><h2>Merge unused duplicate</h2><p>This source must have no linked records. The retained patient remains active and its existing data is unchanged.</p></div></div>
<div class="panel-body"><form method="get" action="<?=$base?>" class="search-form"><div class="filter-field"><label for="target-patient">Patient record number to keep (numeric ID)</label><input id="target-patient" name="target" inputmode="numeric" pattern="[0-9]{1,18}" required value="<?=e($target['id']??'')?>"></div><button class="button" type="submit">Review target</button></form>
<?php if($candidates): ?><h3>Possible matches (not proof of identity)</h3><div class="task-list"><?php foreach($candidates as $candidate): ?><a class="task-row" href="<?=$base?>?target=<?=(int)$candidate['id']?>"><span><strong dir="auto"><?=e($candidate['name'])?></strong><small><?=e($candidate['mrn'])?> · #<?=e($candidate['id'])?> · <?=e($candidate['date_of_birth']??'Unknown birth date')?></small></span><span>Review</span><?=icon('chevron')?></a><?php endforeach; ?></div><?php endif; ?>
<?php if($target): ?><div class="notice warning"><strong>Review both identities.</strong> Shared names alone are not proof of duplication. The server also checks exact birth date, recorded sex, corroborating information, conflicts and dependencies. Do not proceed if unsure.</div>
<section class="panel record-details"><div class="panel-heading"><h3>Retained patient</h3></div><?php $identity($target); ?></section>
<form method="post" action="<?=$base?>/merge" class="stack-form"><?=csrf()?><input type="hidden" name="_version" value="<?=e($source['record_version'])?>"><input type="hidden" name="target_id" value="<?=e($target['id'])?>"><input type="hidden" name="_target_version" value="<?=e($target['record_version'])?>">
<div class="field"><label for="merge-reason">Reason</label><textarea id="merge-reason" name="reason" maxlength="500" rows="3" required><?=e($old['reason']??'')?></textarea></div>
<div class="field"><label for="merge-password">Current administrator password</label><input id="merge-password" name="current_password" type="password" autocomplete="current-password" required></div>
<label class="checkbox-label"><input type="checkbox" name="confirm" value="1" required><span>I verified that these registrations belong to the same person, and selected the correct retained record. No clinical history will be moved.</span></label><div class="heading-actions"><button class="button primary" type="submit">Confirm duplicate merge</button></div></form><?php endif; ?></div></section>
<section class="panel"><div class="panel-heading"><div><h2>Move registration to Trash</h2><p>For erroneous, unused registrations only. Any linked record blocks deletion.</p></div><a class="button danger-outline" href="/trash/move/patients/<?=$id?>">Move to Trash</a></div></section>
<?php else: ?>
<div class="notice warning"><?php if($status==='merged'): ?>This duplicate is linked to <a class="text-link" href="/modules/patients/<?=e($state['merged_into_id'])?>">patient #<?=e($state['merged_into_id'])?></a>. Use the retained record.<?php else: ?>This registration is archived. Existing history remains available; reactivate it before starting new care.<?php endif; ?></div>
<section class="panel record-form"><div class="panel-heading"><h2><?=$status==='merged'?'Undo duplicate merge':'Reactivate patient'?></h2></div><div class="panel-body">
<form class="stack-form" method="post" action="<?=$base?>/<?=$status==='merged'?'unmerge':'reactivate'?>"><?=csrf()?><input type="hidden" name="_version" value="<?=e($source['record_version'])?>">
<div class="field"><label for="reactivate-reason">Reason</label><textarea id="reactivate-reason" name="reason" maxlength="500" rows="3" required><?=e($old['reason']??'')?></textarea></div>
<?php if($status==='merged'): ?><div class="field"><label for="unmerge-password">Current administrator password</label><input id="unmerge-password" name="current_password" type="password" autocomplete="current-password" required></div><?php endif; ?>
<label class="checkbox-label"><input name="confirm" type="checkbox" value="1" required><span>I verified the identity and confirm this administrative action.</span></label><div class="heading-actions"><button class="button primary" type="submit"><?=$status==='merged'?'Undo duplicate merge':'Reactivate patient'?></button></div></form></div></section>
<?php endif; ?>
<section class="panel records-panel"><div class="panel-heading"><div><h2>Registry decision history</h2><p>Most recent 20 decisions. Clinical values are not included in this log.</p></div></div>
<?php if(!$events): ?><div class="empty-state"><h3>No registry decisions yet</h3></div><?php else: ?><div class="table-scroll" tabindex="0" role="region" aria-label="Patient registry decisions"><table><thead><tr><th scope="col">Action</th><th scope="col">Administrator</th><th scope="col">Date</th><th scope="col">Reason</th><th scope="col">Related patient</th></tr></thead><tbody><?php foreach($events as $event): ?><tr><td><?=e(ucfirst($event['action']))?></td><td><?=e($event['actor'])?></td><td dir="ltr"><?=e($event['created_at'])?></td><td><?=e($event['reason'])?></td><td><?php if($event['target_id']): ?><a class="text-link" href="/modules/patients/<?=e($event['target_id'])?>">#<?=e($event['target_id'])?></a><?php else: ?>—<?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
