<?php $selectedBed=$admissionContext['bed']??null; ?>
<div class="intake-selection" data-selected-bed aria-live="polite"
    data-idle="<?=e(t('Choose an available bed to review its ward and department.'))?>" data-checking="<?=e(t('Checking bed availability…'))?>"
    data-available="<?=e(t('Available at last check'))?>" data-unavailable="<?=e(t('No longer available. Choose another bed.'))?>"
    data-missing="<?=e(t('Bed not found. Select again.'))?>" data-failed="<?=e(t('Unable to check availability. The server will check when saving.'))?>">
    <div data-bed-copy><?php if($selectedBed): ?><strong><?=e($selectedBed['label'].' · '.$selectedBed['ward'].' · '.$selectedBed['department'])?></strong><p><?=e(t((int)$selectedBed['available']?'Available at last check':'No longer available. Choose another bed.'))?></p><?php else: ?><p><?=e(t('Choose an available bed to review its ward and department.'))?></p><?php endif; ?></div>
    <?php if(\App\Support\Auth::can('beds.view')): ?><a class="text-link" href="/bed-board"><?=icon('bed')?><?=e(t('Open bed board'))?></a><?php endif; ?>
</div>
