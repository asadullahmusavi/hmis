<?php
use App\Support\Auth;
// Generic artwork, not a scan, patient-specific anatomy or a finding.
?>
<section class="care-anatomy reference-anatomy" aria-labelledby="patient-anatomy-title" data-anatomy-panel>
    <header class="care-anatomy-heading">
        <h2 id="patient-anatomy-title"><?=e(t('Digestive system overview'))?></h2>
        <p><?=e(t('Illustrated anatomy for orientation. Review the patient’s actual source records for clinical information.'))?></p>
        <a class="button primary compact" href="/modules/patients/<?=$id?>"><?=e(t('Patient profile'))?> <?=icon('arrow')?></a>
    </header>
    <div class="reference-anatomy-image">
        <div class="care-anatomy-art" data-anatomy-viewport tabindex="0" role="region" aria-label="<?=e(t('Anatomical illustration'))?>">
            <img src="/assets/care-anatomy.svg?v=2" width="480" height="620" alt="Stylized illustration of a torso with lungs, liver, stomach and intestines. Not patient imaging.">
        </div>
        <div class="reference-anatomy-controls" role="group" aria-label="<?=e(t('Illustration controls'))?>">
            <div class="reference-zoom-group" data-anatomy-tools hidden>
                <button type="button" data-anatomy-zoom="in" aria-label="<?=e(t('Zoom illustration in'))?>">+</button>
                <button type="button" data-anatomy-zoom="out" aria-label="<?=e(t('Zoom illustration out'))?>">−</button>
                <output class="reference-zoom-level" data-zoom-level role="status">100%</output>
            </div>
            <a href="/assets/care-anatomy.svg?v=2" target="_blank" rel="noopener" aria-label="Open anatomical illustration in a new tab" title="Open illustration"><?=icon('arrow')?></a>
        </div>
    </div>
    <p class="care-art-note"><?=e(t('Illustration only · Not patient imaging'))?></p>
    <nav class="care-organ-nav" aria-label="Patient care records">
        <?php foreach([['encounters','heart','Clinical encounters'],['labs','lab','Lab results'],['radiology','scan','Imaging'],['prescriptions','pill','Medications']] as [$module,$symbol,$label]):if(!Auth::can($module.'.view'))continue; ?>
        <a href="/modules/<?=e($module)?>?patient_id=<?=$id?>"><?=icon($symbol)?><span><?=e(t($label))?></span></a>
        <?php endforeach; ?>
    </nav>
</section>
