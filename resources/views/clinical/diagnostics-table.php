<?php use App\Support\View; ?>
<div class="table-scroll records-table-region" tabindex="0" role="region" aria-label="Diagnostic orders">
<table class="clinical-diagnostic-table"><thead><tr><th scope="col"><?=$key==='labs'?'Test':'Imaging study'?></th><th scope="col">Patient</th><th scope="col"><?=$key==='labs'?'Specimen':'Modality'?></th><th scope="col">Priority</th><?php if($key==='labs'): ?><th scope="col">Recorded flag</th><?php endif; ?><th scope="col">Status</th><th scope="col">Ordered at</th><th scope="col" class="register-action-column">Actions</th></tr></thead>
<tbody><?php foreach($rows as $record): ?><tr>
<td><a class="table-link" href="/modules/<?=e($key)?>/<?=$record['id']?>"><?=e($record[$key==='labs'?'test_name':'study'])?></a><small class="clinical-cell-sub">#<?=$record['id']?></small></td>
<td><strong dir="auto"><?=e($record['patient_name'])?></strong><small class="clinical-cell-sub record-code" dir="ltr"><?=e($record['patient_mrn'])?></small></td>
<td><?=e($record[$key==='labs'?'specimen':'modality'])?></td>
<td><?=badge($record['priority'])?></td>
<?php if($key==='labs'): ?><td><?=($record['result_flag']??null)?badge($record['result_flag']):'<span class="muted">Not recorded</span>'?></td><?php endif; ?>
<td><?=badge($record['status'])?></td><td><?=View::display('created_at',$record['created_at'])?></td><td class="register-action-column"><div class="record-actions"><a class="button compact" href="/modules/<?=e($key)?>/<?=$record['id']?>">Review <?=icon('chevron')?></a><a class="button compact record-print" href="/printing/document/<?=$key==='labs'?'lab':'imaging'?>/<?=(int)$record['id']?>" aria-label="<?=e(t('Print / PDF').' #'.$record['id'])?>"><?=icon('print')?><?=e(t('Print / PDF'))?></a></div></td>
</tr><?php endforeach; ?></tbody></table></div>
