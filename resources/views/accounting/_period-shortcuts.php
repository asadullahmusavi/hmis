<?php
// Server/Kabul calendar; retain selected ledger account on report shortcuts.
$today=new DateTimeImmutable('today');
$month=$today->modify('first day of this month');
$prior=$month->modify('-1 month');
$presets=[
    'This month'=>[$month->format('Y-m-d'),$today->format('Y-m-d')],
    'Last month'=>[$prior->format('Y-m-d'),$month->modify('-1 day')->format('Y-m-d')],
    'Last 30 days'=>[$today->modify('-29 days')->format('Y-m-d'),$today->format('Y-m-d')],
    'Year to date'=>[$today->format('Y-01-01'),$today->format('Y-m-d')],
];
?>
<div class="finance-period-shortcuts no-print" aria-label="Reporting period shortcuts">
    <span>Quick periods</span>
    <?php foreach($presets as $caption=>[$from,$through]): ?>
        <a href="?<?=e(http_build_query(array_merge($periodParams??[],['start'=>$from,'end'=>$through])))?>" <?=$start===$from&&$end===$through?'aria-current="true"':''?>><?=e($caption)?></a>
    <?php endforeach; ?>
</div>
