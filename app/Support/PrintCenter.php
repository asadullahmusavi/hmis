<?php
declare(strict_types=1);
namespace App\Support;

/**
 * Standalone print preview. The request log records an authenticated attempt
 * to invoke the print dialog, NOT physical delivery, cancellation or PDF save.
 */
final class PrintCenter
{
    public static function show(array $doc,array $permissions,string $back,?int $id=null,array $scope=[],?array $guard=null):void
    {
        foreach($permissions as $permission)Auth::require($permission);
        $kind=$doc['kind'];$settings=PrintSettings::profile();
        $profile=$settings['profile'];$layout=$profile['templates'][$kind];
        // Only allow transient paper overrides from the registered profile.
        $overrides=[];
        foreach(['paper','orientation','width_mm','height_mm','font','size','margin','tone','logo_width','signatures'] as $key)
            if(isset($_GET['p_'.$key]))$overrides[$key]=$_GET['p_'.$key];
        $layout=PrintSettings::options(array_replace($layout,$overrides),$kind);
        $sample=($doc['sample']??false)===true;
        $entity=(($scope['finance']??false)?'accounting_print_':'printing_').str_replace('-','_',$kind);
        // Scope contains only allowlisted reference metadata, never clinical
        // text, names, instructions, passwords, logo data or PDF bytes.
        $meta=['kind:'.$kind,'mode:'.($sample?'sample':'record'),'settings_revision:'.$settings['revision'],
            'paper:'.$layout['paper'],'orientation:'.$layout['orientation'],'font:'.$layout['font'],'size:'.$layout['size'],'margin:'.$layout['margin'],'tone:'.$layout['tone'],'logo_width:'.$layout['logo_width'],'signatures:'.$layout['signatures']];
        if($layout['paper']==='custom')$meta[]='dimensions:'.$layout['width_mm'].'x'.$layout['height_mm'].'mm';
        foreach(['report','start','end','account_id','period_id','page','version','action','actor','kind','employee'] as $k)
            if(isset($scope[$k])&&is_scalar($scope[$k])&&preg_match('/^[a-zA-Z0-9_-]{1,80}$/D',(string)$scope[$k]))$meta[]=$k.':'.$scope[$k];
        $meta[]='preview_at:'.now();
        $token=bin2hex(random_bytes(24));
        $previews=$_SESSION['print_previews']??[];
        if(!is_array($previews))$previews=[];
        $previews=array_filter($previews,static fn($r)=>is_array($r)&&($r['expires']??0)>=time());
        $previews=array_slice($previews,-19,null,true);
        $previews[$token]=['actor'=>Auth::id(),'expires'=>time()+900,'permissions'=>$permissions,'entity'=>$entity,'id'=>$id,'meta'=>$meta,'guard'=>$guard];
        $_SESSION['print_previews']=$previews;
        Audit::log('print_preview',$entity,$id,$meta);
        $query=[];
        // Preserve the validated underlying report/record selection on paper changes.
        foreach(['start','end','type','account_id','period_id','page','print','action','kind','actor','month','employee'] as $k)
            if(isset($_GET[$k])&&is_string($_GET[$k]))$query[$k]=$_GET[$k];
        $uri=parse_url($_SERVER['REQUEST_URI']??'/printing',PHP_URL_PATH);
        $style='/printing/style?'.http_build_query(['paper'=>$layout['paper'],'orientation'=>$layout['orientation'],'margin'=>$layout['margin'],'width_mm'=>$layout['width_mm'],'height_mm'=>$layout['height_mm']]);
        $user=Auth::user();
        $generated=now();
        require ROOT.'/resources/views/printing/document.php';
    }
    public static function request(array $input):void
    {
        $token=$input['preview_token']??'';
        if(!is_string($token)||!preg_match('/^[a-f0-9]{48}$/D',$token))throw new ValidationException(['Invalid print preview.']);
        $r=$_SESSION['print_previews'][$token]??null;
        if(!$r||$r['actor']!==Auth::id()||$r['expires']<time())throw new ValidationException(['Print preview expired. Reopen the source document.']);
        foreach($r['permissions'] as $permission)Auth::require($permission);
        // Record source versions are checked again before each audited request.
        // No arbitrary table or column is ever read from client input.
        if($r['guard']){
            [$table,$id,$version]=$r['guard'];
            if(!in_array($table,['invoices','payments','prescriptions','lab_orders','radiology_orders','admissions','patients','vitals','encounters','staff','hr_attendance','hr_contracts','hr_payroll'],true))
                throw new ValidationException(['Invalid print source.']);
            $scope=match($table){
                'patients'=>\App\Services\PatientRecovery::scope('id'),
                'prescriptions','lab_orders','radiology_orders','admissions','vitals','encounters'=>\App\Services\PatientRecovery::scope(),
                default=>'1=1',
            };
            $current=Database::get()->value('SELECT record_version FROM '.$table.' WHERE id=? AND '.$scope,[$id]);
            if($current===null||(string)$current!==(string)$version)throw new ValidationException(['The source record changed. Reopen the print preview.']);
        }
        Audit::log('print_requested',$r['entity'],$r['id'],$r['meta']);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok'=>true,'message'=>'Print request recorded. Printer output is not verified.'],JSON_THROW_ON_ERROR);
    }
    public static function style():void
    {
        // CSS must satisfy the existing strict CSP. All values are a fixed
        // allowlist; no caller-supplied CSS, HTML or arbitrary numeric value.
        $paper=$_GET['paper']??'';$orientation=$_GET['orientation']??'';$margin=$_GET['margin']??'';
        if(!is_string($paper)||!isset(PrintSettings::PAPERS[$paper])||!in_array($orientation,['portrait','landscape'],true)||!in_array($margin,['5','10','15','20'],true)){
            http_response_code(400);header('Content-Type: text/css; charset=utf-8');return;
        }
        $w=$_GET['width_mm']??'210';$h=$_GET['height_mm']??'297';
        if(!is_string($w)||!is_string($h)||!ctype_digit($w)||!ctype_digit($h)||(int)$w<70||(int)$w>420||(int)$h<90||(int)$h>600){
            http_response_code(400);header('Content-Type: text/css; charset=utf-8');return;
        }
        $w=(int)$w;$h=(int)$h;
        if($paper==='custom'&&($w-2*(int)$margin<45||$h-2*(int)$margin<50)){
            http_response_code(400);header('Content-Type: text/css; charset=utf-8');return;
        }
        $size=match($paper){'a3'=>'A3','a4'=>'A4','a5'=>'A5','letter'=>'letter','legal'=>'legal','roll80'=>'80mm 200mm','roll58'=>'58mm 200mm','custom'=>$w.'mm '.$h.'mm'};
        if($paper==='custom')$orientation='';
        $roll=str_starts_with($paper,'roll');
        if($roll){$orientation='';$margin='5';}
        header('Content-Type: text/css; charset=utf-8');
        echo '@page { size: '.$size.' '.$orientation.'; margin: '.$margin.'mm; }';
        if($paper==='custom')echo '@media screen{.print-sheet.paper-custom{--paper-width:'.$w.'mm}}';
    }
}
