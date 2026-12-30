<?php use App\Support\{AccountingView as FV,AccountingInput as FI}; ?>
<section class="panel finance-panel">
    <header class="finance-panel-heading"><div><h2>Journal register <span class="finance-count"><?=$count?></span></h2><p>Posted vouchers are immutable. Drafts require independent review.</p></div><?php if($canPrepare): ?><a class="button primary" href="/accounting/journals/create"><?=icon('plus')?>Prepare journal</a><?php endif; ?></header>
    <form class="finance-filter-form finance-table-filter" method="get" action="/accounting/journals">
        <?php require ROOT.'/resources/views/accounting/_date-filter.php'; ?>
        <div class="field"><label for="journal-search">Voucher, reference or description</label><input id="journal-search" name="q" value="<?=e($q)?>" maxlength="100" type="search"></div>
        <div class="field"><label for="journal-status">Status</label><select id="journal-status" name="status"><option value="">All statuses</option><?php foreach(['draft','posted','void'] as $value): ?><option value="<?=e($value)?>" <?=$status===$value?'selected':''?>><?=e(ucfirst($value))?></option><?php endforeach; ?></select></div><button class="button primary">Apply filters</button>
    </form>
    <div class="table-scroll"><table class="finance-table"><thead><tr><th scope="col">Voucher number</th><th scope="col">Posting date</th><th scope="col">Description</th><th scope="col">Preparer</th><th scope="col">Type</th><th scope="col" class="money-cell">Debit total (AFN)</th><th scope="col">Status</th><th scope="col">Document</th></tr></thead><tbody>
        <?php foreach($rows as $row): ?><tr><td><a class="table-link" href="/accounting/journals/<?=$row['id']?>"><?=e($row['number'])?></a></td><td><?=e($row['journal_date'])?></td><td><?=e($row['description'])?></td><td><?=e($row['prepared_name'])?></td><td><?=e(ucfirst($row['kind']))?></td><td class="money-cell numeric"><?=e($fmt($row['amount']))?></td><td><?=FV::state($row['status'])?></td><td><a class="button compact record-print" href="/accounting/journals/<?=(int)$row['id']?>?print=1" aria-label="Print voucher <?=e($row['number'])?>"><?=icon('print')?>Print / PDF</a></td></tr><?php endforeach; ?>
        <?php if(!$rows): ?><tr><td colspan="8" class="empty-cell">No journals match the selected dates and status.</td></tr><?php endif; ?>
    </tbody></table></div>
    <div class="pagination"><span><?=$count?> records · Page <?=$page?> of <?=max(1,ceil($count/25))?></span><div><?php foreach([-1=>'Previous',1=>'Next'] as $delta=>$label):$next=$page+$delta;if($next<1||$next>max(1,ceil($count/25)))continue;?><a class="button compact" href="?<?=e(http_build_query(['start'=>$start,'end'=>$end,'status'=>$status,'q'=>$q,'page'=>$next]))?>"><?=e($label)?></a><?php endforeach; ?></div></div>
</section>
