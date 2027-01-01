<?php use App\Support\View; ?>
<div class="table-scroll records-table-region" tabindex="0" role="region" aria-label="Diagnostic orders">
<table class="clinical-diagnostic-table register-data-table" data-register-module="<?=e($key)?>"><thead><tr><th scope="col"><?=$key==='labs'?'Test':'Imaging study'?></th><th scope="col">Patient</th><th scope="col"><?=$key==='labs'?'Specimen':'Modality'?></th><th scope="col">Priority</th><?php if($key==='labs'): ?><th scope="col">Recorded flag</th><?php endif; ?><th scope="col">Status</th><th scope="col">Ordered at</th><th scope="col" class="register-action-column">Actions</th></tr></thead>
<tbody><?php foreach($rows as $record): ?><tr>
<td data-cell-kind="text"><a class="table-link register-name" href="/modules/<?=e($key)?>/<?=$record['id']?>"><?=e($record[$key==='labs'?'test_name':'study'])?></a><small class="clinical-cell-sub">#<?=$record['id']?></small></td>
<td data-cell-kind="identity"><div class="register-identity"><span class="register-avatar" aria-hidden="true"><?=e(initial($record['patient_name']))?></span><div class="register-identity-copy"><strong class="register-name" dir="auto"><?=e($record['patient_name'])?></strong><small class="record-code" dir="ltr"><?=e($record['patient_mrn'])?></small></div></div></td>
<td data-cell-kind="short"><?=e($record[$key==='labs'?'specimen':'modality'])?></td>
<td data-cell-kind="status"><?=badge($record['priority'])?></td>
<?php if($key==='labs'): ?><td data-cell-kind="status"><?=($record['result_flag']??null)?badge($record['result_flag']):'<span class="muted">Not recorded</span>'?></td><?php endif; ?>
<td data-cell-kind="status"><?=badge($record['status'])?></td><td data-cell-kind="date"><?=View::display('created_at',$record['created_at'])?></td><td class="register-action-column"><?php
$actionRecord=$record;$actionModule=$key;$actionQuick=null;$actionPrint=$key==='labs'?'lab':'imaging';$actionMode='table';$actionOpenLabel='Review';
require ROOT.'/resources/views/partials/register-row-actions.php';
?></td>
</tr><?php endforeach; ?></tbody></table></div>
