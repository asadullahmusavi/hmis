<?php
use App\Support\Auth;
// These are presentation priorities, not a new clinical triage rule.
// Recorded critical flags always come first when the role can view them.
$role=$user['role']??'';
$queuePreference=match($role){
    'cashier','accountant','finance_controller'=>['/modules/invoices?status=unpaid','/modules/invoices?status=partial'],
    'nurse'=>['/modules/appointments?today=1&status=arrived','/bed-board?state=cleaning'],
    'radiology'=>['/modules/radiology?status=resulted'],
    'pharmacist'=>['/modules/prescriptions?status=prescribed'],
    'manager'=>['/bed-board?state=cleaning','/modules/invoices?status=unpaid'],
    default=>['/modules/appointments?today=1&status=arrived','/modules/labs?status=resulted&flag=other'],
};
$rank=static function(array $item)use($queuePreference):int {
    if($item['tone']==='critical')return 0;
    $position=array_search($item['url'],$queuePreference,true);
    if($position!==false)return 1+$position;
    return $item['tone']==='action'?10:20;
};
$orderedAttention=$attention;
usort($orderedAttention,static fn($a,$b)=>$rank($a)<=>$rank($b));
$priorityAttention=array_slice($orderedAttention,0,3);
$secondaryAttention=array_slice($orderedAttention,3);
?>
<div class="command-center">
    <header class="command-heading command-priority-toolbar">
        <div class="command-intro">
            <h1><?=e(t('Command center'))?></h1>
            <p class="command-caption"><?=e(t($workspace['title']))?></p>
            <span class="sr-only"><?=e(t($workspace['title']))?> · <?=e(t('As of').' '.date('d F Y H:i').' · '.t('Kabul time'))?></span>
        </div>
        <div class="command-action-zone" role="group" aria-label="<?=e(t('Quick actions'))?>">
            <?php
            $actions=[];
            $actionDefinitions=[
                ['patients','New patient','plus'],['admissions','Admit patient','bed'],
                ['appointments','Book appointment','calendar'],['payments','Record payment','wallet'],
                ['invoices','Create invoice','file'],['labs','New lab order','lab'],
                ['radiology','New imaging order','scan'],['prescriptions','New prescription','pill'],
                ['vitals','Record vital signs','heart']
            ];
            // Select a short, role-appropriate action list; no permissions are granted here.
            $preferred=match($user['role']??''){
                'cashier'=>['payments','invoices'],'nurse'=>['vitals','admissions'],'lab'=>['labs'],
                'radiology'=>['radiology'],'doctor'=>['appointments','prescriptions','vitals'],
                default=>[],
            };
            if($preferred)usort($actionDefinitions,static function($a,$b)use($preferred){
                $rank=static fn($v)=>in_array($v[0],$preferred,true)?array_search($v[0],$preferred,true):count($preferred);
                return $rank($a)<=>$rank($b);
            });
            foreach($actionDefinitions as [$module,$label,$symbol])if(Auth::can($module.'.write')&&Auth::can($module.'.view'))
                $actions[]=['/modules/'.$module.'/create',$label,$symbol];
            // Only the essential role-scoped actions appear in the toolbar.
            if(!$actions)$actions[]=['/workspace','Module directory','grid'];
            $actionShort=['Admit patient'=>'Admit','Book appointment'=>'Book visit','Record payment'=>'Payment','Create invoice'=>'Invoice','Record vital signs'=>'Vitals','New lab order'=>'Lab order','New imaging order'=>'Imaging order','New prescription'=>'Prescription'];
            ?>
            <div class="heading-actions">
                <?php foreach(array_slice($actions,0,3) as $i=>[$href,$label,$symbol]): ?><a class="button <?=$i===0?'primary':''?>" href="<?=e($href)?>" title="<?=e(t($label))?>" aria-label="<?=e(t($label))?>"><?=icon($symbol)?><?=e(t($actionShort[$label]??$label))?></a><?php endforeach; ?>
            </div>
        </div>
        <section class="attention-strip <?=$priorityAttention?'':'attention-clear'?>" id="attention" aria-labelledby="attention-title">
        <h2 class="attention-strip-title" id="attention-title"><?=icon($priorityAttention?'alert':'check')?><?=e(t('Needs attention'))?></h2>
        <span class="sr-only" id="attention-description"><?=e(t('Recorded queues, not a clinical urgency ranking.'))?></span>
        <?php if($priorityAttention):
        $renderQueue=static function(array $item):void { ?>
        <a class="attention-tile" data-queue-tone="<?=e($item['tone'])?>" href="<?=e($item['url'])?>" title="<?=e(t($item['label']))?>" aria-label="<?=e(t($item['label']).': '.number_format($item['count']))?>">
            <span class="attention-icon"><?=icon($item['icon'])?></span><span class="attention-tile-copy"><strong><?=e(t($item['short']??$item['label']))?></strong></span><b class="priority-count numeric" dir="ltr"><?=number_format($item['count'])?></b>
        </a>
        <?php }; ?>
        <div class="attention-strip-items attention-single-row" data-attention-count="<?=count($priorityAttention)?>" role="group" aria-labelledby="attention-title" aria-describedby="attention-description"><?php foreach($priorityAttention as $item)$renderQueue($item); ?></div>
        <?php else: ?><p class="attention-empty" aria-label="<?=e(t('No outstanding items in the monitored queues'))?>"><?=e(t('All clear'))?></p><?php endif; ?>
        </section>
    </header>
    <section class="command-summary" id="hospital-summary" aria-labelledby="summary-heading">
        <div class="workspace-section-heading crux-summary">
            <div class="crux-summary-copy">
                <h2 id="summary-heading"><?=e(t('Hospital summary'))?></h2>
                <p class="crux-summary-description"><?=e(t('Recorded hospital activity'))?></p>
            </div>
            <div class="crux-summary-date">
                <span class="crux-summary-date-icon" aria-hidden="true"><?=icon('calendar')?></span>
                <div><span><?=e(t('As of'))?> · <?=e(t('Kabul time'))?></span><time datetime="<?=e(date('c'))?>" dir="ltr"><?=e(date('d M Y · H:i'))?></time></div>
            </div>
        </div>
        <div class="command-metrics" data-metric-count="<?=count($metrics)?>">
        <?php foreach($metrics as $metric): ?>
            <article class="panel command-metric" data-metric-kind="<?=e($metric['kind'])?>">
                <?php if(!empty($metric['comparison'])) require ROOT.'/resources/views/partials/metric-comparison.php'; ?>
                <header><h2><?=icon($metric['icon'])?><span><?=e(t($metric['label']))?></span></h2><a class="small-link" aria-label="<?=e(t('View').' '.t($metric['label']))?>" href="<?=e($metric['url'])?>"><?=icon('arrow')?></a></header>
                <div class="metric-content"><div class="metric-data"><div class="metric-value numeric"><strong><?=e($metric['value'])?></strong><?php if($metric['unit']!==''): ?><span><?=e($metric['unit'])?></span><?php endif; ?></div><p><?=e($metric['detail'])?></p><?php if(!empty($metric['comparison'])): ?><span class="metric-comparison-caption"><?=e(t($metric['comparison']['kind']==='distribution'?'Current bed distribution':'7-day comparison'))?></span><?php endif; ?></div></div>
            </article>
        <?php endforeach; ?>
        <?php if(!$metrics): ?><p class="muted"><?=e(t('Open your assigned modules.'))?></p><?php endif; ?>
        </div>
    </section>
    <nav class="workspace-jump-nav" aria-label="<?=e(t('On this page'))?>">
        <a href="#hospital-summary"><?=icon('grid')?><?=e(t('Hospital summary'))?></a>
        <?php if($activity||$appointments!==null||$surgery!==null): ?><a href="#daily-operations"><?=icon('calendar')?><?=e(t('Daily operations'))?></a><?php endif; ?>
        <a href="#work-queues"><?=icon('file')?><?=e(t('Work queues'))?></a>
        <?php if($activity): ?><a href="#patient-activity-chart"><?=icon('chart')?><?=e(t('Patient activity'))?></a><?php endif; ?>
    </nav>

    <?php if ($activity || $appointments!==null || $surgery!==null): ?>
    <section class="command-operations-section" id="daily-operations" aria-labelledby="operations-heading">
    <div class="workspace-section-heading"><h2 id="operations-heading"><?=e(t('Daily operations'))?></h2><div class="operations-heading-actions"><span><?=e(t('Kabul time'))?></span><button type="button" class="button compact" data-dashboard-collapse-all hidden data-expand="<?=e(t('Expand sections'))?>" data-collapse="<?=e(t('Collapse sections'))?>"><?=icon('chevron')?><span data-collapse-label><?=e(t('Collapse sections'))?></span></button></div></div>
    <div class="command-operational">
        <?php if ($appointments!==null): ?>
            <details open class="panel command-panel care-queue-panel dashboard-collapse" id="daily-care-queue">
                <summary class="command-panel-heading"><h2><?=icon('patients')?><?=e(t('Today’s care queue'))?></h2><span class="dashboard-summary-meta"><span class="numeric"><?=$appointments['arrived']+$appointments['scheduled']?></span> <?=e(t('Waiting'))?> <?=icon('chevron')?></span></summary>
                <div class="queue-overview">
                    <div class="queue-overview-heading"><div class="queue-label"><span class="mini-status mini-arrived"></span><?=e(t('Checked in'))?> <strong class="numeric"><?=$appointments['arrived']?></strong><span class="mini-status mini-scheduled"></span><?=e(t('Scheduled'))?> <strong class="numeric"><?=$appointments['scheduled']?></strong></div><a class="small-link" href="/modules/appointments?today=1"><?=e(t('View all'))?><?=icon('arrow')?></a></div>
                    <?php foreach (array_slice($appointments['queue'],0,4) as $i=>$entry): ?>
                        <a class="command-queue-row" href="/modules/appointments/<?=$entry['id']?>">
                            <span class="queue-avatar avatar-tone-<?=$i%3?>"><?=e(initial($entry['patient_name']))?></span>
                            <span class="queue-person"><strong dir="auto"><?=e($entry['patient_name'])?></strong><small dir="auto"><?=e($entry['clinician'])?> · <span dir="ltr"><?=e($entry['mrn'])?></span></small></span>
                            <span class="queue-time"><time dir="ltr" class="numeric"><?=e(date('H:i',strtotime($entry['starts_at'])))?></time><?=badge($entry['status'])?></span>
                        </a>
                    <?php endforeach; ?>
                    <?php if($appointments['arrived']+$appointments['scheduled']>4): ?><p class="panel-note"><?=e(t('More patients are listed in the full queue.'))?></p><?php endif; ?>
                    <?php if (!$appointments['queue']): ?><p class="command-empty"><?=e(t('No appointments are waiting in today’s queue.'))?></p><?php endif; ?>
                </div>
            </details>
        <?php endif; ?>

        <?php if($activity): ?>
            <details open class="panel command-panel activity-overview dashboard-collapse" id="patient-activity-chart">
                <summary class="command-panel-heading">
                    <h2><?=icon('chart')?><?=e(t('Patient activity'))?></h2>
                    <span class="dashboard-summary-meta"><span class="numeric"><?=array_sum(array_column($activity,'count'))?></span> <?=e(t('Last 7 days'))?> <?=icon('chevron')?></span>
                </summary>
                <div class="activity-content">
                    <div class="activity-summary"><div><strong class="numeric"><?=array_sum(array_column($activity,'count'))?></strong><span><?=e(t('Recorded encounters'))?></span></div><?php if(Auth::can('encounters.view')): ?><a class="small-link" href="/modules/encounters"><?=e(t('View all'))?><?=icon('arrow')?></a><?php endif; ?></div>
                    <?php $max=max(1,max(array_column($activity,'count'))); ?>
                    <svg class="activity-bars" viewBox="0 0 350 120" role="img" aria-label="<?=e(implode(', ',array_map(fn($a)=>$a['label'].' '.$a['count'],$activity)))?>">
                        <?php foreach([30,60,93] as $y): ?><line x1="9" x2="341" y1="<?=$y?>" y2="<?=$y?>" stroke="#e5ebe7" stroke-dasharray="3 4"/><?php endforeach; ?>
                        <?php foreach($activity as $i=>$day): $h=70*$day['count']/$max;$x=16+$i*48; ?>
                            <?php if($h>0): ?><rect class="activity-bar <?=$i===6?'activity-bar-current':''?>" x="<?=$x?>" y="<?=93-$h?>" width="30" height="<?=$h?>" rx="5"/><?php endif; ?>
                            <text x="<?=$x+15?>" y="<?=max(10,87-$h)?>" text-anchor="middle" class="chart-count"><?=$day['count']?></text>
                            <text x="<?=$x+15?>" y="111" text-anchor="middle" class="chart-day"><?=e(t($day['label']))?></text>
                        <?php endforeach; ?>
                    </svg>
                    <p class="activity-footnote"><?=e(t('Visits recorded by day (Kabul).'))?> · <?=e(t('Today is partial.'))?></p>
                </div>
            </details>
        <?php endif; ?>

        <?php if ($appointments!==null || $surgery!==null): ?>
            <details open class="panel command-panel schedule-panel dashboard-collapse" id="daily-schedule">
                <summary class="command-panel-heading"><h2><?=icon('calendar')?><?=e(t('Today’s schedule'))?></h2><span class="dashboard-summary-meta"><?=e(date('D, d M'))?> <?=icon('chevron')?></span></summary>
                <div class="schedule-content">
                    <div class="schedule-date"><span><?=icon('clock')?><?=e(t('Kabul time'))?></span><a class="small-link" href="<?=$appointments!==null?'/modules/appointments?today=1':'/modules/surgeries'?>"><?=e(t('View all'))?><?=icon('arrow')?></a></div>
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
            </details>
        <?php endif; ?>

    </div></section>
    <?php endif; ?>

    <div class="command-secondary">
        <details class="panel command-panel task-panel secondary-dashboard-panel" id="work-queues">
            <summary class="command-panel-heading"><h2><?=icon('grid')?><?=e(t('Work queues'))?></h2><span><?=e(t('Show details'))?> <?=icon('chevron')?></span></summary>
            <div class="task-list">
                <?php
                // Keep every omitted nonempty queue accessible below the fold,
                // without duplicating the buttons in the compact toolbar.
                $known=array_column($attention,'url');
                if(in_array('/modules/labs?status=resulted&flag=critical',$known,true)||in_array('/modules/labs?status=resulted&flag=other',$known,true))$known[]='/modules/labs?status=resulted';
                $tasks=[...$secondaryAttention,...array_values(array_filter($workspace['tasks'],static fn($task)=>!in_array($task['url'],$known,true)))];
                ?>
                <?php foreach($tasks as $task): ?>
                    <a class="task-row" href="<?=e($task['url'])?>"><span class="task-icon"><?=icon($task['icon'])?></span><span><strong><?=e(t($task['label']))?></strong><?php if(!empty($task['module'])): ?><small><?=e(t($task['module']))?></small><?php endif; ?></span><b class="numeric"><?=number_format($task['count'])?></b><?=icon('chevron')?></a>
                <?php endforeach; ?>
                <?php if(!$tasks): ?><p class="command-empty"><?=e(t('Open your assigned modules.'))?></p><?php endif; ?>
            </div>
            <p class="panel-note"><?=e(t('Counts reflect recorded workflow status, not clinical urgency.'))?> <a class="text-link" href="/workspace"><?=e(t('Module directory'))?></a>
                <?php if(Auth::can('reports.operations')||Auth::can('reports.finance')): ?> · <a class="text-link" href="/reports?<?=e(http_build_query(['start'=>date('Y-m-d'),'end'=>date('Y-m-d'),'print'=>'1']))?>"><?=e(t('Print daily summary'))?></a><?php endif; ?></p>
        </details>
    </div>

</div>
