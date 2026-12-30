<?php use App\Support\Auth; $scopeQuery=isset($sectionFilters['patient_id'])?'?'.http_build_query(['patient_id'=>$sectionFilters['patient_id']]):''; ?>
<nav class="clinical-tabs" aria-label="Diagnostics workspaces">
    <?php if(Auth::can('labs.view')): ?><a href="/modules/labs<?=e($scopeQuery)?>" <?=$key==='labs'?'aria-current="page"':''?>><?=icon('lab')?>Laboratory</a><?php endif; ?>
    <?php if(Auth::can('radiology.view')): ?><a href="/modules/radiology<?=e($scopeQuery)?>" <?=$key==='radiology'?'aria-current="page"':''?>><?=icon('scan')?>Radiology</a><?php endif; ?>
</nav>
<section class="clinical-summary-grid" aria-label="Diagnostic workflow totals">
    <?php
    $cards=[
        ['Orders today',$diagnostics['todayOrders'],'lab','day=today','total'],
        ['Awaiting results',$diagnostics['awaiting'],'clock','','on_leave'],
        ['Awaiting release',$diagnostics['review'],'shield','status=resulted','review'],
        ['Released today',$diagnostics['released'],'check','','active'],
    ];
    foreach($cards as [$label,$n,$symbol,$query,$tone]): ?>
        <article class="panel clinical-stat"><span class="clinical-stat-icon tone-<?=$tone?>"><?=icon($symbol)?></span><span><strong class="numeric"><?=number_format($n)?></strong><small><?=e($label)?></small></span><?php if($query!==''): ?><a class="clinical-stat-link" href="/modules/<?=e($key)?>?<?=e($query.($scopeQuery?'&'.substr($scopeQuery,1):''))?>" aria-label="<?=e('View '.$label)?>"><?=icon('chevron')?></a><?php endif; ?></article>
    <?php endforeach; ?>
</section>
<?php if($diagnostics['critical']!==null&&$diagnostics['critical']>0): ?><div class="notice warning clinical-critical-notice"><strong><?=number_format($diagnostics['critical'])?> critical-flagged results awaiting independent release.</strong> Recorded flags require authorized clinical review. <a class="text-link" href="/modules/labs?status=resulted&amp;flag=critical<?=e($scopeQuery?'&'.substr($scopeQuery,1):'')?>">Open review queue</a></div><?php endif; ?>
<p class="clinical-basis"><?=icon('clock')?> Today's counts use Kabul dates. Pending counts include all open records in <?=isset($sectionFilters['patient_id'])?'this patient’s scope':'this diagnostic workspace'?>; other list filters do not change these totals.</p>
