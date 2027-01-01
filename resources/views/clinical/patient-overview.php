<?php
use App\Support\Auth;
$po=$patientOverview;
?>
<div class="clinical-patient-overview">
<nav class="clinical-tabs" aria-label="Patient workspace">
    <a href="/modules/patients/<?=$id?>" aria-current="page">Overview</a>
    <?php if(Auth::can('vitals.view')): ?><a href="/modules/patients/<?=$id?>/health"><?=icon('heart')?>Health overview</a><?php endif; ?>
    <?php foreach(['encounters'=>'Patient visits','appointments'=>'Appointments','prescriptions'=>'Medications','labs'=>'Lab results','radiology'=>'Imaging','notes'=>'Notes','invoices'=>'Billing'] as $section=>$label):if(!isset($po['counts'][$section]))continue;?><a href="/modules/<?=$section?>?patient_id=<?=$id?>"><?=e($label)?> <span class="clinical-tab-count"><?=$po['counts'][$section]?></span></a><?php endforeach; ?>
    <a href="#patient-record-details">Details</a><a href="#patient-activity">Activity</a>
</nav>
<?php if(array_key_exists('admission',$po)||array_key_exists('encounter',$po)||array_key_exists('nextAppointment',$po)): ?>
<section class="panel clinical-panel clinical-care-context">
    <header class="panel-heading"><div><h2><?=icon('patients')?> Care context</h2><p>Current admission and most recent documented care information</p></div></header>
    <div class="clinical-context-grid">
        <?php if(array_key_exists('admission',$po)):$ad=$po['admission']; ?>
        <div><span>Admission</span><strong><?=$ad?'Admitted':'No active admission recorded'?></strong><?php if($ad): ?><small><?=e($ad['admitted_at'])?></small><a class="text-link" href="/modules/admissions/<?=$ad['id']?>">Open admission</a><?php endif; ?></div>
        <?php if($ad): ?><div><span>Attending clinician</span><strong dir="auto"><?=e($ad['doctor_name'])?></strong><small>Recorded on active admission</small></div>
        <?php if(isset($ad['bed'])||isset($ad['ward'])): ?><div><span>Ward / bed</span><strong><?=e(implode(' · ',array_filter([$ad['ward']??null,$ad['bed']??null])))?></strong></div><?php endif; ?><?php endif; ?>
        <?php endif; ?>
        <?php if(array_key_exists('encounter',$po)):$enc=$po['encounter']; ?><div><span>Most recent encounter</span><strong><?=e($enc['clinician']??'Not recorded')?></strong><?php if($enc): ?><small><?=e($enc['created_at'])?> · <?=e($enc['status'])?></small><a class="text-link" href="/modules/encounters/<?=$enc['id']?>">Open encounter</a><?php endif; ?></div><?php if($enc&&$enc['diagnosis']!==null&&$enc['diagnosis']!==''): ?><div><span>Documented diagnosis</span><strong dir="auto"><?=e($enc['diagnosis'])?></strong><small>From the most recent encounter</small></div><?php endif; ?><?php endif; ?>
        <?php if(array_key_exists('nextAppointment',$po)):$next=$po['nextAppointment']; ?><div><span>Next scheduled appointment</span><strong><?=e($next['starts_at']??'None scheduled')?></strong><?php if($next): ?><small><?=e($next['clinician'])?></small><a class="text-link" href="/modules/appointments/<?=$next['id']?>">Appointment details</a><?php endif; ?></div><?php endif; ?>
    </div>
</section>
<?php endif; ?>
<div class="clinical-operations-grid clinical-patient-panels">
    <?php if(array_key_exists('latestVitals',$po)): $vitalRow=$po['latestVitals']; ?>
    <section class="panel clinical-panel"><header class="panel-heading"><div><h2><?=icon('heart')?> Latest recorded vitals</h2><p><?=e($vitalRow['recorded_at']??'No measurements recorded')?> · Kabul</p></div><a class="button compact" href="/modules/patients/<?=$id?>/health">Health overview</a></header>
        <?php require ROOT.'/resources/views/clinical/_vital-values.php'; ?>
        <p class="panel-note">Values come from the same measurement record. A dash means not recorded; no clinical assessment is inferred.</p>
    </section><?php endif; ?>
    <?php if(isset($po['billing'])):$bill=$po['billing']; ?>
    <section class="panel clinical-panel"><header class="panel-heading"><div><h2><?=icon('wallet')?> Patient billing</h2><p><?=e($bill['invoice_count'])?> nonvoid invoice records · AFN</p></div><a class="button compact" href="/modules/invoices?patient_id=<?=$id?>">Invoices</a></header>
        <div class="clinical-context-grid clinical-billing-grid"><?php foreach(['Billed'=>(int)$bill['billed'],'Paid'=>(int)$bill['paid'],'Outstanding'=>(int)$bill['billed']-(int)$bill['paid']] as $label=>$value): ?><div><span><?=e($label)?></span><strong class="numeric"><?=e(money($value))?></strong></div><?php endforeach; ?></div><p class="panel-note">Operational invoice balances, not the posted accounting ledger.</p>
    </section><?php endif; ?>
</div>
</div>
