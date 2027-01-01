<?php
declare(strict_types=1);
namespace App\Support;
final class View {
    public static function render(string $template,array $data=[]): void {
        // Page templates and their partials may use ordinary local variables
        // such as $modules, $title, $user and $groups. None of these assignments
        // may mutate the independently rendered application shell.
        $shared=[
            'user'=>Auth::user(),
            'modules'=>require ROOT.'/config/modules.php',
            'active'=>$data['active']??'',
            'title'=>$data['title']??'Overview',
            'errors'=>$_SESSION['errors']??[],
            'old'=>$_SESSION['old']??[],
            'flash'=>$_SESSION['flash']??null,
        ];
        unset($_SESSION['errors'],$_SESSION['old'],$_SESSION['flash']);

        $content=self::capture(ROOT.'/resources/views/'.$template.'.php',array_replace($data,$shared));
        // The layout receives only shell variables, not arbitrary page locals.
        echo self::capture(
            ROOT.'/resources/views/'.($shared['user']?'layout':'guest').'.php',
            $shared+['content'=>$content]
        );
    }

    private static function capture(string $__templatePath,array $__viewData): string {
        $bufferLevel=ob_get_level();
        ob_start();
        try {
            extract($__viewData,EXTR_SKIP);
            require $__templatePath;
            return (string)ob_get_clean();
        } finally {
            // Discard an unfinished render if a template throws, leaving the
            // request's normal error handler free to render a clean page.
            while(ob_get_level()>$bufferLevel) ob_end_clean();
        }
    }
    public static function label(string $key): string {
        $map=['mrn'=>'Patient ID','patient_id'=>'Patient','doctor_id'=>'Clinician','department_id'=>'Department','bed_id'=>'Bed','ward_id'=>'Ward','medicine_id'=>'Medicine','supplier_id'=>'Supplier','invoice_id'=>'Invoice','encounter_id'=>'Encounter','chief_complaint'=>'Reason for visit','kind'=>'Visit type','visit_started_at'=>'Visit date and time (Kabul)','follow_up_date'=>'Follow-up date','date_of_birth'=>'Date of birth','created_at'=>'Recorded','starts_at'=>'Appointment','quantity_available'=>'Available units','unit_cost_minor'=>'Unit cost','total_minor'=>'Total','paid_minor'=>'Paid','balance_minor'=>'Outstanding balance','price_minor'=>'Price','amount_minor'=>'Amount','record_version'=>'Record version'];
        return t($map[$key]??ucwords(str_replace('_',' ',$key)));
    }
    public static function display(string $key,mixed $value,?array $field=null,bool $full=false): string {
        static $cache=[];
        if($value===null||$value==='') return '<span class="muted">—</span>';
        if($key==='national_id') return '<span class="muted">Encrypted · restricted</span>';
        if($field && $field['type']==='reference') {
            $id=(int)$value;$table=$field['table'];$col=$field['display'];$ck=$table.':'.$id.':'.$col;
            if(!array_key_exists($ck,$cache)) $cache[$ck]=Database::get()->value('SELECT `'.$col.'` FROM `'.$table.'` WHERE id=?',[$id])??'#'.$id;
            return e($table==='encounters'?'#'.$cache[$ck]:$cache[$ck]);
        }
        if(str_ends_with($key,'_minor')) return '<span class="numeric">'.e(money((int)$value)).'</span>';
        if(in_array($key,['status','priority','result_flag'],true)) return badge($value);
        if($key==='mrn'||$key==='number'||$key==='receipt_number') return '<span class="record-code" dir="ltr">'.e($value).'</span>';
        if(str_ends_with($key,'_at') || in_array($key,['starts_at','recorded_at'],true)) return '<span dir="ltr" class="numeric">'.e(date('d M Y, H:i',strtotime((string)$value))).'</span>';
        $text=(string)$value;
        // Summary previews must not split UTF-8 characters. Detailed records
        // use the full value so clinically relevant suffixes remain readable.
        if(!$full && preg_match('/^(.{157}).{4}/us',$text,$match)===1) $text=$match[1].'…';
        return e($text);
    }
}
