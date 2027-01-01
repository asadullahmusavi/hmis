<?php
// Age is the new-registration default. Editing a stored date defaults to
// DOB so an ordinary demographic edit cannot recalculate or degrade accuracy.
$birthDate=(string)($old['date_of_birth']??$row['date_of_birth']??'');
$birthAccuracy=(string)($old['birth_date_estimated']??$row['birth_date_estimated']??'unknown');
$birthMode=$old['_birth_mode']??($birthDate!==''?'dob':'age');
if(!in_array($birthMode,['age','dob'],true))$birthMode=$birthDate!==''?'dob':'age';
?>
<fieldset class="field span-two patient-birth-input" data-patient-birth>
    <legend><?=e(t('Age or date of birth'))?> <span class="optional-label"><?=e(t('Optional'))?></span></legend>
    <div class="birth-mode-switch">
        <label><input type="radio" name="_birth_mode" value="age" <?=$birthMode==='age'?'checked':''?>><span><?=icon('patients')?><?=e(t('Age'))?></span></label>
        <label><input type="radio" name="_birth_mode" value="dob" <?=$birthMode==='dob'?'checked':''?>><span><?=icon('calendar')?><?=e(t('Date of birth'))?></span></label>
    </div>
    <div class="birth-mode-panel" data-birth-panel="age">
        <div class="birth-fields">
            <div class="field"><label for="field-age-years"><?=e(t('Years'))?></label><input id="field-age-years" name="_age_years" type="number" inputmode="numeric" min="0" max="130" step="1" value="<?=e($old['_age_years']??'')?>" placeholder="0"></div>
            <div class="field"><label for="field-age-months"><?=e(t('Months'))?></label><input id="field-age-months" name="_age_months" type="number" inputmode="numeric" min="0" max="11" step="1" value="<?=e($old['_age_months']??'')?>" placeholder="0"></div>
        </div>
        <p class="birth-mode-help"><?=e(t('Age is saved as an estimated birth date. Leave both fields blank if the age is unknown.'))?></p>
        <?php if($id&&$birthDate!==''): ?><p class="birth-mode-help"><?=e(t('Entering age replaces the stored birth date with an estimate. Keep Date of birth selected to preserve it.'))?></p><?php endif; ?>
    </div>
    <div class="birth-mode-panel" data-birth-panel="dob">
        <div class="birth-fields">
            <div class="field"><label for="field-date_of_birth"><?=e(t('Date of birth'))?></label><input id="field-date_of_birth" name="date_of_birth" type="date" max="<?=date('Y-m-d')?>" value="<?=e($birthDate)?>"></div>
            <div class="field"><label for="field-birth_date_estimated"><?=e(t('Birth date accuracy'))?></label><select id="field-birth_date_estimated" name="birth_date_estimated"><?php foreach(['unknown','exact','estimated'] as $accuracy): ?><option value="<?=e($accuracy)?>" <?=$birthAccuracy===$accuracy?'selected':''?>><?=e(t(ucfirst($accuracy)))?></option><?php endforeach; ?></select></div>
        </div>
        <p class="birth-mode-help"><?=e(t('Leave blank when unknown. Mark estimated dates explicitly.'))?></p>
        <small data-age-preview data-age="<?=e(t('Age'))?>" data-estimated="<?=e(t('Estimated age'))?>" data-years="<?=e(t('years'))?>" aria-live="polite"></small>
    </div>
</fieldset>
