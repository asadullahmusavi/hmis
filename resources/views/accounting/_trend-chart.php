<?php
// Scale only the graphic; exact minor-unit amounts remain in the working table.
$values=[0];
foreach($trend as $m){$values[]=$m['income'];$values[]=$m['expense'];$values[]=$m['income']-$m['expense'];}
$low=min($values);$high=max($values);
if($high===$low)$high=100;
$y=static fn($v):float=>round(24+($high-$v)/($high-$low)*176,2);
$zero=$y(0);
$centres=[];$points=[];$i=0;
foreach($trend as $month=>$m){$centres[$month]=134+$i++*110;$points[]=$centres[$month].','.$y($m['income']-$m['expense']);}
$axis=static fn($v):string=>number_format($v/100,2);
?>
<div class="finance-trend-legend" aria-hidden="true"><span><i class="legend-income"></i>Income</span><span><i class="legend-expense"></i>Expenses</span><span><i class="legend-result"></i>Profit / loss</span></div>
<div class="finance-chart-scroll" tabindex="0" role="region" aria-label="Six-month signed financial chart">
    <svg class="finance-trend-chart" viewBox="0 0 800 236" role="img" aria-labelledby="trend-title trend-desc">
        <title id="trend-title">Posted income, expenses and profit or loss in AFN</title>
        <desc id="trend-desc">Six calendar months through <?=e($end)?>. Values above zero are positive and values below zero are negative. Exact amounts are in the monthly figures table.</desc>
        <?php foreach(array_unique([$high,0,$low]) as $tick): ?>
            <line class="<?=$tick===0?'chart-zero':'chart-grid'?>" x1="94" y1="<?=$y($tick)?>" x2="784" y2="<?=$y($tick)?>"/>
            <text x="86" y="<?=$y($tick)+4?>" text-anchor="end" class="chart-axis"><?=e($axis($tick))?></text>
        <?php endforeach; ?>
        <?php foreach($trend as $month=>$m):$x=$centres[$month]; ?>
            <?php foreach([['income',-25],['expense',1]] as [$series,$offset]):$value=$m[$series];$barY=$y($value); ?>
                <rect class="chart-<?=$series?>" x="<?=$x+$offset?>" y="<?=min($barY,$zero)?>" width="24" height="<?=abs($barY-$zero)?>"><title><?=e($month.' '.ucfirst($series).': '.$fmt($value).' AFN')?></title></rect>
            <?php endforeach; ?>
            <text x="<?=$x?>" y="224" text-anchor="middle" class="chart-month"><?=e($month)?></text>
        <?php endforeach; ?>
        <polyline class="chart-result-line" points="<?=e(implode(' ',$points))?>"/>
        <?php foreach($trend as $month=>$m): ?>
            <circle class="chart-result-point" cx="<?=$centres[$month]?>" cy="<?=$y($m['income']-$m['expense'])?>" r="4"><title><?=e($month.' result: '.$fmt($m['income']-$m['expense']).' AFN; '.$m['count'].' posted vouchers')?></title></circle>
        <?php endforeach; ?>
    </svg>
</div>
