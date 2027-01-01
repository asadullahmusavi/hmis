<?php
declare(strict_types=1);
namespace App\Services;

use App\Support\{Auth,Audit,Database,ValidationException,Validator};

/**
 * Local natural-language report assistant. A bounded command grammar selects
 * predefined, read-only aggregate queries. No external model, arbitrary SQL,
 * patient-specific searches, prompt storage, or medical advice.
 */
final class ReportAssistant
{
    private const SOURCES=[
        'patients'=>['table'=>'patients','date'=>'created_at','label'=>'Patient registrations','permissions'=>['patients.view','reports.operations'],'scope'=>'id'],
        'appointments'=>['table'=>'appointments','date'=>'starts_at','label'=>'Appointments (all statuses)','permissions'=>['appointments.view'],'scope'=>'patient_id'],
        'visits'=>['table'=>'encounters','date'=>'created_at','label'=>'Recorded patient visits','permissions'=>['encounters.view','reports.operations'],'scope'=>'patient_id'],
        'admissions'=>['table'=>'admissions','date'=>'admitted_at','label'=>'Admissions recorded','permissions'=>['admissions.view','reports.operations'],'scope'=>'patient_id'],
        'labs'=>['table'=>'lab_orders','date'=>'created_at','label'=>'Laboratory orders','permissions'=>['labs.view','reports.operations'],'scope'=>'patient_id'],
        'imaging'=>['table'=>'radiology_orders','date'=>'created_at','label'=>'Imaging orders','permissions'=>['radiology.view','reports.operations'],'scope'=>'patient_id'],
        'collections'=>['table'=>'payments','date'=>'created_at','label'=>'Payments collected (AFN)','permissions'=>['payments.view','reports.finance'],'scope'=>null],
    ];
    private const APPOINTMENT_STATES=['scheduled','arrived','completed','cancelled','other'];
    private const HELP='Choose a supported report, such as patients and appointments for the last 3 days.';

    private static function permits(array $source):bool {
        foreach($source['permissions'] as $permission)if(Auth::can($permission))return true;
        return false;
    }
    public static function available():array {
        return array_keys(array_filter(self::SOURCES,[self::class,'permits']));
    }
    public static function examples():array {
        $allowed=self::available();
        $examples=[];
        if(in_array('patients',$allowed,true)&&in_array('appointments',$allowed,true))
            $examples[]='Patients and appointments for the last 3 days';
        foreach([
            'patients'=>'Patient registrations today',
            'appointments'=>'Appointments yesterday',
            'visits'=>'Patient visits for the last 7 days',
            'admissions'=>'Admissions for the last 7 days',
            'labs'=>'Laboratory orders for the last 3 days',
            'imaging'=>'Imaging orders for the last 3 days',
            'collections'=>'Collections for the last 7 days',
        ] as $key=>$sample)if(in_array($key,$allowed,true))$examples[]=$sample;
        return array_slice($examples,0,5);
    }

    /** Parse only the declared reporting grammar. Do not infer a report from
     * unsupported residual words, patient names, numbers or malicious text. */
    public static function interpret(mixed $input,?\DateTimeImmutable $today=null):array {
        if(!is_string($input)||strlen($input)>1600||!preg_match('//u',$input))
            throw new ValidationException([self::HELP]);
        $query=trim($input);
        if($query===''||preg_match_all('/./us',$query)>400)throw new ValidationException([self::HELP]);
        $today=($today??new \DateTimeImmutable('today',new \DateTimeZone('Asia/Kabul')))->setTime(0,0);
        $query=strtolower(strtr($query,[
            '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
            '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
            'ي'=>'ی','ك'=>'ک',"\u{200c}"=>' ','،'=>' ', '؟'=>'?',
        ]));
        // Known Dari/Pashto reporting phrases are normalized to the same
        // controlled vocabulary, with no fuzzy inference of medical intent.
        $query=strtr($query,[
            'گزارش ثبت مریضان'=>'patients report','گزارش ثبت بیماران'=>'patients report',
            'مراجعات مریضان'=>'visits','ویزیت های مریضان'=>'visits','د ناروغانو لیدنې'=>'visits',
            'نوبت های مریضان'=>'appointments','ثبت مریضان'=>'patients','ثبت بیماران'=>'patients',
            'د ناروغانو ثبت'=>'patients','د لابراتوار فرمایشونه'=>'labs','لابراتوار'=>'labs',
            'تېرې'=>'last','تېرو'=>'last','تیرې'=>'last','تیرو'=>'last','گذشته'=>'last','اخیر'=>'last',
            'ورځې'=>'days','ورځو'=>'days','ورځ'=>'day','روز'=>'days',
            'نن'=>'today','امروز'=>'today','پرون'=>'yesterday','دیروز'=>'yesterday',
            'نوبت ها'=>'appointments','نوبت'=>'appointments','مریضان'=>'patients','بیماران'=>'patients',
            'مریض'=>'patients','بیمار'=>'patients','ناروغانو'=>'patients','ناروغان'=>'patients','ناروغ'=>'patients',
            'نوبتونه'=>'appointments','وختونه'=>'appointments','بستری ها'=>'admissions',
            'بستری'=>'admissions','بستري'=>'admissions','دریافتی ها'=>'collections','دریافتی'=>'collections',
            'ترلاسه شوې پیسې'=>'collections','گزارش'=>'report','راپور'=>'report',
            'تعداد'=>'count','شمېر'=>'count','بسازید'=>'generate','بساز'=>'generate',
            'تهیه کنید'=>'generate','نمایش بده'=>'show','راکړئ'=>'show',
        ]);
        // Separate conjunctions only as complete words (not within names).
        $query=preg_replace('/(?<!\p{L})(?:و|او|از|در|د|په|کې|را|برای|لطفا)(?!\p{L})/u',' and ',$query)??'';
        $query=preg_replace('/\s+/u',' ',trim($query))??'';
        foreach(['one'=>1,'two'=>2,'three'=>3,'four'=>4,'five'=>5,'six'=>6,'seven'=>7,'eight'=>8,'nine'=>9,'ten'=>10] as $word=>$value)
            $query=preg_replace('/\b'.$word.'\b/',(string)$value,$query)??'';
        $start=$end=$today;
        $dateMatches=0;
        // Explicit date range is inclusive. Future days are not a report
        // of recorded past activity and are deliberately rejected.
        $query=preg_replace_callback('/\b(?:from|between)\s+(\d{4}-\d{2}-\d{2})\s+(?:to|through|and)\s+(\d{4}-\d{2}-\d{2})\b/',
            static function($m)use(&$start,&$end,&$dateMatches,$today){
                $start=new \DateTimeImmutable(Validator::date($m[1]),$today->getTimezone());
                $end=new \DateTimeImmutable(Validator::date($m[2]),$today->getTimezone());
                $dateMatches++;return ' ';
            },$query)??'';
        $query=preg_replace_callback('/\b(?:on|for)\s+(\d{4}-\d{2}-\d{2})\b/',
            static function($m)use(&$start,&$end,&$dateMatches,$today){
                $start=$end=new \DateTimeImmutable(Validator::date($m[1]),$today->getTimezone());
                $dateMatches++;return ' ';
            },$query)??'';
        $query=preg_replace_callback('/\b(?:(?:last|past|previous)\s+(\d{1,5})\s+days?|(\d{1,5})\s+(?:last|past|previous)\s+days?|(\d{1,5})\s+days?\s+(?:last|past|previous))\b/',
            static function($m)use(&$start,&$end,&$dateMatches,$today){
                $days=(int)($m[1]!==''?$m[1]:(($m[2]??'')!==''?$m[2]:($m[3]??0)));
                if($days<1||$days>90)throw new ValidationException(['Choose a period of 1 to 90 days.']);
                $start=$today->modify('-'.($days-1).' days');$end=$today;$dateMatches++;return ' ';
            },$query)??'';
        $query=preg_replace_callback('/\b(today|yesterday)\b/',static function($m)use(&$start,&$end,&$dateMatches,$today){
            $start=$end=$m[1]==='today'?$today:$today->modify('-1 day');$dateMatches++;return ' ';
        },$query)??'';
        if($dateMatches>1||$start>$end||$end>$today||$start->diff($end)->days>=90)
            throw new ValidationException(['Choose one valid date range of up to 90 days ending no later than today.']);
        $selected=[];
        $patterns=[
            'visits'=>'\b(?:patient\s+visits?|clinical\s+encounters?|encounters?|visits?)\b',
            'patients'=>'\b(?:patient\s+registrations?|registered\s+patients?|new\s+patients?|patients?|patents?|patiens|patinet|registrations?)\b',
            'appointments'=>'\b(?:appointments?|apointments?|bookings?)\b',
            'admissions'=>'\b(?:admissions?|admitted\s+patients?)\b',
            'labs'=>'\b(?:laboratory\s+orders?|lab\s+orders?|lab\s+tests?|labs?|laboratory)\b',
            'imaging'=>'\b(?:imaging\s+orders?|radiology\s+orders?|imaging|radiology)\b',
            'collections'=>'\b(?:payments?\s+collected|collections?|payments?|collected\s+payments?)\b',
        ];
        // Visits first prevents "patient visits" being counted as registrations.
        // Admissions before patients prevents "admitted patients" ambiguity.
        $patterns=['visits'=>$patterns['visits'],'admissions'=>$patterns['admissions']]+$patterns;
        foreach($patterns as $key=>$pattern){
            $query=preg_replace('/'.$pattern.'/u',' ',$query,-1,$matches)??'';
            if($matches)$selected[$key]=true;
        }
        // Only ordinary report request connectors may remain. All other
        // criteria require a more specific supported query, never guessing.
        $query=preg_replace('/\b(?:please|generate|gen|report|reports|of|for|and|the|a|an|me|give|show|create|make|get|how|many|count|counts|total|totals|number|numbers|summary|summarize|daily|by|day|days|in|on|during|with|from|through|between|to|i|want|need)\b/',' ',$query)??'';
        if(trim(preg_replace('/[\s,.?!]+/u','',$query)??'')!==''||!$selected)
            throw new ValidationException([self::HELP]);
        $sources=array_values(array_intersect(array_keys(self::SOURCES),array_keys($selected)));
        return ['sources'=>$sources,'start'=>$start->format('Y-m-d'),'end'=>$end->format('Y-m-d'),
            'today'=>$today->format('Y-m-d')];
    }

    public function generate(mixed $input):array {
        $request=self::interpret($input);
        foreach($request['sources'] as $key){
            if(!self::permits(self::SOURCES[$key])){
                Audit::log('access_denied','report_assistant',null,[$key]);
                http_response_code(403);throw new ValidationException(['You do not have permission for one or more requested reports.']);
            }
        }
        $db=Database::get();
        $start=$request['start'];$end=$request['end'];
        $until=(new \DateTimeImmutable($end))->modify('+1 day')->format('Y-m-d');
        $days=[];
        for($day=$start;$day<=$end;$day=(new \DateTimeImmutable($day))->modify('+1 day')->format('Y-m-d')){
            $days[$day]=['date'=>$day,'values'=>array_fill_keys($request['sources'],0)];
        }
        $metrics=[];$appointmentStates=null;
        foreach($request['sources'] as $key){
            $source=self::SOURCES[$key];
            // Table names, columns and expressions originate exclusively in
            // the private constant above. All dates are bound parameters.
            $column=$source['date'];
            $date='SUBSTR('.$column.',1,10)';
            $aggregate=$key==='collections'?'COALESCE(SUM(amount_minor),0)':'COUNT(*)';
            $scope=$source['scope']===null?'1=1':PatientRecovery::scope($source['scope']);
            $where=$column.'>=? AND '.$column.'<? AND '.$scope;
            // Derive appointment daily totals and state counts from one query,
            // avoiding mismatches if appointments change between reads.
            if($key==='appointments'){
                $appointmentStates=array_fill_keys(self::APPOINTMENT_STATES,0);
                $rows=$db->all('SELECT '.$date.' AS report_day,status,COUNT(*) AS amount FROM '.$source['table'].' WHERE '.$where.' GROUP BY '.$date.',status',[$start,$until]);
                foreach($rows as $row){
                    $status=isset($appointmentStates[$row['status']])?$row['status']:'other';
                    $amount=(int)$row['amount'];$appointmentStates[$status]+=$amount;
                    if(isset($days[$row['report_day']]))$days[$row['report_day']]['values'][$key]+=$amount;
                }
            }else{
                foreach($db->all('SELECT '.$date.' AS report_day,'.$aggregate.' AS amount FROM '.$source['table'].' WHERE '.$where.' GROUP BY '.$date,[$start,$until]) as $row)
                    if(isset($days[$row['report_day']]))$days[$row['report_day']]['values'][$key]=(int)$row['amount'];
            }
            $total=array_sum(array_map(static fn($day)=>$day['values'][$key],$days));
            $metrics[]=['key'=>$key,'label'=>t($source['label']),'total'=>$total,'money'=>$key==='collections',
                'display'=>$key==='collections'?money($total):number_format($total)];
        }
        foreach($days as &$day){
            $day['display']=[];
            foreach($metrics as $metric){
                $value=$day['values'][$metric['key']];
                $day['display'][]=$metric['money']?money($value):number_format($value);
            }
        }
        unset($day);
        $statuses=[];
        if($appointmentStates!==null)foreach($appointmentStates as $state=>$count)
            $statuses[]=['key'=>$state,'label'=>t(ucfirst($state)),'total'=>$count];
        $notes=[];
        if(in_array('patients',$request['sources'],true))$notes[]=t('Patients means registrations created in the selected period, not all patients who received care.');
        if($appointmentStates!==null)$notes[]=t('Appointments are counted by scheduled start date, including cancelled appointments.');
        if(in_array('visits',$request['sources'],true))$notes[]=t('Visits are counted by record creation date.');
        if(in_array('collections',$request['sources'],true))$notes[]=t('Collections are recorded receipts, not accounting revenue.');
        $notes[]=t('Deleted clinical records are excluded. Historical financial receipts are retained.');
        if($end===$request['today'])$notes[]=t('Today is partial.');
        // Log only the allowlisted dataset identifiers, not the user's query.
        Audit::log('assistant_report','reports',null,$request['sources']);
        return ['start'=>$start,'end'=>$end,'timezone'=>'Asia/Kabul','generated_at'=>now(),
            'metrics'=>$metrics,'days'=>array_values($days),'appointment_statuses'=>$statuses,'notes'=>$notes];
    }
}
