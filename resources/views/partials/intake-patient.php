<?php $selectedPatient=$admissionContext['patient']??null;$activeAdmission=$admissionContext['active']??null; ?>
<div class="intake-selection" data-selected-patient aria-live="polite"
    data-idle="<?=e(t('Choose a patient to review their identity.'))?>" data-checking="<?=e(t('Checking patient identity…'))?>"
    data-missing="<?=e(t('Patient not found. Select again.'))?>" data-failed="<?=e(t('Unable to review identity. Check the selected patient.'))?>"
    data-not-recorded="<?=e(t('Not recorded'))?>" data-estimated="<?=e(t('Estimated'))?>">
    <div class="intake-selected-copy" data-patient-copy><?php if($selectedPatient): ?><strong><?=e($selectedPatient['name'])?></strong><p><?=e($selectedPatient['mrn'])?> · DOB <?=e($selectedPatient['date_of_birth']??t('Not recorded'))?><?php if($selectedPatient['date_of_birth']&&$selectedPatient['birth_date_estimated']==='estimated'): ?> (<?=e(t('Estimated'))?>)<?php endif; ?> · <?=e(t(ucfirst($selectedPatient['sex'])))?></p><?php else: ?><p><?=e(t('Choose a patient to review their identity.'))?></p><?php endif; ?></div>
    <div class="notice warning intake-active" data-active-admission <?=$activeAdmission?'':'hidden'?>><?=e(t('This patient already has an active admission.'))?> <a class="text-link" data-active-link href="<?=$activeAdmission?'/modules/admissions/'.(int)$activeAdmission['id']:'#'?>"><?=e(t('Open active admission'))?></a></div>
</div>
<?php if(\App\Support\Auth::can('patients.write')): ?><p class="intake-register-link"><a class="text-link" href="/modules/patients/create"><?=e(t('Patient not registered? Create a patient record first.'))?></a></p><?php endif; ?>
