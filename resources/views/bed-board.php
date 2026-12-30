<?php
use App\Support\{Auth, Security};

$stateLabels = [
    'available'=>'Available', 'occupied'=>'Occupied', 'cleaning'=>'Cleaning',
    'out_of_service'=>'Out of service', 'unavailable'=>'Unavailable',
];
$wardNames = [];
foreach ($board['wards'] as $ward) $wardNames[(int)$ward['id']] = $ward['name'];
$counts = $board['counts'];
$occupancy = $counts['total'] ? (int)round(100*$counts['occupied']/$counts['total']) : 0;
$source = $selection['source'] ?? null;
$target = $selection['target'] ?? null;

$transferUrl = static function (array $source, ?array $target = null): string {
    $query = ['admission'=>$source['admission_id'], 'source'=>$source['id'],
        'version'=>$source['admission_version']];
    if ($target) $query['bed'] = $target['id'];
    return '/bed-board?'.http_build_query($query).'#transfer-workspace';
};
?>
<section class="page-heading board-heading">
    <div>
        <div class="eyebrow"><?=e(t('Care delivery'))?> / <?=e(t('Capacity management'))?></div>
        <h1><?=e(t('Bed board'))?></h1>
        <p><?=e(t('Monitor ward capacity, review assignments, and plan bed transfers.'))?></p>
    </div>
    <div class="heading-actions">
        <a class="button" href="/modules/beds"><?=icon('grid')?><?=e(t('Bed directory'))?></a>
        <?php if (Auth::can('admissions.view')): ?>
            <a class="button" href="/modules/admissions?status=active"><?=icon('patients')?><?=e(t('Active admissions'))?></a>
        <?php endif; ?>
        <a class="button" href="/bed-board"><?=icon('clock')?><?=e(t('Refresh board'))?></a>
        <?php if (Auth::can('admissions.write')): ?>
            <a class="button primary" href="/modules/admissions/create"><?=icon('plus')?><?=e(t('Admit patient'))?></a>
        <?php endif; ?>
    </div>
</section>

<section class="bed-summary" aria-label="<?=e(t('Bed capacity'))?>">
    <article class="bed-metric bed-metric-total">
        <div class="bed-metric-label"><?=icon('bed')?><?=e(t('Total beds'))?></div>
        <strong class="numeric"><?=number_format($counts['total'])?></strong>
        <div class="bed-occupancy">
            <progress max="100" value="<?=$occupancy?>" aria-label="<?=e(t('Occupancy'))?>"></progress>
            <span class="numeric"><?=$occupancy?>% <?=e(t('Occupancy'))?></span>
        </div>
    </article>
    <?php foreach (['available','occupied','cleaning','out_of_service',...($counts['unavailable']?['unavailable']:[])] as $state): ?>
        <?php $amount=$counts[$state]; ?>
        <a class="bed-metric bed-metric-<?=e($state)?>" href="/bed-board?state=<?=e($state)?>"
            <?=$stateFilter===$state?'aria-current="true"':''?>>
            <div class="bed-metric-label"><span class="bed-state-dot"></span><?=e(t($stateLabels[$state]))?></div>
            <strong class="numeric"><?=number_format($amount)?></strong>
            <span class="bed-metric-foot"><?=e(t('View beds'))?> <?=icon('arrow')?></span>
        </a>
    <?php endforeach; ?>
</section>

<div class="board-meta">
    <span><?=icon('clock')?> <?=e(t('Snapshot at'))?> <time dir="ltr"><?=e(date('H:i:s'))?></time> · <?=e(t('Kabul time'))?></span>
    <span><?=icon('shield')?> <?=e(t('Availability is checked again when a transfer is saved.'))?></span>
</div>

<?php if (!$board['canTransfer']): ?>
    <div class="notice info"><?=e(t('This is a read-only board for your role.'))?></div>
<?php endif; ?>

<?php if ($selectionError): ?>
    <div class="notice error" role="alert"><?=e($selectionError)?> <a class="text-link" href="/bed-board"><?=e(t('Refresh board'))?></a></div>
<?php endif; ?>

<?php if ($board['canTransfer']): ?>
<section class="panel transfer-workspace" data-transfer-mode="<?=$target?'review':($source?'select':'idle')?>" id="transfer-workspace" aria-labelledby="transfer-heading">
    <div class="transfer-heading">
        <span class="icon-tile teal"><?=icon('bed')?></span>
        <div>
            <h2 id="transfer-heading"><?=e(t('Bed transfer workspace'))?></h2>
            <p><?=e(t('Choose the source, choose an available bed, then review and confirm.'))?></p>
        </div>
        <?php if ($source): ?><a href="/bed-board#transfer-workspace" class="button compact"><?=e(t('Cancel selection'))?></a><?php endif; ?>
    </div>
    <ol class="transfer-steps">
        <li class="<?=$source?'step-done':'step-current'?>" <?=$source?'':'aria-current="step"'?>><span>1</span><?=e(t('Select patient'))?></li>
        <li class="<?=$target?'step-done':($source?'step-current':'')?>" <?=$source&&!$target?'aria-current="step"':''?>><span>2</span><?=e(t('Select destination'))?></li>
        <li class="<?=$target?'step-current':''?>" <?=$target?'aria-current="step"':''?>><span>3</span><?=e(t('Review transfer'))?></li>
    </ol>
    <?php if (!$source): ?>
        <div class="transfer-body">
            <p><?=e(t('Drag an occupied bed card onto an available bed, or select Transfer on the occupied bed. No record changes until you confirm.'))?></p>
            <form method="get" action="/bed-board#transfer-workspace" class="board-select-form">
                <div class="field">
                    <label for="source-admission"><?=e(t('Select patient'))?></label>
                    <select id="source-admission" name="admission" required>
                        <option value=""><?=e(t('Choose an active admission'))?></option>
                        <?php foreach ($board['beds'] as $bed): ?>
                            <?php if (($bed['admission_status']??'')!=='active' || $bed['state']!=='occupied') continue; ?>
                            <option value="<?=e($bed['admission_id'])?>"><?=e($bed['patient_name'].' · '.$bed['patient_mrn'].' · '.$bed['label'].' · '.($wardNames[$bed['ward_id']]??''))?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button class="button primary" type="submit"><?=e(t('Select destination'))?><?=icon('arrow')?></button>
            </form>
        </div>
    <?php elseif (!$target): ?>
        <div class="transfer-body">
            <div class="transfer-identity">
                <span class="patient-avatar large"><?=e(initial($source['patient_name']))?></span>
                <div><strong><?=e($source['patient_name'])?></strong><span class="record-code" dir="ltr"><?=e($source['patient_mrn'])?></span></div>
                <div class="transfer-location"><small><?=e(t('Current bed'))?></small><strong><?=e($source['label'])?> · <?=e($wardNames[$source['ward_id']]??'')?></strong></div>
            </div>
            <form method="get" action="/bed-board#transfer-workspace" class="board-select-form">
                <input type="hidden" name="admission" value="<?=e($source['admission_id'])?>">
                <input type="hidden" name="source" value="<?=$source['id']?>">
                <input type="hidden" name="version" value="<?=e($source['admission_version'])?>">
                <div class="field">
                    <label for="destination-bed"><?=e(t('Select destination'))?></label>
                    <select id="destination-bed" name="bed" required>
                        <option value=""><?=e(t('Select an available bed'))?></option>
                        <?php foreach ($board['beds'] as $bed): if ($bed['state']!=='available') continue; ?>
                            <option value="<?=$bed['id']?>"><?=e(($wardNames[$bed['ward_id']]??'').' · '.$bed['label'])?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button class="button primary" type="submit" <?=$counts['available']===0?'disabled':''?>><?=e(t('Review transfer'))?><?=icon('arrow')?></button>
            </form>
            <?php if ($counts['available']===0): ?><p class="notice warning"><?=e(t('No available beds.'))?></p><?php endif; ?>
        </div>
    <?php else: ?>
        <div class="transfer-body" data-transfer-review>
            <div class="transfer-identity">
                <span class="patient-avatar large"><?=e(initial($source['patient_name']))?></span>
                <div><strong><?=e($source['patient_name'])?></strong><span class="record-code" dir="ltr"><?=e($source['patient_mrn'])?></span></div>
                <a class="text-link" href="/modules/admissions/<?=e($source['admission_id'])?>"><?=e(t('View record'))?></a>
            </div>
            <div class="transfer-route">
                <div class="transfer-route-point"><span><?=e(t('Current bed'))?></span><strong><?=e($source['label'])?></strong><small><?=e($wardNames[$source['ward_id']]??'')?></small></div>
                <span class="transfer-arrow"><?=icon('arrow')?></span>
                <div class="transfer-route-point destination"><span><?=e(t('Destination bed'))?></span><strong><?=e($target['label'])?></strong><small><?=e($wardNames[$target['ward_id']]??'')?></small></div>
            </div>
            <p class="notice warning"><?=e(t('The previous bed will require cleaning. The destination is not reserved until the transfer is recorded.'))?></p>
            <form method="post" action="/bed-board/transfer" class="stack-form" autocomplete="off">
                <?=csrf()?>
                <input type="hidden" name="_request_key" value="<?=e(Security::requestKey())?>">
                <input type="hidden" name="admission_id" value="<?=e($source['admission_id'])?>">
                <input type="hidden" name="bed_id" value="<?=$target['id']?>">
                <input type="hidden" name="_source_bed" value="<?=$source['id']?>">
                <input type="hidden" name="_expected_version" value="<?=e($source['admission_version'])?>">
                <div class="field">
                    <label for="board-transfer-reason"><?=e(t('Transfer reason'))?> <span class="required">*</span></label>
                    <textarea id="board-transfer-reason" name="transfer_reason" maxlength="4000" required rows="3"></textarea>
                </div>
                <label class="checkbox-label board-confirm"><input type="checkbox" name="confirm" value="1" required><span><?=e(t('I verified the patient identity and destination bed.'))?></span></label>
                <div class="transfer-actions">
                    <a class="button" href="<?=e($transferUrl($source))?>"><?=e(t('Change destination'))?></a>
                    <button class="button primary" type="submit" data-save-button><?=icon('check')?><?=e(t('Confirm transfer'))?></button>
                </div>
            </form>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<section class="panel board-filters" aria-label="<?=e(t('Filter beds'))?>">
    <div>
        <h2><?=e(t('Ward layout'))?></h2>
        <p class="muted"><?=e(t('Bed status is indicated by text and color.'))?></p>
    </div>
    <form method="get" action="/bed-board" class="board-filter-form">
        <?php if ($source): ?>
            <input type="hidden" name="admission" value="<?=e($source['admission_id'])?>">
            <input type="hidden" name="source" value="<?=$source['id']?>">
            <input type="hidden" name="version" value="<?=e($source['admission_version'])?>">
            <?php if ($target): ?><input type="hidden" name="bed" value="<?=$target['id']?>"><?php endif; ?>
        <?php endif; ?>
        <div class="field"><label for="ward-filter"><?=e(t('Ward'))?></label>
            <select id="ward-filter" name="ward"><option value=""><?=e(t('All wards'))?></option>
                <?php foreach ($board['wards'] as $ward): ?><option value="<?=e($ward['id'])?>" <?=$wardFilter===(int)$ward['id']?'selected':''?>><?=e($ward['name'])?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="field"><label for="bed-state-filter"><?=e(t('Status'))?></label>
            <select id="bed-state-filter" name="state"><option value=""><?=e(t('All statuses'))?></option>
                <?php foreach ($stateLabels as $state=>$label): ?><option value="<?=e($state)?>" <?=$stateFilter===$state?'selected':''?>><?=e(t($label))?></option><?php endforeach; ?>
            </select>
        </div>
        <button class="button primary" type="submit"><?=e(t('Apply filters'))?></button>
    </form>
</section>

<div class="ward-board" data-bed-board>
    <p class="sr-only" aria-live="polite" data-bed-announcement></p>
    <?php $visibleWards=0; ?>
    <?php foreach ($board['wards'] as $ward): ?>
        <?php
        $wardId=(int)$ward['id'];
        if ($wardFilter && $wardId!==$wardFilter) continue;
        $allBeds=$board['byWard'][$wardId]??[];
        $wardOccupied=count(array_filter($allBeds,fn($b)=>$b['state']==='occupied'));
        $wardAvailable=count(array_filter($allBeds,fn($b)=>$b['state']==='available'));
        $visible=array_values(array_filter($allBeds,fn($b)=>!$stateFilter||$b['state']===$stateFilter));
        if ($stateFilter && !$visible) continue;
        $visibleWards++;
        ?>
        <section class="panel ward-section" aria-labelledby="ward-title-<?=$wardId?>">
            <div class="ward-heading">
                <div class="ward-heading-main"><span class="icon-tile blue"><?=icon('bed')?></span>
                    <div><h2 id="ward-title-<?=$wardId?>"><?=e($ward['name'])?></h2><p><?=e(t('Floor'))?> <?=e($ward['floor'])?> · <?=count($allBeds)?> <?=e(t('Beds'))?></p></div>
                </div>
                <div class="ward-capacity">
                    <span><strong class="numeric"><?=$wardOccupied?></strong> / <?=count($allBeds)?> <?=e(t('Occupied'))?></span>
                    <progress max="<?=max(1,count($allBeds))?>" value="<?=$wardOccupied?>" aria-label="<?=e($ward['name'].' '.t('Occupancy'))?>"></progress>
                    <small><?=$wardAvailable?> <?=e(t('Available'))?></small>
                </div>
            </div>
            <?php if (!$visible): ?><p class="empty-inline"><?=e(t('No beds in this ward.'))?></p><?php endif; ?>
            <div class="bed-grid">
                <?php foreach ($visible as $bed): ?>
                    <?php
                    $state=$bed['state'];
                    $movable=$board['canTransfer']&&$state==='occupied'&&($bed['admission_status']??'')==='active';
                    $selected=$source&&$source['id']===$bed['id'];
                    ?>
                    <article class="bed-card bed-state-<?=e($state)?> <?=$selected?'bed-selected':''?>"
                        data-bed-id="<?=$bed['id']?>" data-bed-state="<?=e($state)?>"
                        <?php if ($movable): ?>draggable="true" data-bed-drag data-admission="<?=e($bed['admission_id'])?>" data-version="<?=e($bed['admission_version'])?>"<?php endif; ?>
                        <?php if ($board['canTransfer']&&$state==='available'): ?>data-bed-drop<?php endif; ?>>
                        <div class="bed-card-top">
                            <span class="bed-illustration"><?=icon('bed')?></span>
                            <span class="bed-status"><span class="bed-state-dot"></span><?=e(t($stateLabels[$state]))?></span>
                        </div>
                        <h3 dir="auto"><?=e($bed['label'])?></h3>
                        <?php if ($state==='occupied' && $board['canSeePatient'] && isset($bed['patient_name'])): ?>
                            <div class="bed-patient"><strong dir="auto"><?=e($bed['patient_name'])?></strong><span class="record-code" dir="ltr"><?=e($bed['patient_mrn'])?></span></div>
                        <?php else: ?>
                            <p class="bed-patient muted"><?=e(t(match($state){'available'=>'Ready for assignment','occupied'=>'Assigned bed','cleaning'=>'Awaiting cleaning','out_of_service'=>'Not assignable',default=>'Review operational status'}))?></p>
                        <?php endif; ?>
                        <div class="bed-card-actions">
                            <?php if ($state==='occupied' && $board['canSeeAdmission'] && !empty($bed['admission_id'])): ?>
                                <a class="text-link" href="/modules/admissions/<?=e($bed['admission_id'])?>"><?=e(t('View record'))?></a>
                            <?php else: ?>
                                <a class="text-link" href="/modules/beds/<?=$bed['id']?>"><?=e(t('Bed details'))?></a>
                            <?php endif; ?>
                            <?php if ($movable): ?>
                                <a class="button compact" href="<?=e($transferUrl($bed))?>"><?=icon('arrow')?><?=e(t('Transfer'))?></a>
                            <?php elseif ($state==='available' && $source && $board['canTransfer']): ?>
                                <a class="button primary compact" href="<?=e($transferUrl($source,$bed))?>"><?=e(t('Select bed'))?></a>
                            <?php elseif ($state==='available' && Auth::can('admissions.write')): ?>
                                <a class="button compact" href="/modules/admissions/create?bed_id=<?=$bed['id']?>"><?=e(t('Assign'))?></a>
                            <?php elseif ($state!=='occupied' && $board['canEditBed']): ?>
                                <a class="button compact" href="/modules/beds/<?=$bed['id']?>/edit"><?=e(t('Edit record'))?></a>
                            <?php endif; ?>
                        </div>
                        <?php if ($movable): ?><span class="drag-help" aria-hidden="true">⠿ <?=e(t('Drag to available bed'))?></span><?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
    <?php if (!$visibleWards): ?><div class="panel empty-state"><span class="icon-tile soft"><?=icon('bed')?></span><h3><?=e(t('No matching beds'))?></h3><a class="button" href="/bed-board"><?=e(t('Clear'))?></a></div><?php endif; ?>
</div>
