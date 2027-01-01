<?php
$ageParts=\App\Support\PatientBirthInput::ageParts($row['date_of_birth']??null);
$estimated=($row['birth_date_estimated']??'unknown')!=='exact';
?>
<?php if($ageParts): ?>
<span class="patient-birth-summary">
    <strong><?=e(($estimated?'≈ ':'').($ageParts['years']>0?$ageParts['years'].' '.t('years'):$ageParts['months'].' '.t('months')))?></strong>
    <small><span dir="ltr"><?=e($row['date_of_birth'])?></span><?php if($estimated): ?> · <?=e(t('Estimated'))?><?php endif; ?></small>
</span>
<?php else: ?><span class="muted">—</span><?php endif; ?>
