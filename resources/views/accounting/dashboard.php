<?php use App\Support\{AccountingView as FV,AccountingInput as FI}; ?>
<?php $performance=$summary['performance'];$periodQuery=http_build_query(['start'=>$start,'end'=>$end]); ?>
<nav class="workspace-jump-nav" aria-label="Finance overview sections">
    <?php foreach(['finance-period'=>'Reporting period','finance-performance'=>'Performance','finance-position'=>'Financial position','finance-trend'=>'Six-month trend','finance-coverage'=>'Source coverage','finance-recent'=>'Recent vouchers']as$target=>$label): ?><a href="#<?=e($target)?>"><?=e($label)?></a><?php endforeach; ?>
</nav>
<section class="panel finance-filter-panel finance-overview-filter" id="finance-period">
    <div><span class="finance-eyebrow">REPORTING PERIOD</span><h2><?=e(date('d M Y',strtotime($start)))?> – <?=e(date('d M Y',strtotime($end)))?></h2><p>Balances and movements from posted ledger entries only.</p></div>
    <form method="get" action="/accounting" class="finance-filter-form">
        <?php require ROOT.'/resources/views/accounting/_date-filter.php'; ?>
        <button class="button primary">Apply period</button>
        <a class="button" href="/accounting/reports/profit-loss?<?=e($periodQuery.'&print=1')?>"><?=icon('print')?>Print performance</a>
    </form>
    <?php $periodParams=[];require ROOT.'/resources/views/accounting/_period-shortcuts.php'; ?>
</section>
<?php if(!$summary['first_posting']): ?>
<section class="panel finance-onboarding">
    <div><span class="finance-eyebrow">GETTING STARTED</span><h2>Prepare your ledger for reporting</h2><p>No posted vouchers yet. Zero balances do not mean the hospital has no financial activity. Operational invoices and receipts are not automatically posted.</p></div>
    <div class="finance-onboarding-steps">
        <a href="/accounting/accounts"><span>1</span><div><strong>Review accounts</strong><small>Confirm the chart of accounts.</small></div><?=icon('chevron')?></a>
        <a href="/accounting/periods"><span>2</span><div><strong>Accounting periods</strong><small>Check the accounting calendar.</small></div><?=icon('chevron')?></a>
        <a href="<?=$canPrepare?'/accounting/journals/create':'/accounting/journals'?>"><span>3</span><div><strong>Opening balances</strong><small>Review supported journal vouchers.</small></div><?=icon('chevron')?></a>
        <a href="/accounting/sources"><span>4</span><div><strong>Source review</strong><small>Reconcile and prepare source records.</small></div><?=icon('chevron')?></a>
    </div>
    <p class="finance-panel-note">Opening entries and source posting require a reviewed cutover and independent approval.</p>
</section>
<?php else: ?>
    <div class="finance-snapshot-label"><?=icon('clock')?> Ledger postings available from <?=e($summary['first_posting'])?> through <?=e($summary['last_posting'])?>. Completeness depends on reviewed opening balances and source coverage.</div>
<?php endif; ?>
<?php foreach([
    ['finance-performance','Period performance','Income and expenses for the selected interval',[
        ['Operating income',$performance['operating_income'],'wallet','profit-loss','Operating income · period','income'],
        ['Operating expenses',$performance['operating_expense'],'box','profit-loss','Operating expenses · period','expense'],
        ['Profit / (loss)',$performance['profit'],'chart','profit-loss','Overall posted result · period','result'],
    ]],
    ['finance-position','Financial position','Balances as of the selected through date',[
        ['Cash & bank',$summary['cash'],'wallet','cash-flow','Closing cash balance','cash'],
        ['Patient receivables',$summary['ar'],'patients','receivables','Ledger control balance','receivable'],
        ['Supplier payables',$summary['ap'],'file','payables','Ledger control balance','payable'],
    ]]
] as [$sectionId,$heading,$subheading,$metrics]): ?>
<section class="finance-metric-section" id="<?=e($sectionId)?>" aria-label="<?=e($heading)?>">
    <div class="finance-section-label"><h2><?=e($heading)?></h2><p><?=e($subheading)?></p></div>
    <div class="finance-metrics">
        <?php foreach($metrics as [$label,$amount,$symbol,$report,$detail,$tone]): ?>
        <a class="panel finance-metric finance-metric-link" data-finance-tone="<?=e($tone)?>" href="/accounting/reports/<?=e($report)?>?<?=e($periodQuery)?>">
            <div class="finance-metric-top"><span><?=icon($symbol)?><?=e($label)?></span><?=icon('chevron')?></div>
            <strong class="finance-amount numeric <?=$amount<0?'negative':''?>"><?=e($fmt($amount))?> <small>AFN</small></strong>
            <span class="muted"><?=e($detail)?></span>
        </a>
        <?php endforeach; ?>
    </div>
</section>
<?php endforeach; ?>
<div class="finance-shortcuts">
    <a class="panel finance-shortcut" href="/accounting/review?scope=all"><span class="icon-tile soft"><?=icon('check')?></span><span><strong>Approval inbox</strong><small><?=array_sum(array_column(array_filter($summary['controls'],static fn($c)=>in_array($c['url'],['/accounting/journals?status=draft','/accounting/budgets','/accounting/reconciliations'],true)),'count'))?> pending across journals, budgets and reconciliations</small></span><?=icon('chevron')?></a>
    <a class="panel finance-shortcut" href="/accounting/close"><span class="icon-tile soft"><?=icon('shield')?></span><span><strong>Period close readiness</strong><small>Live blocking checks, not a static checklist</small></span><?=icon('chevron')?></a>
</div>
<section class="panel finance-panel finance-trend-panel" id="finance-trend">
    <header class="finance-panel-heading"><div><h2>Financial performance trend</h2><p>Six calendar months through <?=e($end)?> · All posted income and expenses · AFN</p></div><a class="button compact" href="/accounting/reports/profit-loss?<?=e($periodQuery)?>">Detailed performance</a></header>
    <?php if(array_sum(array_column($trend,'count'))>0): ?>
        <?php require ROOT.'/resources/views/accounting/_trend-chart.php'; ?>
    <?php else: ?>
        <div class="finance-chart-empty"><span class="icon-tile soft"><?=icon('chart')?></span><h3>No posted activity in these six months</h3><p>Review source documents and vouchers to populate actual results.</p><a class="button compact" href="/accounting/sources">Review source documents</a></div>
    <?php endif; ?>
    <details class="finance-monthly-details">
        <summary><span>Monthly figures <small>Income, expenses, result, cash and posting counts</small></span><?=icon('chevron')?></summary>
        <div class="table-scroll"><table class="finance-table trend-table">
            <thead><tr><th scope="col">Month</th><th scope="col" class="money-cell">Net income AFN</th><th scope="col" class="money-cell">Expenses AFN</th><th scope="col" class="money-cell">Profit / (loss) AFN</th><th scope="col" class="money-cell">Cash movement AFN</th><th scope="col">Postings</th></tr></thead>
            <tbody><?php foreach($trend as $month=>$m): ?><tr><th scope="row"><?=e($month)?></th><td class="money-cell numeric"><?=e($fmt($m['income']))?></td><td class="money-cell numeric"><?=e($fmt($m['expense']))?></td><td class="money-cell numeric <?=$m['income']-$m['expense']<0?'negative':''?>"><?=e($fmt($m['income']-$m['expense']))?></td><td class="money-cell numeric"><?=e($fmt($m['cash']))?></td><td><?=$m['count']?></td></tr><?php endforeach; ?></tbody>
        </table></div>
    </details>
    <p class="finance-panel-note">The chart is independent of the snapshot start date. Zero postings may indicate missing records; cash movement is not profit.</p>
</section>
<div class="finance-main-grid" id="finance-coverage">
    <section class="panel finance-panel">
        <header class="finance-panel-heading"><div><h2>Source posting coverage</h2><p><?=array_sum(array_column($summary['summary'],'unposted_count'))?> outstanding documents in the selected period</p></div><a class="button compact" href="/accounting/reports/source-coverage?<?=e(http_build_query(['start'=>$start,'end'=>$end]))?>">Reconcile</a></header>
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
            <?php foreach($summary['controls'] as $control): ?><a class="finance-task" href="<?=e($control['url']==='/accounting/sources'?$control['url'].'?status=unposted&'.$periodQuery:$control['url'])?>"><span><?=e($control['label'])?></span><b class="numeric"><?=$control['count']?></b><?=icon('chevron')?></a><?php endforeach; ?>
        </div>
    </section>
</div>

<section class="panel finance-panel" id="finance-recent">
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
