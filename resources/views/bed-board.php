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
<?php
// All counts and card statuses use the same authoritative snapshot. The
// visual map is grouped by registered ward, not a physical room blueprint.
$stateOrder=['occupied','available','cleaning','out_of_service','unavailable'];
$wardStats=[];
$visibleByWard=[];
$visibleCount=0;
$matches=static function(array $bed,string $query,string $wardName): bool {
    if($query==='') return true;
    $text=$bed['label'].' '.$wardName;
    // Patient names and MRNs exist here only when the service grants access.
    if(isset($bed['patient_name'])) $text.=' '.$bed['patient_name'].' '.$bed['patient_mrn'];
    return function_exists('mb_stripos') ? mb_stripos($text,$query)!==false : stripos($text,$query)!==false;
};
foreach($board['wards'] as $ward) {
    $wid=(int)$ward['id'];
    $beds=$board['byWard'][$wid]??[];
    $stat=array_fill_keys($stateOrder,0);
    foreach($beds as $bed) $stat[$bed['state']]++;
    $stat['total']=count($beds);
    $wardStats[$wid]=$stat;
    if($wardFilter&&$wid!==$wardFilter) continue;
    $visibleByWard[$wid]=array_values(array_filter($beds,fn($bed)=>
        (!$stateFilter||$bed['state']===$stateFilter)&&$matches($bed,$search,$ward['name'])
    ));
    $visibleCount+=count($visibleByWard[$wid]);
}
$selectionParams=$source?['admission'=>$source['admission_id'],'source'=>$source['id'],'version'=>$source['admission_version']]:[];
if($target) $selectionParams['bed']=$target['id'];
$boardParams=['ward'=>$wardFilter?:'','state'=>$stateFilter,'q'=>$search,'view'=>$boardView]+$selectionParams;
$boardUrl=static function(array $changes=[])use($boardParams):string {
    $query=array_filter(array_replace($boardParams,$changes),static fn($value)=>$value!==''&&$value!==null);
    return '/bed-board'.($query?'?'.http_build_query($query):'');
};
?>
<div class="capacity-workspace">
<header class="page-heading board-heading">
    <div>
        <div class="eyebrow"><?=e(t('Care delivery'))?> / <?=e(t('Capacity management'))?></div>
        <h1><?=e(t('Wards & beds'))?></h1>
        <p>Manage bed availability, ward capacity and patient assignments in one place.</p>
    </div>
    <div class="heading-actions">
        <a class="button" href="<?=e($boardUrl())?>"><?=icon('clock')?>Refresh</a>
        <?php if ($board['canEditBed']): ?><a class="button" href="/modules/beds/create"><?=icon('plus')?>New bed</a><?php endif; ?>
        <?php if (Auth::can('admissions.write')): ?>
            <a class="button primary" href="/modules/admissions/create"><?=icon('plus')?>Admit patient</a>
        <?php endif; ?>
    </div>
</header>

<nav class="capacity-tabs" aria-label="Capacity navigation">
    <a class="capacity-tab" href="<?=e($boardUrl(['view'=>'map']))?>" aria-current="page"><?=icon('bed')?>Bed board</a>
    <?php if (Auth::can('wards.view')): ?><a class="capacity-tab" href="/modules/wards"><?=icon('grid')?>Ward directory</a><?php endif; ?>
    <a class="capacity-tab" href="/modules/beds"><?=icon('file')?>Bed directory</a>
    <?php if (Auth::can('admissions.view')): ?><a class="capacity-tab" href="/modules/admissions?status=active"><?=icon('patients')?>Admissions</a><?php endif; ?>
</nav>

<section class="panel capacity-summary" aria-label="Hospital bed capacity">
    <article class="capacity-total">
        <div class="capacity-summary-label"><?=icon('bed')?>Total beds</div>
        <div class="capacity-total-body">
            <div><strong class="capacity-big numeric"><?=number_format($counts['total'])?></strong><small><?=$counts['occupied']?> in use</small></div>
            <svg class="capacity-ring" viewBox="0 0 74 74" role="img" aria-label="<?=e($occupancy.'% occupied')?>">
                <circle cx="37" cy="37" r="30" fill="none" stroke="#edf1f6" stroke-width="6"/>
                <?php if($occupancy>0): ?><circle cx="37" cy="37" r="30" fill="none" stroke="#006786" stroke-width="6" stroke-linecap="round" pathLength="100" stroke-dasharray="<?=$occupancy?> 100" transform="rotate(-90 37 37)"/><?php endif; ?>
                <text x="37" y="35" text-anchor="middle" class="capacity-ring-number"><?=$occupancy?>%</text>
                <text x="37" y="46" text-anchor="middle" class="capacity-ring-label">In use</text>
            </svg>
        </div>
    </article>
    <?php foreach (['available','occupied','cleaning','out_of_service',...($counts['unavailable']?['unavailable']:[])] as $state): ?>
        <a class="capacity-stat bed-state-<?=e($state)?>" href="<?=e($boardUrl(['state'=>$stateFilter===$state?'':$state,'ward'=>'','q'=>'']))?>" <?=$stateFilter===$state?'aria-current="true"':''?>>
            <div class="capacity-summary-label"><span class="bed-state-dot"></span><?=e($stateLabels[$state])?></div>
            <strong class="capacity-big numeric"><?=number_format($counts[$state])?></strong>
            <span class="capacity-stat-foot"><?= $counts['total']?round(100*$counts[$state]/$counts['total']):0 ?>% of all beds <?=icon('chevron')?></span>
        </a>
    <?php endforeach; ?>
</section>
<div class="board-meta capacity-meta">
    <span><?=icon('clock')?> Snapshot at <time dir="ltr"><?=e(date('H:i:s'))?></time> · Kabul time</span>
    <span><?=icon('shield')?> <?=$board['canTransfer']?'Availability is rechecked before every transfer.':'Read-only access for your role.'?></span>
</div>

<?php if($board['wards']): ?>
<section class="ward-navigator" aria-label="Choose ward">
    <header class="ward-nav-heading"><h2>Ward overview <span><?=count($board['wards'])?></span></h2><a class="text-link" href="<?=e($boardUrl(['ward'=>'','state'=>'','q'=>'']))?>">All wards <?=icon('chevron')?></a></header>
    <div class="ward-nav-grid">
        <?php foreach($board['wards'] as $ward):
            $wid=(int)$ward['id'];$w=$wardStats[$wid];$pct=$w['total']?(int)round(100*$w['occupied']/$w['total']):0; ?>
            <a class="ward-nav-card" href="<?=e($boardUrl(['ward'=>$wardFilter===$wid?'':$wid,'state'=>'','q'=>'']))?>" <?=$wardFilter===$wid?'aria-current="true"':''?>>
                <div class="ward-nav-top"><span class="ward-nav-icon"><?=icon('bed')?></span><span class="ward-nav-title"><strong dir="auto"><?=e($ward['name'])?></strong><small>Floor <?=e($ward['floor'])?> · <?=$w['total']?> beds</small></span><?=icon('chevron')?></div>
                <svg class="ward-segment-bar" viewBox="0 0 100 5" preserveAspectRatio="none" role="img" aria-label="<?=e($w['occupied'].' occupied, '.$w['available'].' available, '.$w['cleaning'].' cleaning, '.($w['out_of_service']+$w['unavailable']).' unavailable')?>">
                    <rect x="0" y="0" width="100" height="5" rx="1" class="ward-segment-track"/>
                    <?php $offset=0;foreach($stateOrder as $state):$width=$w['total']?100*$w[$state]/$w['total']:0;if($width>0): ?>
                        <rect x="<?=e($offset)?>" y="0" width="<?=e($width)?>" height="5" class="ward-segment-<?=e($state)?>"/>
                    <?php endif;$offset+=$width;endforeach; ?>
                </svg>
                <div class="ward-nav-foot"><span><i class="legend-available"></i><b><?=$w['available']?></b> available</span><span class="numeric"><?=$pct?>% occupied</span></div>
            </a>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<?php if ($selectionError): ?>
    <div class="notice error" role="alert"><?=e($selectionError)?> <a class="text-link" href="/bed-board"><?=e(t('Refresh board'))?></a></div>
<?php endif; ?>

<?php if ($board['canTransfer']): ?>
<?php if(!$source): ?>
<details class="panel transfer-workspace transfer-disclosure" id="transfer-workspace" data-transfer-mode="idle">
    <summary class="transfer-summary"><span class="transfer-summary-icon"><?=icon('arrow')?></span><span><strong>Transfer a patient</strong><small>Choose a patient and destination without dragging.</small></span><span class="transfer-summary-action">Start transfer <?=icon('chevron')?></span></summary>
<?php else: ?>
<section class="panel transfer-workspace" data-transfer-mode="<?=$target?'review':'select'?>" id="transfer-workspace" aria-labelledby="transfer-heading">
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
<?php endif; ?>
    <?php if (!$source): ?>
        <div class="transfer-body">
            <p>Select an active admission below. A transfer is recorded only after you review the destination and confirm.</p>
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
<?php if(!$source): ?></details><?php else: ?></section><?php endif; ?>
<?php endif; ?>

<section class="panel board-filters" aria-label="<?=e(t('Filter beds'))?>">
    <div class="board-filter-heading">
        <div><h2>Bed map <span class="bed-count"><?=$visibleCount?> / <?=$counts['total']?></span></h2><p class="muted"><?=$board['canTransfer']?'Drag an occupied bed onto an available bed, or use Transfer.':'Review current bed assignments and availability.'?></p></div>
        <nav class="view-switch bed-view-switch" aria-label="Bed display">
            <a href="<?=e($boardUrl(['view'=>'map']))?>" <?=$boardView==='map'?'aria-current="true"':''?>><?=icon('grid')?>Map</a>
            <a href="<?=e($boardUrl(['view'=>'list']))?>" <?=$boardView==='list'?'aria-current="true"':''?>><?=icon('file')?>List</a>
        </nav>
    </div>
    <form method="get" action="/bed-board" class="board-filter-form">
        <input type="hidden" name="view" value="<?=e($boardView)?>">
        <div class="field bed-search-field"><label for="bed-query"><?=e(t('Find a bed'))?></label><div class="search-input"><?=icon('search')?><input id="bed-query" name="q" type="search" maxlength="120" value="<?=e($search)?>" placeholder="<?=e(t($board['canSeePatient']?'Bed, ward, patient or ID':'Bed or ward'))?>" autocomplete="off"></div></div>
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
        <button class="button primary" type="submit">Apply filters</button>
        <?php if($search!==''||$wardFilter||$stateFilter): ?><a class="button" href="<?=e($boardUrl(['ward'=>'','state'=>'','q'=>'']))?>">Clear</a><?php endif; ?>
    </form>
</section>

<div class="ward-board ward-board-<?=e($boardView)?>" data-bed-board>
    <p class="sr-only" aria-live="polite" data-bed-announcement></p>
    <?php $visibleWards=0; ?>
    <?php foreach ($board['wards'] as $ward): ?>
        <?php
        $wardId=(int)$ward['id'];
        if ($wardFilter && $wardId!==$wardFilter) continue;
        $allBeds=$board['byWard'][$wardId]??[];
        $w=$wardStats[$wardId];
        $wardOccupied=$w['occupied'];
        $wardAvailable=$w['available'];
        $visible=$visibleByWard[$wardId]??[];
        if (($stateFilter||$search!=='') && !$visible) continue;
        $visibleWards++;
        ?>
        <section class="panel ward-section" aria-labelledby="ward-title-<?=$wardId?>">
            <div class="ward-heading">
                <div class="ward-heading-main"><span class="icon-tile blue"><?=icon('bed')?></span>
                    <div><h2 id="ward-title-<?=$wardId?>" dir="auto"><?=e($ward['name'])?></h2><p>Floor <?=e($ward['floor'])?> · <?=$w['total']?> beds<?php if(count($visible)!==$w['total']): ?> · <?=count($visible)?> shown<?php endif; ?></p></div>
                </div>
                <div class="ward-header-stats">
                    <div class="ward-header-stat"><span class="ward-stat-dot available-dot"></span><b><?=$wardAvailable?></b><span>Available</span></div>
                    <div class="ward-header-stat"><span class="ward-stat-dot occupied-dot"></span><b><?=$wardOccupied?></b><span>Occupied</span></div>
                    <div class="ward-header-stat"><span class="ward-stat-dot cleaning-dot"></span><b><?=$w['cleaning']?></b><span>Cleaning</span></div>
                    <?php if($w['out_of_service']+$w['unavailable']>0): ?><div class="ward-header-stat"><span class="ward-stat-dot unavailable-dot"></span><b><?=$w['out_of_service']+$w['unavailable']?></b><span>Unavailable</span></div><?php endif; ?>
                </div>
                <?php if(Auth::can('beds.write')): ?><a class="button compact ward-add-bed" href="/modules/beds/create?ward_id=<?=$wardId?>"><?=icon('plus')?>Add bed</a><?php endif; ?>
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
                            <h3 dir="auto"><?=e($bed['label'])?></h3>
                            <span class="bed-status"><span class="bed-state-dot"></span><?=e($stateLabels[$state])?></span>
                        </div>
                        <div class="bed-art" aria-hidden="true">
                            <?php require ROOT.'/resources/views/partials/bed-illustration.php'; ?>
                            <?php if($movable): ?><span class="bed-grip" title="Drag bed">⠿</span><?php endif; ?>
                        </div>
                        <?php if ($state==='occupied' && $board['canSeePatient'] && isset($bed['patient_name'])): ?>
                            <div class="bed-patient bed-patient-identity"><span class="bed-patient-avatar"><?=e(initial($bed['patient_name']))?></span><span><strong dir="auto"><?=e($bed['patient_name'])?></strong><span class="record-code" dir="ltr"><?=e($bed['patient_mrn'])?></span></span></div>
                        <?php else: ?>
                            <div class="bed-patient bed-state-copy"><strong><?=e(match($state){'available'=>'Ready for assignment','occupied'=>'Patient assigned','cleaning'=>'Awaiting cleaning','out_of_service'=>'Not assignable',default=>'Status unavailable'})?></strong><small><?=e(match($state){'available'=>'Unassigned bed','occupied'=>'Currently in use','cleaning'=>'Keep unavailable','out_of_service'=>'Review bed status',default=>'Review bed status'})?></small></div>
                        <?php endif; ?>
                        <div class="bed-card-actions">
                            <?php if ($state==='occupied' && $board['canSeeAdmission'] && !empty($bed['admission_id'])): ?>
                                <a class="text-link" href="/modules/admissions/<?=e($bed['admission_id'])?>">View record<?=icon('chevron')?></a>
                            <?php else: ?>
                                <a class="text-link" href="/modules/beds/<?=$bed['id']?>">Details<?=icon('chevron')?></a>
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
                        <?php if ($selected): ?><span class="bed-selection-label">Selected source</span><?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
    <?php if (!$visibleWards): ?><div class="panel empty-state"><span class="icon-tile soft"><?=icon('bed')?></span><h3>No matching beds</h3><p>Try another ward, status or search term.</p><a class="button" href="<?=e($boardUrl(['ward'=>'','state'=>'','q'=>'']))?>">Clear filters</a></div><?php endif; ?>
</div>
</div>
