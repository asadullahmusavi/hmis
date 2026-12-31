<?php use App\Support\Auth; $id=(int)$patient['id']; $registryState=\App\Services\PatientRegistry::state($id); ?>
<a class="back-link" href="/modules/patients/<?=$id?>">← Patient profile</a>
<section class="page-heading"><div class="module-heading-main"><span class="module-page-icon"><?=icon('heart')?></span><div><div class="eyebrow">Patient care</div><h1><?=e(t('Patient health overview'))?></h1><p><strong dir="auto"><?=e($patient['name'])?></strong> · <span dir="ltr"><?=e($patient['mrn'])?></span> · Recorded clinical observations · Kabul time</p></div></div>
<?php if(!$registryState&&Auth::can('vitals.write')): ?><a class="button primary" href="/modules/vitals/create?patient_id=<?=$id?>"><?=icon('plus')?><?=e(t('Record vitals'))?></a><?php endif; ?></section>
<?php if($registryState): ?><div class="notice warning">This registration is <?=e($registryState['state'])?>. Use the <a class="text-link" href="/modules/patients/<?=$id?>">patient profile</a> to review its registry status before new care.</div><?php endif; ?>
<nav class="clinical-tabs" aria-label="Patient workspace"><a href="/modules/patients/<?=$id?>">Overview</a><a href="/modules/patients/<?=$id?>/health" aria-current="page">Health overview</a><?php foreach(['prescriptions'=>'Medications','labs'=>'Lab results','notes'=>'Notes','appointments'=>'Appointments'] as $section=>$label):if(!Auth::can($section.'.view'))continue; ?><a href="/modules/<?=$section?>?patient_id=<?=$id?>"><?=e($label)?></a><?php endforeach; ?></nav>
<nav class="reference-health-jumps" aria-label="<?=e(t('On this page'))?>"><a href="#latest-observations"><?=e(t('Latest recorded observations'))?></a><a href="#observation-history"><?=e(t('Observation history'))?></a><a href="#recorded-measurements"><?=e(t('Recorded measurements'))?></a><a href="#patient-anatomy-title"><?=e(t('Anatomical illustration'))?></a></nav>
<div class="care-stage-frame">
<div class="care-stage care-health-stage reference-health-grid">
    <div class="care-observation-column">
        <div class="reference-patient-heading">
            <span class="patient-avatar large"><?=e(initial($patient['name']))?></span>
            <div><h2 dir="auto"><?=e($patient['name'])?></h2><p><span class="record-code" dir="ltr"><?=e($patient['mrn'])?></span> · <?=e(ucfirst($patient['sex']))?> · DOB <?=e($patient['date_of_birth']??'Not recorded')?><?php if($patient['is_demo']): ?> · Synthetic<?php endif; ?></p></div>
            <a class="button compact" href="/modules/patients/<?=$id?>">Patient profile <?=icon('arrow')?></a>
        </div>
        <section class="panel clinical-panel care-observation" id="latest-observations" aria-labelledby="reference-latest-title">
            <header class="panel-heading"><div><h2 id="reference-latest-title"><?=e(t('Latest recorded observations'))?></h2><p><span dir="ltr"><?=e($health['latest']['recorded_at']??t('No observation recorded'))?></span> · <?=e(t('Latest on file · Not live monitoring'))?></p></div>
            <?php if($health['latest']): ?><div class="record-actions"><a class="button compact" href="/modules/vitals/<?=$health['latest']['id']?>">Source record</a><a class="button compact record-print" href="/printing/document/vitals/<?=(int)$health['latest']['id']?>"><?=icon('print')?><?=e(t('Print / PDF'))?></a></div><?php endif; ?></header>
            <?php require ROOT.'/resources/views/clinical/_care-vitals.php'; ?>
            <p class="panel-note">A dash indicates a missing value. These are recorded observations, not diagnostic classifications or monitoring alarms.</p>
        </section>
        <section class="panel clinical-panel clinical-health-period" id="observation-history"><div><h2><?=e(t('Observation history'))?></h2><p><?=e($health['from'])?> to <?=e(date('Y-m-d',strtotime($health['through'].' -1 day')))?> · <?=$health['count']?> records</p></div><nav class="clinical-tabs" aria-label="Observation period"><?php foreach([7,30,90] as $d): ?><a href="?days=<?=$d?>" <?=$d===$health['days']?'aria-current="page"':''?>><?=$d?> days</a><?php endforeach; ?></nav></section>
        <?php if($health['count']>count($health['rows'])): ?><div class="notice info">Showing the most recent <?=count($health['rows'])?> observations in this period. <a class="text-link" href="/modules/vitals?patient_id=<?=$id?>">Open all patient vital records</a>.</div><?php endif; ?>
        <div class="reference-health-feature">
            <?php $measure='pulse_bpm';$label='Pulse history';$unit='bpm';require ROOT.'/resources/views/clinical/_health-chart.php'; ?>
            <?php require ROOT.'/resources/views/clinical/_pulse-gauge.php'; ?>
        </div>
        <div class="clinical-health-charts reference-health-charts"><?php foreach([['spo2','Oxygen saturation','%'],['systolic','Systolic blood pressure','mmHg'],['diastolic','Diastolic blood pressure','mmHg'],['temperature_c','Temperature','°C'],['respirations','Respirations','/min']] as [$measure,$label,$unit]):require ROOT.'/resources/views/clinical/_health-chart.php';endforeach; ?></div>
    </div>
    <div class="reference-health-left">
        <?php require ROOT.'/resources/views/clinical/_care-stage.php'; ?>
        <?php require ROOT.'/resources/views/clinical/_care-team.php'; ?>
    </div>
</div>
</div>
<section class="panel clinical-panel" id="recorded-measurements"><header class="panel-heading"><div><h2><?=e(t('Recorded measurements'))?></h2><p>Exact source values · <?=count($health['rows'])?> displayed rows</p></div><a class="button compact" href="/modules/vitals?patient_id=<?=$id?>">All observations</a></header>
<div class="table-scroll records-table-region" tabindex="0" role="region" aria-label="Recorded observations"><table><thead><tr><th scope="col">Measured at</th><th scope="col">Pulse bpm</th><th scope="col">SpO₂ %</th><th scope="col">Systolic mmHg</th><th scope="col">Diastolic mmHg</th><th scope="col">°C</th><th scope="col">Resp. /min</th><th scope="col">Weight kg</th><th scope="col">Height cm</th></tr></thead><tbody>
<?php foreach(array_reverse($health['rows']) as $r): ?><tr><td><a class="table-link" href="/modules/vitals/<?=$r['id']?>"><?=e($r['recorded_at'])?></a></td><?php foreach(['pulse_bpm','spo2','systolic','diastolic','temperature_c','respirations','weight_kg','height_cm'] as $k): ?><td class="numeric"><?=e($r[$k]??'—')?></td><?php endforeach; ?></tr><?php endforeach; ?>
<?php if(!$health['rows']): ?><tr><td colspan="9" class="empty-cell">No observations in this period.</td></tr><?php endif; ?>
</tbody></table></div></section>
