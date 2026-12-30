<?php
$record=$vitalRow??null;
$val=static fn($key)=>isset($record[$key])?(string)$record[$key]:'—';
$bp=isset($record['systolic'])||isset($record['diastolic'])?$val('systolic').'/'.$val('diastolic'):'—';
?>
<div class="clinical-vitals-grid">
<?php foreach([['Pulse',$val('pulse_bpm'),'bpm'],['Blood pressure',$bp,'mmHg'],['Oxygen saturation',$val('spo2'),'%'],['Temperature',$val('temperature_c'),'°C'],['Respirations',$val('respirations'),'/min'],['Weight',$val('weight_kg'),'kg'],['Height',$val('height_cm'),'cm']] as [$label,$value,$unit]): ?>
    <div class="clinical-vital"><span><?=e($label)?></span><strong class="numeric" dir="ltr"><?=e($value)?><?php if($value!=='—'): ?><small><?=e($unit)?></small><?php endif; ?></strong></div>
<?php endforeach; ?>
</div>
