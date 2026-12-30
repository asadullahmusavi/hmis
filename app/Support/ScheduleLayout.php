<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Read-only timeline geometry for the current Kabul calendar day.
 * Every event keeps its exact recorded start/end time. Visual blocks are
 * rounded out to 15-minute slots; overlapping blocks get separate lanes.
 */
final class ScheduleLayout
{
    public static function build(array $entries,bool $surgery): array
    {
        $dayStart=strtotime(date('Y-m-d').' 00:00:00');
        $beginHour=8;
        $endHour=16;
        $resources=[];

        foreach($entries as $entry) {
            $startTime=strtotime($entry['starts_at']);
            $endTime=strtotime($entry['ends_at']);
            if($startTime===false||$endTime===false) continue;
            $minute=max(0,min(1439,(int)floor(($startTime-$dayStart)/60)));
            $endMinute=max($minute+1,min(1440,(int)ceil(($endTime-$dayStart)/60)));
            $startSlot=(int)floor($minute/15);
            $endSlot=max($startSlot+1,(int)ceil($endMinute/15));
            $beginHour=min($beginHour,(int)floor($startSlot/4));
            $endHour=max($endHour,(int)ceil($endSlot/4));

            $resource=$surgery?(string)$entry['theatre']:(string)($entry['doctor_id']??$entry['clinician']);
            $label=$surgery?$entry['theatre']:$entry['clinician'];
            $entry['slotStart']=$startSlot;
            $entry['slotEnd']=$endSlot;
            $entry['displayTime']=date('H:i',$startTime).'–'.date('H:i',$endTime).($endTime>=$dayStart+86400?' (+1 day)':'');
            $resources[$resource]['label']=$label;
            $resources[$resource]['entries'][]=$entry;
        }

        $lanes=[];
        foreach($resources as $resource) {
            $ordered=$resource['entries'];
            usort($ordered,static fn($a,$b)=>[$a['slotStart'],$a['slotEnd'],$a['id']]<=>[$b['slotStart'],$b['slotEnd'],$b['id']]);
            $resourceLanes=[];
            foreach($ordered as $event) {
                $chosen=null;
                foreach($resourceLanes as $i=>$lane) {
                    if($lane['end']<=$event['slotStart']) {$chosen=$i;break;}
                }
                if($chosen===null) {
                    $chosen=count($resourceLanes);
                    $resourceLanes[$chosen]=['label'=>$resource['label'],'entries'=>[],'end'=>0];
                }
                $event['start']=$event['slotStart']-$beginHour*4+1;
                $event['length']=$event['slotEnd']-$event['slotStart'];
                $resourceLanes[$chosen]['entries'][]=$event;
                $resourceLanes[$chosen]['end']=$event['slotEnd'];
            }
            foreach($resourceLanes as $lane) $lanes[]=$lane;
        }
        return ['begin'=>$beginHour,'end'=>$endHour,'hours'=>$endHour-$beginHour,'lanes'=>$lanes];
    }
}
