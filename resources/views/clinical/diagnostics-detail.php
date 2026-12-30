<div class="clinical-operations-grid">
<section class="panel clinical-panel">
    <header class="panel-heading"><div><h2><?=icon('chart')?> Orders over time</h2><p>Recorded orders, last seven Kabul calendar days</p></div><strong class="numeric"><?=array_sum(array_column($diagnostics['days'],'count'))?></strong></header>
    <?php $max=max(1,...array_column($diagnostics['days'],'count')); ?>
    <div class="clinical-chart"><svg viewBox="0 0 420 156" role="img" aria-label="<?=e(implode(', ',array_map(static fn($d)=>$d['date'].': '.$d['count'],$diagnostics['days'])))?>">
    <line class="clinical-chart-grid" x1="12" y1="120" x2="408" y2="120"/>
    <?php foreach($diagnostics['days'] as $i=>$day):$height=95*$day['count']/$max;$x=20+$i*56; ?>
        <rect class="clinical-chart-bar" x="<?=$x?>" y="<?=120-$height?>" width="34" height="<?=$height?>" rx="4"><title><?=e($day['date'].': '.$day['count'].' orders')?></title></rect>
        <text x="<?=$x+17?>" y="<?=max(12,114-$height)?>" text-anchor="middle"><?=$day['count']?></text><text x="<?=$x+17?>" y="141" text-anchor="middle"><?=e(date('d M',strtotime($day['date'])))?></text>
    <?php endforeach; ?></svg></div>
    <p class="panel-note">Zero counts mean no recorded orders on the indicated date, not proof of complete reporting.</p>
</section>
<section class="panel clinical-panel"><header class="panel-heading"><div><h2><?=icon('clock')?> Recent diagnostic activity</h2><p>Persisted order and release timestamps</p></div></header>
    <div class="clinical-event-list"><?php foreach($diagnostics['events'] as $event): ?><a href="/modules/<?=e($key)?>/<?=$event['id']?>" class="clinical-event"><span class="clinical-event-dot" aria-hidden="true"></span><span><strong><?=e($event['event_kind'])?> · <?=e($event['title'])?></strong><small><?=e($event['event_at'])?></small></span><?=icon('chevron')?></a><?php endforeach; ?>
    <?php if(!$diagnostics['events']): ?><p class="empty-inline">No recorded diagnostic activity.</p><?php endif; ?></div>
    <p class="panel-note">Collection timing and turnaround targets are not stored; no SLA compliance is inferred.</p>
</section>
</div>
