<?php use App\Support\AccountingView as FV; ?>
<div class="notice info">Supplier bills and allocated payments are prepared as journal drafts. Only independently posted vouchers affect the supplier subledger or general ledger. Review purchase orders, goods receipts and actual supplier invoices separately.</div>
<section class="panel finance-panel">
    <header class="finance-panel-heading"><div><h2>Supplier bill register <span class="finance-count"><?=$count?></span></h2><p>Bill references, due dates and posted payment allocation.</p></div><div class="heading-actions"><a class="button" href="/accounting/reports/payables">Ageing paper</a><?php if($canPrepare): ?><a class="button primary" href="/accounting/payables/create"><?=icon('plus')?>Prepare bill</a><?php endif; ?></div></header>
    <form method="get" action="/accounting/payables" class="finance-filter-form finance-table-filter">
        <?php require ROOT.'/resources/views/accounting/_date-filter.php'; ?>
        <div class="field"><label for="ap-status">Voucher status</label><select id="ap-status" name="status"><option value="">All</option><?php foreach(['draft','posted','void'] as $value): ?><option value="<?=$value?>" <?=$status===$value?'selected':''?>><?=e(ucfirst($value))?></option><?php endforeach; ?></select></div><button class="button primary">Apply filters</button>
    </form>
    <div class="table-scroll"><table class="finance-table"><thead><tr>
        <th scope="col">Supplier / reference</th><th scope="col">Bill date</th><th scope="col">Due date</th><th scope="col" class="money-cell">Bill AFN</th><th scope="col" class="money-cell">Posted payments</th><th scope="col" class="money-cell">Posted outstanding</th><th scope="col">Voucher status</th><th scope="col">Document</th>
    </tr></thead><tbody>
    <?php foreach($rows as $row): ?><tr>
        <td><a class="table-link" href="/accounting/payables/<?=$row['id']?>"><?=e($row['supplier_name'])?></a><small class="cell-sub"><?=e($row['document_number'])?></small></td>
        <td><?=e($row['journal_date'])?></td><td><?=e($row['due_date'])?></td><td class="money-cell numeric"><?=e($fmt($row['amount']))?></td>
        <td class="money-cell numeric"><?=e($fmt($row['paid']))?></td><td class="money-cell numeric"><?=$row['status']==='posted'?e($fmt($row['balance'])):'—'?></td><td><?=FV::state($row['status'])?></td><td><a class="button compact record-print" href="/accounting/payables/<?=(int)$row['id']?>?print=1" aria-label="Print supplier bill <?=e($row['document_number'])?>"><?=icon('print')?>Print / PDF</a></td>
    </tr><?php endforeach; ?>
    <?php if(!$rows): ?><tr><td colspan="8" class="empty-cell">No supplier bills match the selected dates and status.</td></tr><?php endif; ?>
    </tbody></table></div>
    <div class="pagination"><span><?=$count?> bills · Page <?=$page?> of <?=max(1,ceil($count/25))?></span><div><?php foreach([-1=>'Previous',1=>'Next'] as $delta=>$label):$next=$page+$delta;if($next<1||$next>max(1,ceil($count/25)))continue; ?><a class="button compact" href="?<?=e(http_build_query(['start'=>$start,'end'=>$end,'status'=>$status,'page'=>$next]))?>"><?=e($label)?></a><?php endforeach; ?></div></div>
</section>
