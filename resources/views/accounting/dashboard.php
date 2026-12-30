<?php use App\Support\{AccountingView as FV,AccountingInput as FI}; ?>
<?php $performance=$summary['performance']; ?>
<section class="panel finance-filter-panel">
    <div><h2>Reporting snapshot</h2><p>Only posted journal entries affect the balances below.</p></div>
    <form method="get" action="/accounting" class="finance-filter-form">
        <?php require ROOT.'/resources/views/accounting/_date-filter.php'; ?>
        <button class="button primary">Apply period</button>
    </form>
</section>
<?php if(!$summary['first_posting']): ?>
    <div class="notice warning"><strong>No posted ledger records yet.</strong> Operational invoices and receipts are not automatically recognized. Configure periods, opening balances and reviewed source postings before relying on financial reports.</div>
<?php else: ?>
    <div class="finance-snapshot-label"><?=icon('clock')?> Ledger postings available from <?=e($summary['first_posting'])?> through <?=e($summary['last_posting'])?>. Report range: <?=e($start)?> to <?=e($end)?>.</div>
<?php endif; ?>

<section class="finance-metrics" aria-label="Financial summary">
    <?php foreach([
        ['Operating income',$performance['operating_income'],'wallet','profit-loss','Period income'],
        ['Operating expenses',$performance['operating_expense'],'box','profit-loss','Period expense'],
        ['Profit / (loss)',$performance['profit'],'chart','profit-loss','Posted period result'],
        ['Cash & bank',$summary['cash'],'wallet','cash-flow','Closing cash balance'],
        ['Patient receivables',$summary['ar'],'patients','receivables','Ledger control balance'],
        ['Supplier payables',$summary['ap'],'file','financial-position','Ledger control balance']
    ] as [$label,$amount,$symbol,$report,$detail]): ?>
        <article class="panel finance-metric"><div class="finance-metric-top"><span><?=icon($symbol)?><?=e($label)?></span><a class="small-link" href="/accounting/reports/<?=e($report)?>?<?=e(http_build_query(['start'=>$start,'end'=>$end]))?>">View <?=icon('chevron')?></a></div><strong class="finance-amount numeric <?=$amount<0?'negative':''?>"><?=e($fmt($amount))?> <small>AFN</small></strong><span class="muted"><?=e($detail)?></span></article>
    <?php endforeach; ?>
</section>

<div class="finance-shortcuts">
    <a class="panel finance-shortcut" href="/accounting/review"><span class="icon-tile soft"><?=icon('check')?></span><span><strong>Approval inbox</strong><small>Review journals, budgets and reconciliations</small></span><?=icon('chevron')?></a>
    <a class="panel finance-shortcut" href="/accounting/close"><span class="icon-tile soft"><?=icon('shield')?></span><span><strong>Period close readiness</strong><small>Live blocking checks, not a static checklist</small></span><?=icon('chevron')?></a>
</div>
<section class="panel finance-panel"><header class="finance-panel-heading"><div><h2>Six-month financial trend</h2><p>All posted income and expenses · Last month runs through <?=e($end)?>. This context chart is independent of the snapshot start date.</p></div><a class="button compact" href="/accounting/reports/profit-loss?<?=e(http_build_query(['start'=>$start,'end'=>$end]))?>">Detailed performance</a></header>
<?php $scale=max(1,...array_values(array_map(static fn($m)=>max(abs($m['income']),abs($m['expense'])),$trend))); ?>
<div class="table-scroll"><table class="finance-table trend-table"><thead><tr><th scope="col">Month</th><th scope="col">Income / expense scale</th><th scope="col" class="money-cell">Net income AFN</th><th scope="col" class="money-cell">Expenses AFN</th><th scope="col" class="money-cell">Profit / (loss) AFN</th><th scope="col" class="money-cell">Cash movement AFN</th><th scope="col">Postings</th></tr></thead><tbody><?php foreach($trend as$month=>$m):?><tr><th scope="row"><?=e($month)?></th><td class="trend-bars"><label>Income<progress max="10000" value="<?=(int)round(abs($m['income'])/$scale*10000)?>" aria-label="<?=e($month.' income magnitude')?>"></progress></label><label>Expense<progress max="10000" value="<?=(int)round(abs($m['expense'])/$scale*10000)?>" aria-label="<?=e($month.' expense magnitude')?>"></progress></label></td><td class="money-cell numeric"><?=e($fmt($m['income']))?></td><td class="money-cell numeric"><?=e($fmt($m['expense']))?></td><td class="money-cell numeric <?=$m['income']-$m['expense']<0?'negative':''?>"><?=e($fmt($m['income']-$m['expense']))?></td><td class="money-cell numeric"><?=e($fmt($m['cash']))?></td><td><?=$m['count']?></td></tr><?php endforeach;?></tbody></table></div><p class="finance-panel-note">Bars show absolute magnitude; signed values remain visible in the table. Zero postings can mean incomplete data. Cash movement is not profit.</p></section>
<div class="finance-main-grid">
    <section class="panel finance-panel">
        <header class="finance-panel-heading"><div><h2>Posting control</h2><p>Source documents and approved journal coverage</p></div><a class="button compact" href="/accounting/reports/source-coverage?<?=e(http_build_query(['start'=>$start,'end'=>$end]))?>">Reconcile</a></header>
        <div class="finance-coverage">
            <?php foreach($summary['summary'] as $type=>$item): ?>
                <a class="coverage-row" href="/accounting/sources?<?=e(http_build_query(['type'=>$type,'start'=>$start,'end'=>$end,'status'=>'unposted']))?>">
                    <div><strong><?=e($item['label'])?></strong><small><?=$item['posted_count']?> of <?=$item['document_count']?> posted</small></div>
                    <progress value="<?=$item['posted_count']?>" max="<?=max(1,$item['document_count'])?>" aria-label="<?=e($item['label'].' posting coverage')?>"></progress>
                    <span class="<?=$item['unposted_count']?'coverage-warning':''?>"><?=$item['unposted_count']?> outstanding</span><?=icon('chevron')?>
                </a>
            <?php endforeach; ?>
        </div>
        <p class="finance-panel-note">Source registers are separate. An invoice and its receipt must not be added together as revenue.</p>
    </section>
    <section class="panel finance-panel">
        <header class="finance-panel-heading"><div><h2>Control work queues</h2><p>Resolve items before period close.</p></div><?=icon('shield')?></header>
        <div class="finance-task-list">
            <?php foreach($summary['controls'] as $control): ?><a class="finance-task" href="<?=e($control['url'])?>"><span><?=e($control['label'])?></span><b class="numeric"><?=$control['count']?></b><?=icon('chevron')?></a><?php endforeach; ?>
        </div>
    </section>
</div>

<section class="panel finance-panel">
    <header class="finance-panel-heading"><div><h2>Recent journal vouchers</h2><p>Drafts and posted entries remain visible in the audit trail.</p></div><a class="button compact" href="/accounting/journals">All journals</a></header>
    <div class="table-scroll"><table class="finance-table"><thead><tr><th scope="col">Voucher</th><th scope="col">Date</th><th scope="col">Description</th><th scope="col">Type</th><th scope="col">Status</th></tr></thead><tbody>
        <?php foreach($summary['recent'] as $row): ?><tr><td><a class="table-link" href="/accounting/journals/<?=$row['id']?>"><?=e($row['number'])?></a></td><td><?=e($row['journal_date'])?></td><td><?=e($row['description'])?></td><td><?=e(ucfirst($row['kind']))?></td><td><?=FV::state($row['status'])?></td></tr><?php endforeach; ?>
        <?php if(!$summary['recent']): ?><tr><td colspan="5" class="empty-cell">No vouchers prepared yet.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<div class="finance-shortcuts">
    <?php foreach([['/accounting/reports/trial-balance','Trial balance','Check ledger equality'],['/accounting/reports/financial-position','Financial position','Review assets and obligations'],['/accounting/reports/cash-flow','Cash flows','Reconcile cash movements'],['/accounting/reconciliations','Bank reconciliation','Prepare an external-balance check']] as [$url,$name,$detail]): ?>
        <a class="panel finance-shortcut" href="<?=e($url)?>"><span class="icon-tile soft"><?=icon('file')?></span><span><strong><?=e($name)?></strong><small><?=e($detail)?></small></span><?=icon('chevron')?></a>
    <?php endforeach; ?>
</div>
