<?php use App\Support\AccountingView as FV; ?>
<section class="finance-source-metrics">
    <?php foreach($coverage as $sourceType=>$item): ?>
    <a class="panel finance-source-card <?=$type===$sourceType?'selected':''?>" href="?<?=e(http_build_query(['type'=>$sourceType,'start'=>$start,'end'=>$end,'status'=>$status]))?>" <?=$type===$sourceType?'aria-current="true"':''?>>
        <div><strong><?=e($item['label'])?></strong><span class="badge <?=$item['unposted_count']?'amber':'green'?>"><?=$item['unposted_count']?> unposted</span></div>
        <strong class="numeric"><?=e($fmt($item['source_minor']))?> <small>AFN</small></strong>
        <progress max="<?=max(1,$item['document_count'])?>" value="<?=$item['posted_count']?>" aria-label="<?=e($item['label'].' posting coverage')?>"></progress>
        <small><?=$item['posted_count']?> of <?=$item['document_count']?> posted · <?=$item['mismatch_count']?> amount exceptions</small>
    </a>
    <?php endforeach; ?>
</section>
<div class="notice info"><strong>Review before recognition.</strong> Source records do not become accounting revenue or expense until a reviewed voucher is posted. Invoice and payment totals represent different accounting events.</div>
<section class="panel finance-panel">
    <header class="finance-panel-heading"><div><h2>Source register <span class="finance-count"><?=$count?></span></h2><p>Open a document to review evidence, recognition and the related voucher.</p></div><a class="button compact" href="/accounting/reports/source-coverage?<?=e(http_build_query(['start'=>$start,'end'=>$end]))?>">Reconciliation paper</a></header>
    <form method="get" action="/accounting/sources" class="finance-filter-form finance-table-filter">
        <div class="field"><label for="source-type">Register</label><select name="type" id="source-type"><?php foreach(['invoice'=>'Invoices','payment'=>'Patient receipts','expense'=>'Expenses'] as $k=>$v): ?><option value="<?=$k?>" <?=$type===$k?'selected':''?>><?=e($v)?></option><?php endforeach; ?></select></div>
        <?php require ROOT.'/resources/views/accounting/_date-filter.php'; ?>
        <div class="field"><label for="source-status">Posting status</label><select name="status" id="source-status"><?php foreach([''=>'All','unposted'=>'Not posted','posted'=>'Posted'] as $k=>$v): ?><option value="<?=e($k)?>" <?=$status===$k?'selected':''?>><?=e($v)?></option><?php endforeach; ?></select></div>
        <button class="button primary">Apply filters</button>
    </form>
    <div class="table-scroll"><table class="finance-table"><thead><tr><th scope="col">Source document</th><th scope="col">Document date</th><th scope="col" class="money-cell">Amount (AFN)</th><th scope="col">Posting state</th><th scope="col">Voucher</th><th scope="col">Action</th></tr></thead><tbody>
    <?php foreach($rows as $row): ?><tr>
        <td><a class="table-link" href="/accounting/sources/<?=$type?>/<?=$row['id']?>"><?=e($row['label'])?></a></td>
        <td><?=e(substr($row['source_date'],0,10))?></td><td class="money-cell numeric"><?=e($fmt($row['amount_minor']))?></td>
        <td><?=$row['journal_status']?FV::state($row['journal_status']):'<span class="badge amber">Unposted</span>'?></td>
        <td><?php if($row['journal_id']): ?><a class="text-link" href="/accounting/journals/<?=$row['journal_id']?>"><?=e($row['journal_number'])?></a><?php else: ?>—<?php endif; ?></td>
        <td><a class="button compact" href="/accounting/sources/<?=$type?>/<?=$row['id']?>">Review <?=icon('chevron')?></a></td>
    </tr><?php endforeach; ?>
    <?php if(!$rows): ?><tr><td colspan="6" class="empty-cell">No documents match the selected register and posting status.</td></tr><?php endif; ?>
    </tbody></table></div>
    <div class="pagination"><span><?=$count?> records · Page <?=$page?> of <?=max(1,ceil($count/25))?></span><div><?php foreach([-1=>'Previous',1=>'Next'] as $delta=>$label):$next=$page+$delta;if($next<1||$next>max(1,ceil($count/25)))continue; ?><a class="button compact" href="?<?=e(http_build_query(['type'=>$type,'status'=>$status,'start'=>$start,'end'=>$end,'page'=>$next]))?>"><?=e($label)?></a><?php endforeach; ?></div></div>
</section>
