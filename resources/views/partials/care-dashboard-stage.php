<?php
use App\Support\Auth;
// Use the existing permission-scoped dashboard data. This illustration is
// generic, not a selected patient, diagnostic scan or clinical monitoring.
?>
<section class="care-anatomy" aria-labelledby="care-center-title">
    <div class="care-anatomy-heading"><span class="care-kicker"><?=e(t('Patient care'))?></span><h2 id="care-center-title"><?=e(t('Clinical workspace'))?></h2></div>
    <div class="care-anatomy-art"><img src="/assets/care-anatomy.svg" width="480" height="620" alt="" aria-hidden="true">
        <?php if(Auth::can('patients.view')): ?><a class="care-float care-float-start" href="/modules/patients"><?=icon('patients')?><span><?=e(t('Patient records'))?><small><?=e(t('Open'))?></small></span></a><?php endif; ?>
        <?php if(Auth::can('vitals.view')): ?><a class="care-float care-float-end" href="/modules/vitals"><?=icon('heart')?><span><?=e(t('Vital signs'))?><small><?=e(t('Open'))?></small></span></a><?php endif; ?>
    </div>
    <p class="care-art-note"><?=e(t('Illustration only · Not patient imaging'))?></p>
    <div class="care-organ-nav">
        <?php foreach([['encounters','heart','Clinical encounters'],['labs','lab','Laboratory'],['radiology','scan','Radiology'],['prescriptions','pill','Pharmacy']] as [$module,$symbol,$label]): if(!Auth::can($module.'.view'))continue; ?>
        <a href="/modules/<?=e($module)?>"><?=icon($symbol)?><span><?=e(t($label))?></span></a>
        <?php endforeach; ?>
    </div>
</section>
<aside class="care-consultations" aria-labelledby="care-consult-title">
    <div class="workspace-section-heading"><h2 id="care-consult-title"><?=e(t('Care team'))?></h2><?php if(Auth::can('staff.view')): ?><a class="text-link" href="/modules/staff"><?=e(t('View all'))?> <?=icon('arrow')?></a><?php endif; ?></div>
    <?php if($appointments!==null): ?>
    <p class="care-subtle"><?=e(t('Today’s scheduled consultations'))?> · <?=e(date('d M'))?></p>
    <div class="care-consult-list">
        <?php foreach(array_slice($appointments['schedule'],0,4) as $entry): ?>
        <a class="care-consult-row" href="/modules/appointments/<?=(int)$entry['id']?>">
            <span class="care-person-avatar" aria-hidden="true"><?=e(initial($entry['clinician']))?></span>
            <span class="care-consult-copy"><strong dir="auto"><?=e($entry['clinician'])?></strong><small dir="auto"><?=e($entry['department'])?> · <time dir="ltr"><?=e(date('H:i',strtotime($entry['starts_at'])))?></time></small></span>
            <span class="care-row-action"><?=e(t('Open'))?> <?=icon('arrow')?></span>
        </a>
        <?php endforeach; ?>
        <?php if(!$appointments['schedule']): ?><p class="care-empty"><?=e(t('No appointments scheduled today.'))?></p><?php endif; ?>
    </div>
    <?php else: ?><p class="care-empty"><?=e(t('Open your assigned modules.'))?></p><?php endif; ?>
    <div class="care-action-card">
        <span class="care-action-icon"><?=icon('calendar')?></span><h3><?=e(t('Care coordination'))?></h3><p><?=e(t('Open the appropriate workflow for your role.'))?></p>
        <?php if(Auth::can('appointments.write')): ?><a class="care-action-link" href="/modules/appointments/create"><?=e(t('Book appointment'))?> <?=icon('arrow')?></a>
        <?php elseif(Auth::can('appointments.view')): ?><a class="care-action-link" href="/modules/appointments?today=1"><?=e(t('Today’s schedule'))?> <?=icon('arrow')?></a>
        <?php else: ?><a class="care-action-link" href="/workspace"><?=e(t('Module directory'))?> <?=icon('arrow')?></a><?php endif; ?>
    </div>
</aside>
