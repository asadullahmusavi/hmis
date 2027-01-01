<?php
// Decorative placement, real accessible values. Never interpolate invented
// historical bed totals or animate numeric values as though new data arrived.
$comparison=$metric['comparison'];
$values=$comparison['values'];
$minor=!empty($comparison['minor']);
$format=static fn($v)=>$minor?number_format($v/100,2).' AFN':number_format($v);
$description=$comparison['kind']==='distribution'
    ?implode(', ',array_map(static fn($item)=>$item['value'].' '.t($item['label']),$values))
    :t($comparison['label']).': '.implode(', ',array_map(static fn($item)=>$item['label'].' '.$format($item['value']),$values)).'. '.t('Today is partial.');
?>
<div class="metric-comparison" data-metric-comparison="<?=e($comparison['kind'])?>">
    <?php if($comparison['kind']==='distribution'): ?>
        <svg viewBox="0 0 200 72" preserveAspectRatio="xMidYMax meet" role="img" aria-label="<?=e($description)?>" class="metric-distribution">
            <title><?=e($description)?></title>
            <?php $maximum=max(1,max(array_column($values,'value')));foreach($values as $i=>$item):$h=60*$item['value']/$maximum; ?>
                <rect class="metric-bed-bar metric-bed-<?=$i?>" x="<?=10+48*$i?>" y="<?=72-$h?>" width="38" height="<?=e($h)?>" rx="4"/>
            <?php endforeach; ?>
        </svg>
    <?php else:
        $numbers=array_column($values,'value');$maximum=max(1,max($numbers));$points=[];
        foreach($values as $i=>$item)$points[]=sprintf('%.3F,%.3F',4+($i*32),66-58*$item['value']/$maximum);
        $line=implode(' ',$points); ?>
        <svg viewBox="0 0 200 72" preserveAspectRatio="xMidYMax meet" class="metric-sparkline" role="img" aria-label="<?=e($description)?>">
            <title><?=e($description)?></title>
            <polygon class="metric-spark-fill" points="4,72 <?=e($line)?> 196,72"/>
            <polyline class="metric-spark-line" points="<?=e($line)?>" pathLength="100" fill="none" stroke-linejoin="round" stroke-linecap="round"/>
        </svg>
    <?php endif; ?>
    <span class="sr-only"><?=e(t($comparison['label']))?></span>
</div>
