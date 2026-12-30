<?php
use App\Support\Auth;
// All values shown are from the selected patient's latest saved observation.
// The image is intentionally generic; no body location or diagnosis is inferred.
$latestCare=$health['latest']??null;
$careContext=$patientOverview??[];
?>
<section class="care-anatomy" aria-labelledby="patient-anatomy-title">
    <div class="care-anatomy-heading"><span class="care-kicker"><?=e(t('Patient care'))?></span><h2 id="patient-anatomy-title"><?=e(t('Health overview'))?></h2></div>
    <div class="care-anatomy-art"><img src="/assets/care-anatomy.svg" width="480" height="620" alt="" aria-hidden="true">
        <div class="care-float care-float-start"><?=icon('heart')?><span><?=e(t('Pulse'))?><strong dir="ltr"><?=e($latestCare['pulse_bpm']??'—')?><?=isset($latestCare['pulse_bpm'])?' bpm':''?></strong></span></div>
        <div class="care-float care-float-end"><?=icon('heart')?><span><?=e(t('Temperature'))?><strong dir="ltr"><?=e($latestCare['temperature_c']??'—')?><?=isset($latestCare['temperature_c'])?' °C':''?></strong></span></div>
    </div>
    <p class="care-art-note"><?=e(t('Illustration only · Not patient imaging'))?> · <?=e(t('Latest recorded vitals'))?></p>
    <div class="care-organ-nav">
        <?php foreach([['encounters','heart','Clinical encounters'],['labs','lab','Lab results'],['radiology','scan','Imaging'],['prescriptions','pill','Medications']] as [$module,$symbol,$label]):if(!Auth::can($module.'.view'))continue; ?>
        <a href="/modules/<?=e($module)?>?patient_id=<?=$id?>"><?=icon($symbol)?><span><?=e(t($label))?></span></a>
        <?php endforeach; ?>
    </div>
</section>
<aside class="care-consultations" aria-labelledby="patient-team-title">
    <div class="workspace-section-heading"><h2 id="patient-team-title"><?=e(t('Care team'))?></h2></div>
    <p class="care-subtle"><?=e(t('Recorded care context'))?></p>
    <div class="care-consult-list">
        <?php if(array_key_exists('admission',$careContext)): $a=$careContext['admission']; ?>
        <?php if($a): ?><a class="care-consult-row" href="/modules/admissions/<?=(int)$a['id']?>"><span class="care-person-avatar"><?=e(initial($a['doctor_name']))?></span><span class="care-consult-copy"><strong dir="auto"><?=e($a['doctor_name'])?></strong><small><?=e(t('Attending clinician'))?></small></span><span class="care-row-action"><?=e(t('Open'))?> <?=icon('arrow')?></span></a>
        <?php else: ?><p class="care-empty"><?=e(t('No active admission recorded'))?></p><?php endif; ?>
        <?php endif; ?>
        <?php if(array_key_exists('encounter',$careContext)): $enc=$careContext['encounter']; ?>
        <?php if($enc): ?><a class="care-consult-row" href="/modules/encounters/<?=(int)$enc['id']?>"><span class="care-person-avatar"><?=e(initial($enc['clinician']))?></span><span class="care-consult-copy"><strong dir="auto"><?=e($enc['clinician'])?></strong><small><?=e(t('Most recent encounter'))?></small></span><span class="care-row-action"><?=e(t('Open'))?> <?=icon('arrow')?></span></a>
        <?php else: ?><p class="care-empty"><?=e(t('No encounter recorded'))?></p><?php endif; ?>
        <?php endif; ?>
        <?php if(array_key_exists('nextAppointment',$careContext)): $next=$careContext['nextAppointment']; ?>
        <?php if($next): ?><a class="care-consult-row" href="/modules/appointments/<?=(int)$next['id']?>"><span class="care-person-avatar"><?=e(initial($next['clinician']))?></span><span class="care-consult-copy"><strong dir="auto"><?=e($next['clinician'])?></strong><small><?=e(t('Next scheduled appointment'))?> · <?=e($next['starts_at'])?></small></span><span class="care-row-action"><?=e(t('Open'))?> <?=icon('arrow')?></span></a>
        <?php else: ?><p class="care-empty"><?=e(t('None scheduled'))?></p><?php endif; ?>
        <?php endif; ?>
        <?php if(!array_key_exists('admission',$careContext)&&!array_key_exists('encounter',$careContext)&&!array_key_exists('nextAppointment',$careContext)): ?><p class="care-empty"><?=e(t('Open your assigned modules.'))?></p><?php endif; ?>
    </div>
    <div class="care-action-card"><span class="care-action-icon"><?=icon('heart')?></span><h3><?=e(t('Continue patient care'))?></h3><p><?=e(t('Review recorded information and open the appropriate workflow.'))?></p>
    <?php if(Auth::can('vitals.write')): ?><a class="care-action-link" href="/modules/vitals/create?patient_id=<?=$id?>"><?=e(t('Record vital signs'))?> <?=icon('arrow')?></a>
    <?php else: ?><a class="care-action-link" href="/modules/vitals?patient_id=<?=$id?>"><?=e(t('All observations'))?> <?=icon('arrow')?></a><?php endif; ?></div>
</aside>
