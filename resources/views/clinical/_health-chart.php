<?php
// Point plots preserve irregular observation times and do not interpolate
// missing measurements. Scale is observed range, not a clinical threshold.
$points=[];foreach($health['rows'] as $observation)if(isset($observation[$measure]))$points[]=['at'=>$observation['recorded_at'],'value'=>(float)$observation[$measure],'id'=>$observation['id']];
?>
<section class="panel clinical-panel clinical-health-chart">
    <header class="panel-heading"><div><h2><?=e($label)?></h2><p><?=count($points)?> displayed measurements · <?=e($unit)?></p></div></header>
    <?php if(!$points): ?><p class="empty-inline">No measurements recorded for this value in the displayed period.</p>
    <?php else:
        $values=array_column($points,'value');$lo=min($values);$hi=max($values);
        $min=$lo;$max=$hi;if($max===$min){$min-=1;$max+=1;}
        $left=strtotime($health['from']);$right=strtotime($health['through']);
        $x=static fn($at)=>round(50+max(0,min(1,(strtotime($at)-$left)/max(1,$right-$left)))*310,2);
        $y=static fn($v)=>round(17+(1-($v-$min)/($max-$min))*91,2);
        $labels=count($points).' observations, displayed minimum '.$lo.' and maximum '.$hi.' '.$unit.'. Exact observation times and values are in the measurements table.';
    ?>
    <div class="clinical-chart"><svg viewBox="0 0 380 140" role="img" aria-label="<?=e($label.' measurements: '.$labels)?>">
        <?php foreach(array_unique([$max,$min]) as $tick): ?><line class="clinical-chart-grid" x1="50" x2="360" y1="<?=$y($tick)?>" y2="<?=$y($tick)?>"/><text x="44" y="<?=$y($tick)+3?>" text-anchor="end"><?=e((string)round($tick,2))?></text><?php endforeach; ?>
        <?php foreach($points as $pt): ?><circle class="clinical-chart-point" cx="<?=$x($pt['at'])?>" cy="<?=$y($pt['value'])?>" r="3.5"><title><?=e($pt['at'].': '.$pt['value'].' '.$unit)?></title></circle><?php endforeach; ?>
        <text x="50" y="130"><?=e(date('d M',$left))?></text><text x="360" y="130" text-anchor="end"><?=e(date('d M',strtotime($health['through'].' -1 day')))?></text>
    </svg></div><p class="panel-note">Displayed range: <?=e((string)$lo)?> – <?=e((string)$hi)?> <?=e($unit)?>. No interpolation or automatic normal/abnormal labels.</p>
    <?php endif; ?>
</section>
