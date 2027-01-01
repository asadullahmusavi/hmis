<?php use App\Services\TrashService; ?>
<section class="page-heading"><div><div class="eyebrow">System</div><h1><?=e(t('Trash'))?></h1><p>Manage recoverable records and review deletion history.</p></div><a class="button" href="/audit"><?=icon('shield')?>Audit trail</a></section>
<?php if(!$ready): ?>
<section class="panel"><div class="panel-heading"><h2>Trash setup required</h2></div><div class="panel-body"><p>Run the reviewed CLI migration after backing up your local database. No active records will be removed by installation.</p><p><code>php scripts/upgrade-trash.php</code></p></div></section>
<?php else: ?>
<div class="notice info"><strong>Recovery policy.</strong> Unused medicines, suppliers, services and eligible erroneous patient registrations may be restored at any time while in Trash. Permanent deletion is allowed only after <?=TrashService::RETAIN_DAYS?> days and requires administrator password verification. Nothing is purged automatically. The administrator can also recover linked patient records moved through Force delete; those records cannot be permanently purged here. Financial, stock, employee and user history is protected. Patient purge additionally requires retention and legal-hold review.</div>
<nav class="view-switch" aria-label="Trash status">
<?php foreach(['trashed'=>'In Trash','restored'=>'Restored history','purged'=>'Permanently deleted'] as $key=>$label): ?>
<a href="/trash?<?=e(http_build_query(['state'=>$key,'module'=>$module,'record'=>$record]))?>" <?=$state===$key?'aria-current="true"':''?>><?=e(t($label))?></a>
<?php endforeach; ?>
</nav>
<section class="panel records-panel">
<div class="records-panel-heading"><div><h2><?=e(t('Records'))?> <span class="inline-count numeric"><?=number_format($count)?></span></h2><p>Page <?=$page?> of <?=$pages?></p></div></div>
<div class="list-toolbar"><form class="search-form" method="get" action="/trash"><input type="hidden" name="state" value="<?=e($state)?>">
<div class="filter-field"><label for="trash-module">Module</label><select id="trash-module" name="module"><option value="">All modules</option><?php foreach(TrashService::MODULES as $key=>$definition): if(($key==='patients'&&!\App\Services\PatientRegistry::ready())||($key==='patients_linked'&&!\App\Services\PatientRecovery::available()))continue; ?><option value="<?=e($key)?>" <?=$module===$key?'selected':''?>><?=e(t($definition['label']))?></option><?php endforeach; ?></select></div>
<div class="filter-field"><label for="trash-record">Original record ID</label><input id="trash-record" name="record" inputmode="numeric" pattern="[0-9]{1,18}" value="<?=e($record)?>"></div>
<button class="button primary" type="submit">Apply filters</button><a class="button" href="/trash?state=<?=e($state)?>">Clear</a></form></div>
<?php if(!$rows): ?><div class="empty-state"><span class="icon-tile soft"><?=icon('file')?></span><h3>No matching records</h3><p>There are no entries in this view.</p></div>
<?php else: ?><div class="table-scroll" role="region" aria-label="Trash records" tabindex="0"><table><thead><tr><th scope="col">Record</th><th scope="col">Module</th><th scope="col">Moved by</th><th scope="col">Moved at</th><th scope="col"><?=$state==='trashed'?'Recovery protection':'Resolved at'?></th><th scope="col"><?=$state==='trashed'?'Reason':'Decision history'?></th><th scope="col">Actions</th></tr></thead><tbody>
<?php foreach($rows as $entry): ?><tr>
<td><strong><?=e($entry['label'])?></strong><br><small class="muted">#<?=e($entry['record_id'])?><?php if(isset($entry['mrn'])): ?> · <?=e($entry['mrn'])?><?php endif; ?> · Trash #<?=e($entry['id'])?></small></td>
<td><?=e(t(TrashService::MODULES[$entry['module_key']]['label']))?></td><td><?=e($entry['deleted_name'])?></td><td dir="ltr"><?=e($entry['deleted_at'])?></td><td dir="ltr"><?=e($state==='trashed'?($entry['module_key']==='patients_linked'?'No automatic expiry':$entry['retain_until']):$entry['closed_at'])?></td>
<td><?php if($state==='trashed'): ?><?=e($entry['reason'])?><?php else: ?><strong><?=e($entry['closed_name'])?></strong><br><small>Moved: <?=e($entry['reason'])?></small><br><small>Resolved: <?=e($entry['closed_reason'])?></small><?php endif; ?></td><td><div class="record-actions">
<?php if($state==='trashed'&&$entry['readable']): ?><a class="button compact primary" href="/trash/<?=$entry['id']?>/restore">Restore</a>
<?php if($entry['module_key']==='patients_linked'): ?><small class="muted">Recoverable · no permanent purge</small><?php elseif($entry['retain_until']<=now()): ?><a class="button compact danger-outline" href="/trash/<?=$entry['id']?>/purge">Permanent delete</a><?php else: ?><small class="muted">Recovery protected</small><?php endif; ?>
<?php elseif($state==='trashed'): ?><strong>Archive unreadable — preserve for review</strong>
<?php else: ?><span class="badge <?=$state==='restored'?'green':'amber'?>"><?=e(ucfirst($state))?></span><?php endif; ?>
</div></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<nav class="pagination" aria-label="Trash pages"><span><?=number_format($count)?> entries</span><div><?php if($page>1): ?><a class="button compact" href="/trash?<?=e(http_build_query(['state'=>$state,'module'=>$module,'record'=>$record,'page'=>$page-1]))?>">Previous</a><?php endif; ?><?php if($page<$pages): ?><a class="button compact" href="/trash?<?=e(http_build_query(['state'=>$state,'module'=>$module,'record'=>$record,'page'=>$page+1]))?>">Next</a><?php endif; ?></div></nav>
</section>
<?php endif; ?>
