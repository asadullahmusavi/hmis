<section class="clinical-summary-grid" aria-label="Staff employment summary">
    <?php foreach([['Total staff',$staffOverview['total'],'staff',''],['Active employment',$staffOverview['counts']['active'],'check','active'],['On leave',$staffOverview['counts']['on_leave'],'clock','on_leave'],['Inactive',$staffOverview['counts']['inactive'],'file','inactive']] as [$label,$n,$symbol,$state]): ?>
        <a class="panel clinical-stat" href="/modules/staff?<?=e(http_build_query(['view'=>$view,'status'=>$state]))?>"><span class="clinical-stat-icon tone-<?=e($state?:'total')?>"><?=icon($symbol)?></span><span><strong class="numeric"><?=number_format($n)?></strong><small><?=e($label)?></small></span><?=icon('chevron')?></a>
    <?php endforeach; ?>
</section>
<p class="clinical-basis"><?=icon('shield')?> Employment status is not real-time duty attendance. Staff totals cover the full directory.</p>
