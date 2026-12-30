<?php
// Real historical samples only: no synthetic waveform, interpolation,
// diagnostic classification or reference-range inference. The latest value
// is independent of the selected period. Blood pressure plot is systolic only.
$latestRecord=$health['latest']??null;
$valueFor=static fn($key)=>isset($latestRecord[$key])?(string)$latestRecord[$key]:'—';
$pressure=isset($latestRecord['systolic'])||isset($latestRecord['diastolic'])?$valueFor('systolic').'/'.$valueFor('diastolic'):'—';
$measureCards=[
    ['pulse_bpm','Pulse',$valueFor('pulse_bpm'),'bpm','heart'],
    ['systolic','Blood pressure',$pressure,'mmHg','heart'],
    ['spo2','Oxygen saturation',$valueFor('spo2'),'%','heart'],
    ['temperature_c','Temperature',$valueFor('temperature_c'),'°C','heart'],
    ['respirations','Respirations',$valueFor('respirations'),'/min','heart'],
    ['weight_kg','Weight',$valueFor('weight_kg'),'kg','patients'],
    ['height_cm','Height',$valueFor('height_cm'),'cm','patients'],
];
$timeFrom=strtotime($health['from']);
$timeThrough=strtotime($health['through']);
?>
<div class="clinical-vitals-grid care-vitals-grid">
    <?php foreach($measureCards as [$field,$label,$value,$unit,$symbol]):
        $points=[];
        foreach($health['rows'] as $observation) {
            if(isset($observation[$field])&&is_numeric($observation[$field])) {
                $points[]=['at'=>$observation['recorded_at'],'value'=>(float)$observation[$field]];
            }
        }
        $plotLabel=$field==='systolic'?'Systolic blood pressure':$label;
    ?>
    <div class="clinical-vital care-vital-card">
        <div class="care-vital-label"><span class="care-vital-icon" aria-hidden="true"><?=icon($symbol)?></span><span><?=e(t($label))?></span></div>
        <strong class="numeric" dir="ltr"><?=e($value)?><?php if($value!=='—'): ?><small><?=e($unit)?></small><?php endif; ?></strong>
        <?php if($points):
            $values=array_column($points,'value');$low=min($values);$high=max($values);
            $min=$low;$max=$high;if($max===$min){$min-=1;$max+=1;}
            $chartX=static fn($at)=>round(6+max(0,min(1,(strtotime($at)-$timeFrom)/max(1,$timeThrough-$timeFrom)))*108,2);
            $chartY=static fn($v)=>round(5+(1-($v-$min)/($max-$min))*37,2);
        ?>
        <svg data-care-mini-plot class="care-mini-plot" viewBox="0 0 120 48" role="img" aria-label="<?=e($plotLabel.': '.count($points).' recorded measurements, observed range '.$low.'–'.$high.' '.$unit.'.')?>"><path d="M4 44H116 M4 24H116 M4 4H116" fill="none" stroke="#d8e4ef" stroke-width="1"/>
            <?php foreach($points as $point): ?><circle cx="<?=$chartX($point['at'])?>" cy="<?=$chartY($point['value'])?>" r="2.3" fill="#2048ce"><title><?=e($point['at'].': '.$point['value'].' '.$unit)?></title></circle><?php endforeach; ?>
        </svg>
        <small class="care-mini-caption"><?=e($field==='systolic'?'Systolic · ':'')?><?=count($points)?> <?=e(t('recorded measurements'))?></small>
        <?php else: ?><small class="care-mini-caption care-mini-empty"><?=e(t('No measurements in this period'))?></small><?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
