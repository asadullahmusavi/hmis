<section class="panel clinical-panel">
    <header class="panel-heading"><div><h2><?=icon('staff')?> Staff by department</h2><p>Active employment / all assigned employee records</p></div><a class="button compact" href="/modules/staff">Staff directory</a></header>
    <div class="clinical-coverage-list">
        <?php $shown=0; foreach($staffOverview['departments'] as $dep):$total=(int)$dep['total'];$active=(int)$dep['active_count'];if(!$total)continue;$shown++; ?>
            <a class="clinical-coverage-row" href="/modules/staff?department_id=<?=$dep['id']?>"><span><strong><?=e($dep['name'])?></strong><small><?=$active?> active / <?=$total?> assigned</small></span><progress max="<?=$total?>" value="<?=$active?>" aria-label="<?=e($dep['name'].' active employment')?>"></progress><b class="numeric"><?=$active?> / <?=$total?></b></a>
        <?php endforeach; ?>
        <?php if(!$shown): ?><p class="empty-inline">No assigned employee records.</p><?php endif; ?>
        <?php if($staffOverview['unassigned']): ?><p class="clinical-basis"><?=e($staffOverview['unassigned'])?> staff records have no assigned department.</p><?php endif; ?>
    </div>
    <p class="panel-note">This is employment distribution, not shift coverage or a staffing adequacy assessment.</p>
</section>
