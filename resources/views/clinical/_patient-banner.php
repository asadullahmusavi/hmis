<?php
use App\Support\Auth;
// This view renders only the patient already authorized and loaded by the
// controller. Do not infer a patient from a URL, session or previous chart.
?>
<?php if(!empty($patient)): ?>
<section id="patient-identity" class="patient-banner patient-identity-banner hospital-patient-banner" aria-label="<?=e(t('Patient identity'))?>">
    <span class="patient-avatar large" aria-hidden="true"><?=e(initial($patient['name']))?></span>
    <div class="hospital-patient-name"><span class="hospital-identity-label"><?=e(t('Patient identity'))?></span><strong dir="auto"><?=e($patient['name'])?></strong></div>
    <dl class="hospital-patient-identifiers">
        <div><dt><?=e(t('Patient ID'))?> (MRN)</dt><dd dir="ltr"><?=e($patient['mrn'])?></dd></div>
        <div><dt><?=e(t('Date of birth'))?></dt><dd><?=e($patient['date_of_birth']??t('Not recorded'))?><?php if(($patient['birth_date_estimated']??null)==='estimated'): ?> · <?=e(t('Estimated'))?><?php endif; ?></dd></div>
        <div><dt><?=e(t('Sex'))?></dt><dd><?=e(t(ucfirst($patient['sex']??'Not recorded')))?></dd></div>
    </dl>
    <?php if(!empty($patient['is_demo'])): ?><span class="badge amber">Synthetic</span><?php endif; ?>
    <?php if(($key??'')!=='patients'&&Auth::can('patients.view')&&!\App\Services\PatientRecovery::deleted((int)$patient['id'])): ?><a class="button compact" href="/modules/patients/<?=(int)$patient['id']?>"><?=e(t('Patient profile'))?> <?=icon('arrow')?></a><?php endif; ?>
</section>
<?php endif; ?>
