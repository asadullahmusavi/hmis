<?php
// A neutral dial is decorative, not a threshold or risk measure.
$pulseLatest=$health['latest']['pulse_bpm']??null;
$pulseRows=array_values(array_filter($health['rows'],static fn($r)=>isset($r['pulse_bpm'])&&is_numeric($r['pulse_bpm'])));
$pulseValues=array_map(static fn($r)=>(float)$r['pulse_bpm'],$pulseRows);
$pulseMin=$pulseValues?min($pulseValues):null;$pulseMax=$pulseValues?max($pulseValues):null;
?>
<section class="panel clinical-panel reference-pulse" aria-labelledby="pulse-title">
    <header class="panel-heading"><div><h2 id="pulse-title"><?=e(t('Pulse rate'))?></h2><p><?=e(t('Latest recorded value'))?></p></div><?=icon('heart')?></header>
    <div class="reference-pulse-body">
        <svg class="reference-pulse-gauge" viewBox="0 0 280 150" aria-hidden="true">
        <?php for($i=0;$i<60;$i++):$angle=pi()+($i+.5)*pi()/60;$x1=140+112*cos($angle);$y1=135+112*sin($angle);$x2=140+126*cos($angle);$y2=135+126*sin($angle); ?>
          <line x1="<?=round($x1,2)?>" y1="<?=round($y1,2)?>" x2="<?=round($x2,2)?>" y2="<?=round($y2,2)?>" stroke="#91b7c4" stroke-width="3.3" stroke-linecap="round"/>
        <?php endfor; ?>
        </svg>
        <div class="reference-pulse-value"><strong dir="ltr"><?=e($pulseLatest??'—')?><?php if($pulseLatest!==null): ?> <small>bpm</small><?php endif; ?></strong><span><?=e($health['latest']['recorded_at']??'No observation recorded')?></span></div>
    </div>
    <div class="reference-pulse-range"><span><?=e(t('Observed minimum'))?> <b dir="ltr"><?=e($pulseMin??'—')?></b></span><span><?=e(t('Observed maximum'))?> <b dir="ltr"><?=e($pulseMax??'—')?></b></span></div>
    <p class="panel-note"><?=e(t('Recorded measurement only. The dial is decorative; it does not indicate a clinical range or risk.'))?></p>
</section>
