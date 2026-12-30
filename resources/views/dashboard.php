<?php
use App\Support\Auth;
$firstName=trim(explode(' ',trim((string)$user['name']))[0]??'');
$greeting=match(true){(int)date('G')<12=>'Good morning',(int)date('G')<18=>'Good afternoon',default=>'Good evening'};
$canAdmit=Auth::can('admissions.write');
$canBook=Auth::can('appointments.write');
$canRegister=Auth::can('patients.write');
?>
<div class="command-center">
    <header class="command-heading">
        <div>
            <h1><?=e(t($greeting))?>, <?=e($firstName?:t('Welcome'))?></h1>
            <div class="command-date">
                <time datetime="<?=e(date('Y-m-d'))?>"><?=e(date('l, d F Y'))?></time>
                <span class="command-dot"></span><span><?=e(t($workspace['title']))?></span>
                <span class="command-dot"></span><span><?=e(t('Updated'))?> <time dir="ltr"><?=e(date('H:i'))?></time></span>
            </div>
        </div>
        <div class="heading-actions">
            <?php if(Auth::can('reports.operations')||Auth::can('reports.finance')): ?><a class="button" href="/reports?<?=e(http_build_query(['start'=>date('Y-m-d'),'end'=>date('Y-m-d'),'print'=>'1']))?>"><?=icon('print')?><?=e(t('Print daily summary'))?></a><?php endif; ?>
            <?php if (Auth::can('accounting.view')): ?><a class="button" href="/accounting"><?=icon('wallet')?>Finance</a><?php endif; ?>
            <?php if ($canBook): ?><a class="button" href="/modules/appointments/create"><?=icon('calendar')?><?=e(t('Book appointment'))?></a><?php endif; ?>
            <?php if ($canAdmit): ?>
                <a class="button <?=$canRegister?'':'primary'?>" href="/modules/admissions/create"><?=icon('bed')?><?=e(t('Admit patient'))?></a>
            <?php endif; ?>
            <?php if ($canRegister): ?>
                <a class="button primary" href="/modules/patients/create"><?=icon('plus')?><?=e(t('New patient'))?></a>
            <?php elseif (!$canAdmit): ?>
                <a class="button primary" href="/workspace"><?=icon('grid')?><?=e(t('Module directory'))?></a>
            <?php endif; ?>
        </div>
    </header>
    <nav class="workspace-jump-nav" aria-label="<?=e(t('On this page'))?>">
        <a href="#hospital-summary"><?=icon('grid')?><?=e(t('Hospital summary'))?></a>
        <a href="#attention"><?=icon('alert')?><?=e(t('Needs attention'))?></a>
        <?php if($capacity!==null||$appointments!==null||$surgery!==null): ?><a href="#daily-operations"><?=icon('calendar')?><?=e(t('Daily operations'))?></a><?php endif; ?>
        <a href="#work-queues"><?=icon('file')?><?=e(t('Work queues'))?></a>
        <?php if($activity): ?><a href="#patient-activity-chart"><?=icon('chart')?><?=e(t('Patient activity'))?></a><?php endif; ?>
    </nav>

    <?php if ($attention): ?>
        <section class="panel attention-strip" id="attention" aria-labelledby="attention-title">
            <header class="attention-strip-heading">
                <span class="attention-strip-title" id="attention-title"><?=icon('alert')?><?=e(t('Needs attention'))?> <span class="attention-number"><?=count($attention)?></span></span>
                <small><?=e(t('Recorded work queues'))?></small>
            </header>
            <div class="attention-strip-items">
                <?php foreach (array_slice($attention,0,3) as $item): ?>
                    <a class="attention-tile" href="<?=e($item['url'])?>">
                        <span class="attention-icon"><?=icon($item['icon'])?></span>
                        <span class="attention-tile-copy">
                            <strong><?=number_format($item['count'])?> · <?=e(t($item['label']))?></strong>
                            <small><?=e(t('Open queue'))?> <?=icon('chevron')?></small>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
            <?php if (count($attention)>3): ?><a class="button compact" href="#work-queues"><?=e(t('View all'))?></a><?php endif; ?>
        </section>
    <?php else: ?>
        <section class="panel attention-strip attention-clear" id="attention">
            <div><?=icon('check')?><strong><?=e(t('No outstanding items in the monitored queues'))?></strong></div>
            <a class="text-link" href="#work-queues"><?=e(t('View work queues'))?><?=icon('arrow')?></a>
        </section>
    <?php endif; ?>

    <div class="care-stage-frame"><div class="care-stage care-dashboard-stage">
    <section class="command-summary" id="hospital-summary" aria-labelledby="summary-heading">
        <div class="workspace-section-heading"><h2 id="summary-heading"><?=e(t('Hospital summary'))?></h2><span><?=e(t('Recorded hospital activity'))?></span></div>
        <div class="command-metrics">
        <?php foreach ($metrics as $metric): ?>
            <article class="panel command-metric" data-metric-kind="<?=e($metric['kind'])?>">
                <header><h2><?=icon($metric['icon'])?><?=e(t($metric['label']))?></h2><a class="small-link" href="<?=e($metric['url'])?>"><?=e(t('View'))?><?=icon('chevron')?></a></header>
                <div class="metric-content">
                    <div class="metric-data">
                        <div class="metric-value numeric"><strong><?=e($metric['value'])?></strong><?php if($metric['unit']!==''): ?><span><?=e($metric['unit'])?></span><?php endif; ?></div>
                        <p><?=e($metric['detail'])?></p>
                    </div>
                    <?php if ($metric['kind']==='capacity' && $capacity): ?>
                        <?php $percent=$capacity['total']?round(100*$capacity['occupied']/$capacity['total'],1):0; $segments=16; ?>
                        <svg class="metric-gauge segmented-gauge" viewBox="0 0 108 70" role="img" aria-label="<?=e($percent.'% occupied; '.$capacity['available'].' available beds')?>">
                            <?php for($i=0;$i<$segments;$i++):$angle=pi()+($i+.5)*pi()/$segments;$x1=54+36*cos($angle);$y1=59+36*sin($angle);$x2=54+46*cos($angle);$y2=59+46*sin($angle); ?>
                                <line x1="<?=round($x1,2)?>" y1="<?=round($y1,2)?>" x2="<?=round($x2,2)?>" y2="<?=round($y2,2)?>" stroke="<?=$i<round($segments*$percent/100)?'#006786':'#e2e8f0'?>" stroke-width="5" stroke-linecap="round"/>
                            <?php endfor; ?>
                            <text x="54" y="47" text-anchor="middle" class="gauge-value"><?=number_format($capacity['available'])?></text>
                            <text x="54" y="59" text-anchor="middle" class="gauge-label">AVAILABLE</text>
                        </svg>
                    <?php elseif ($metric['kind']==='appointments' && $appointments): ?>
                        <div class="metric-breakdown">
                            <?php foreach (['arrived'=>'Arrived','scheduled'=>'Scheduled','completed'=>'Completed'] as $status=>$label): ?>
                                <div><span class="mini-status mini-<?=e($status)?>"></span><span><?=e(t($label))?></span><b class="numeric"><?=$appointments[$status]?></b></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if ($metric['kind']==='finance'): ?><span class="metric-foot"><?=icon('shield')?><?=e(t('Recorded transactions'))?></span><?php endif; ?>
            </article>
        <?php endforeach; ?>
        </div>
    </section>
    <?php require ROOT.'/resources/views/partials/care-dashboard-stage.php'; ?>
    </div></div>

    <?php if ($capacity!==null || $appointments!==null || $surgery!==null): ?>
    <section class="command-operations-section" id="daily-operations" aria-labelledby="operations-heading">
    <div class="workspace-section-heading"><h2 id="operations-heading"><?=e(t('Daily operations'))?></h2><span><?=e(t('Kabul time'))?></span></div>
    <div class="command-operational">
        <?php if ($capacity!==null): ?>
            <section class="panel command-panel bed-overview-panel">
                <header class="command-panel-heading"><h2><?=icon('bed')?><?=e(t('Ward capacity'))?></h2><a class="small-link" href="/bed-board"><?=e(t('View all'))?><?=icon('chevron')?></a></header>
                <div class="bed-overview-content">
                    <div class="capacity-headline"><strong class="numeric"><?=$capacity['available']?></strong><div><?=e(t('Beds available now'))?><small><?=$capacity['total']?> <?=e(t('Total beds'))?></small></div></div>
                    <?php if ($capacity['total']>0): ?>
                        <svg class="capacity-segments" viewBox="0 0 100 5" preserveAspectRatio="none" role="img" aria-label="<?=e($capacity['occupied'].' '.t('Occupied').', '.$capacity['available'].' '.t('Available').', '.$capacity['cleaning'].' '.t('Cleaning').', '.$capacity['other'].' '.t('Unavailable'))?>">
                            <?php $offset=0;foreach(['occupied'=>'#006786','available'=>'#13805b','cleaning'=>'#9a6b00','other'=>'#667684'] as $key=>$color): $width=100*$capacity[$key]/$capacity['total'];if($width>0): ?>
                                <rect x="<?=e($offset)?>" y="0" width="<?=e($width)?>" height="5" fill="<?=e($color)?>"/>
                            <?php endif;$offset+=$width;endforeach; ?>
                        </svg>
                    <?php endif; ?>
                    <div class="capacity-legend">
                        <span><i class="legend-occupied"></i><?=e(t('Occupied'))?></span>
                        <span><i class="legend-available"></i><?=e(t('Available'))?></span>
                        <span><i class="legend-cleaning"></i><?=e(t('Cleaning'))?></span>
                        <?php if ($capacity['other']): ?><span><i class="legend-other"></i><?=e(t('Unavailable'))?></span><?php endif; ?>
                    </div>
                    <div class="ward-chart-heading"><span>Ward occupancy</span><a class="text-link" href="/bed-board">Bed map <?=icon('chevron')?></a></div>
                    <div class="ward-column-chart">
                        <?php foreach (array_slice($capacity['wards'],0,5) as $ward):
                            $percent=$ward['total']?round(100*$ward['occupied']/$ward['total']):0;
                            $filled=$ward['total']?(int)round(12*$ward['occupied']/$ward['total']):0; ?>
                            <a class="ward-column" href="/bed-board?ward=<?=$ward['id']?>" aria-label="<?=e($ward['name'].': '.$percent.'% occupied, '.$ward['available'].' beds available')?>">
                                <strong class="ward-column-value numeric"><?=$percent?>%</strong>
                                <svg class="ward-column-bars" viewBox="0 0 24 76" aria-hidden="true">
                                    <?php for($i=0;$i<12;$i++): ?><rect x="3" y="<?=2+$i*6?>" width="18" height="3.5" rx="1.1" fill="<?=$i>=12-$filled?'#006786':'#e5eaf1'?>"/><?php endfor; ?>
                                </svg>
                                <strong class="ward-column-name" dir="auto"><?=e($ward['name'])?></strong><small><?=$ward['available']?> free</small>
                            </a>
                        <?php endforeach; ?>
                        <?php if (!$capacity['wards']): ?><p class="command-empty">No wards recorded yet.</p><?php endif; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($appointments!==null): ?>
            <section class="panel command-panel care-queue-panel">
                <header class="command-panel-heading"><h2><?=icon('patients')?><?=e(t('Today’s care queue'))?></h2><a class="small-link" href="/modules/appointments?today=1"><?=e(t('View all'))?><?=icon('chevron')?></a></header>
                <div class="queue-overview">
                    <div class="queue-label"><span class="mini-status mini-arrived"></span><?=e(t('Checked in'))?> <strong class="numeric"><?=$appointments['arrived']?></strong><span class="mini-status mini-scheduled"></span><?=e(t('Scheduled'))?> <strong class="numeric"><?=$appointments['scheduled']?></strong></div>
                    <?php foreach ($appointments['queue'] as $i=>$entry): ?>
                        <a class="command-queue-row" href="/modules/appointments/<?=$entry['id']?>">
                            <span class="queue-avatar avatar-tone-<?=$i%3?>"><?=e(initial($entry['patient_name']))?></span>
                            <span class="queue-person"><strong dir="auto"><?=e($entry['patient_name'])?></strong><small dir="auto"><?=e($entry['clinician'])?> · <span dir="ltr"><?=e($entry['mrn'])?></span></small></span>
                            <span class="queue-time"><time dir="ltr" class="numeric"><?=e(date('H:i',strtotime($entry['starts_at'])))?></time><?=badge($entry['status'])?></span>
                        </a>
                    <?php endforeach; ?>
                    <?php if (!$appointments['queue']): ?><p class="command-empty"><?=e(t('No appointments are waiting in today’s queue.'))?></p><?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($appointments!==null || $surgery!==null): ?>
            <section class="panel command-panel schedule-panel">
                <header class="command-panel-heading"><h2><?=icon('calendar')?><?=e(t('Today’s schedule'))?></h2><a class="small-link" href="<?=$appointments!==null?'/modules/appointments?today=1':'/modules/surgeries'?>"><?=e(t('View all'))?><?=icon('chevron')?></a></header>
                <div class="schedule-content">
                    <div class="schedule-date"><span><?=icon('clock')?><?=e(date('D, d M'))?></span><span><?=e(t('Kabul time'))?></span></div>
                    <?php
                    $scheduleGroups=[];
                    if($appointments!==null)$scheduleGroups['Appointments']=$appointments['schedule'];
                    if($surgery!==null)$scheduleGroups['Surgery schedule']=$surgery;
                    ?>
                    <div class="schedule-tabs" data-schedule-tabs hidden role="group" aria-label="<?=e(t('Today’s schedule'))?>">
                        <?php foreach(array_keys($scheduleGroups) as $i=>$label): ?><button type="button" data-schedule-select="<?=$i?>" aria-pressed="<?=$i===0?'true':'false'?>"><?=e(t($label))?></button><?php endforeach; ?>
                    </div>
                    <?php $tab=0;foreach($scheduleGroups as $label=>$entries): ?>
                        <div class="schedule-list" data-schedule-group="<?=$tab++?>">
                            <h3 class="schedule-group-label"><?=e(t($label))?></h3>
                            <?php
                            $isSurgery=$label==='Surgery schedule';
                            require ROOT.'/resources/views/partials/schedule-timeline.php';
                            ?>
                            <a class="text-link schedule-more" href="<?=$label==='Appointments'?'/modules/appointments?today=1':'/modules/surgeries'?>"><?=e(t($label))?> <?=icon('arrow')?></a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    </div></section>
    <?php endif; ?>

    <?php if($staffOverview!==null): ?>
        <div class="clinical-operations-grid">
            <?php require ROOT.'/resources/views/clinical/staff-departments.php'; ?>
            <section class="panel clinical-panel">
                <header class="panel-heading"><div><h2><?=icon('alert')?> Operational attention</h2><p>Recorded queues requiring follow-up, not clinical severity scores.</p></div></header>
                <div class="clinical-attention-list">
                    <?php foreach($attention as $item): ?><a href="<?=e($item['url'])?>" class="clinical-attention-row"><span class="icon-tile soft"><?=icon($item['icon'])?></span><span><strong><?=e(t($item['label']))?></strong><small>Open the relevant work queue</small></span><b class="numeric"><?=number_format($item['count'])?></b><?=icon('chevron')?></a><?php endforeach; ?>
                    <?php if(!$attention): ?><p class="empty-inline">No outstanding items in the monitored queues. This does not certify clinical safety.</p><?php endif; ?>
                </div>
            </section>
        </div>
    <?php endif; ?>
    <div class="command-secondary">
        <section class="panel command-panel task-panel" id="work-queues">
            <header class="command-panel-heading"><h2><?=icon('grid')?><?=e(t('Work queues'))?></h2><a class="small-link" href="/workspace"><?=e(t('Module directory'))?><?=icon('chevron')?></a></header>
            <div class="task-list">
                <?php
                // Include any extra monitored queues without hiding them behind an
                // inert “see all”. Deduplicate by the real destination URL.
                $tasks=$workspace['tasks'];$known=array_column($tasks,'url');
                foreach($attention as $item)if(!in_array($item['url'],$known,true)){$tasks[]=$item+['module'=>''];$known[]=$item['url'];}
                ?>
                <?php foreach($tasks as $task): ?>
                    <a class="task-row" href="<?=e($task['url'])?>"><span class="task-icon"><?=icon($task['icon'])?></span><span><strong><?=e(t($task['label']))?></strong><?php if(!empty($task['module'])): ?><small><?=e(t($task['module']))?></small><?php endif; ?></span><b class="numeric"><?=number_format($task['count'])?></b><?=icon('chevron')?></a>
                <?php endforeach; ?>
                <?php if(!$tasks): ?><p class="command-empty"><?=e(t('Open your assigned modules.'))?></p><?php endif; ?>
            </div>
            <p class="panel-note"><?=e(t('Counts reflect recorded workflow status, not clinical urgency.'))?></p>
        </section>
        <?php if($activity): ?>
            <section class="panel command-panel activity-overview" id="patient-activity-chart">
                <header class="command-panel-heading"><h2><?=icon('chart')?><?=e(t('Patient activity'))?></h2><span class="small-link"><?=e(t('Last 7 days'))?></span></header>
                <div class="activity-summary"><strong class="numeric"><?=array_sum(array_column($activity,'count'))?></strong><span><?=e(t('Recorded encounters'))?></span></div>
                <?php $max=max(1,max(array_column($activity,'count'))); ?>
                <svg class="activity-bars" viewBox="0 0 350 120" role="img" aria-label="<?=e(implode(', ',array_map(fn($a)=>$a['label'].' '.$a['count'],$activity)))?>">
                    <line x1="9" x2="341" y1="93" y2="93" stroke="#e2e7ee"/>
                    <?php foreach($activity as $i=>$day): $h=70*$day['count']/$max;$x=16+$i*48; ?>
                        <?php if($h>0): ?><rect x="<?=$x?>" y="<?=93-$h?>" width="30" height="<?=$h?>" rx="4" fill="<?=$i===6?'#006786':'#66b8d0'?>"/><?php endif; ?>
                        <text x="<?=$x+15?>" y="<?=max(10,87-$h)?>" text-anchor="middle" class="chart-count"><?=$day['count']?></text>
                        <text x="<?=$x+15?>" y="111" text-anchor="middle" class="chart-day"><?=e($day['label'])?></text>
                    <?php endforeach; ?>
                </svg>
            </section>
        <?php endif; ?>
    </div>
</div>
