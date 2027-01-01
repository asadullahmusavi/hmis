<?php
$timeline=\App\Support\ScheduleLayout::build($entries,$isSurgery);
$route=$isSurgery?'surgeries':'appointments';
$eventName=static fn(array $event):string=>(string)($isSurgery?$event['procedure_name']:$event['patient_name']);
?>
<?php if(!$entries): ?>
    <p class="command-empty">Nothing scheduled for today.</p>
<?php else: ?>
    <div class="schedule-agenda compact-agenda" aria-label="<?=e(t('Recorded schedule'))?>">
        <?php foreach($entries as $entry): ?>
            <a class="schedule-event <?=$isSurgery?'surgery-event':''?>" data-event-status="<?=e($entry['status'])?>" href="/modules/<?=$route?>/<?=$entry['id']?>">
                <span class="event-time numeric" dir="ltr"><strong><?=e(date('H:i',strtotime($entry['starts_at'])))?></strong><small><?=e(date('H:i',strtotime($entry['ends_at'])))?><?=date('Y-m-d',strtotime($entry['ends_at']))!==date('Y-m-d',strtotime($entry['starts_at']))?' +1d':''?></small></span>
                <span class="event-block"><strong dir="auto"><?=e($eventName($entry))?></strong><small dir="auto"><?=e($isSurgery?$entry['theatre']:$entry['department'])?><?php if(!$isSurgery): ?> · <?=e($entry['clinician'])?><?php endif; ?></small></span>
                <span class="event-state"><?=badge($entry['status'])?><?=icon('chevron')?></span>
            </a>
        <?php endforeach; ?>

    </div>
    <details class="schedule-timeline-disclosure">
        <summary><?=e(t('Timeline view'))?> <?=icon('chevron')?></summary>
    <div class="timeline-scroll" tabindex="0" role="region" aria-label="<?=$isSurgery?'Surgery timeline':'Appointment timeline'?>">
        <div class="schedule-timeline tl-hours-<?=$timeline['hours']?>" dir="ltr">
            <div class="timeline-row timeline-axis">
                <span class="timeline-resource-head"><?=$isSurgery?'Theatre':'Clinician'?></span>
                <div class="timeline-track">
                    <?php for($hour=$timeline['begin'];$hour<$timeline['end'];$hour++): ?>
                        <span class="timeline-hour tl-start-<?=($hour-$timeline['begin'])*4+1?> tl-span-4"><?=sprintf('%02d:00',$hour)?></span>
                    <?php endfor; ?>
                </div>
            </div>
            <?php foreach($timeline['lanes'] as $lane): ?>
                <div class="timeline-row">
                    <div class="timeline-resource" dir="auto"><strong><?=e($lane['label'])?></strong><small><?=count($lane['entries'])?> <?=count($lane['entries'])===1?'event':'events'?></small></div>
                    <div class="timeline-track">
                        <?php foreach($lane['entries'] as $event):
                            $name=$eventName($event);
                            $tone=match($event['status']){'arrived'=>'arrived','completed'=>'completed',default=>$isSurgery?'surgery':'scheduled'};
                            $description=$name.' · '.$event['displayTime'].' · '.ucwords(str_replace('_',' ',$event['status']));
                            ?>
                            <a href="/modules/<?=$route?>/<?=$event['id']?>" class="timeline-event timeline-<?=e($tone)?> tl-start-<?=$event['start']?> tl-span-<?=$event['length']?>" aria-label="<?=e($description)?>" title="<?=e($description)?>">
                                <strong dir="auto"><?=e($name)?></strong>
                                <small><?=e($event['displayTime'])?></small>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="timeline-caption"><span><i class="timeline-key"></i>Recorded schedule</span><small>15-minute visual intervals</small></div>

    </details>

<?php endif; ?>
