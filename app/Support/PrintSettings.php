<?php
declare(strict_types=1);
namespace App\Support;

/** Administrator-managed letterhead and allowlisted paper profiles.
 * No custom HTML/CSS or remote URLs are accepted.
 */
final class PrintSettings
{
    public const VERSION='005_print_settings';
    public const TYPES=[
        'invoice'=>'Patient invoice','receipt'=>'Payment receipt','prescription'=>'Prescription',
        'lab'=>'Laboratory report','imaging'=>'Imaging report','admission'=>'Admission / discharge summary',
        'patient'=>'Patient identity summary','vitals'=>'Vital-sign observation','encounter'=>'Clinical encounter',
        'report'=>'Hospital summary report','finance-report'=>'Financial report',
        'journal'=>'Journal voucher','supplier'=>'Supplier bill','reconciliation'=>'Bank reconciliation',
        'audit'=>'Print activity report',
        'employee-profile'=>'Employee profile','employee-attendance'=>'Employee attendance',
        'employee-contract'=>'Employment contract','employee-payslip'=>'Employee payslip',
        'employee-attendance-register'=>'Monthly attendance register','employee-payroll-register'=>'Monthly payroll register',
    ];
    public const PAPERS=['a3'=>'A3 · 297 × 420 mm','custom'=>'Custom dimensions','a4'=>'A4 · 210 × 297 mm','a5'=>'A5 · 148 × 210 mm','letter'=>'Letter · 216 × 279 mm','legal'=>'Legal · 216 × 356 mm','roll80'=>'80 mm thermal roll','roll58'=>'58 mm thermal roll'];
    public const FONTS=['system'=>'Segoe UI / Tahoma','arial'=>'Arial','tahoma'=>'Tahoma','serif'=>'Times New Roman'];
    public const MARGINS=[5,10,15,20];
    public static function ready():bool
    {
        return (bool)Database::get()->value('SELECT version FROM schema_migrations WHERE version=?',[self::VERSION]);
    }
    public static function defaults():array
    {
        $templates=[];
        foreach(self::TYPES as $kind=>$label){
            $paper=match($kind){'receipt','prescription'=>'a5',default=>'a4'};
            $templates[$kind]=['paper'=>$paper,'orientation'=>in_array($kind,['finance-report','employee-attendance-register','employee-payroll-register'],true)?'landscape':'portrait','width_mm'=>210,'height_mm'=>297,'font'=>'system','size'=>11,'margin'=>10,'tone'=>'mono','logo_width'=>25,'signatures'=>'yes'];
        }
        return ['hospital'=>'Sehat HMIS','local_name'=>'','registration'=>'','address'=>'','phone'=>'','email'=>'','footer'=>'',
            'direction'=>'ltr','logo_position'=>'start','templates'=>$templates];
    }
    public static function profile():array
    {
        $profile=self::defaults();$logo=null;$revision=0;
        if(self::ready()){
            $r=Database::get()->one('SELECT profile_json,logo_data,revision FROM print_settings WHERE id=1');
            if($r){
                $stored=json_decode($r['profile_json'],true,512,JSON_THROW_ON_ERROR);
                if(!is_array($stored))throw new \RuntimeException('Invalid print settings.');
                // Preserve existing saved settings; older profiles lack HR layouts.
                if(is_array($stored['templates']??null)){
                    foreach(['employee-profile','employee-attendance','employee-contract','employee-payslip','employee-attendance-register','employee-payroll-register'] as $kind)
                        if(!array_key_exists($kind,$stored['templates']))$stored['templates'][$kind]=$profile['templates'][$kind];
                }
                $profile=self::validate($stored);
                $logo=$r['logo_data'];$revision=(int)$r['revision'];
                if($logo!==null&&!preg_match('#^data:image/(?:png|jpeg);base64,[A-Za-z0-9+/=]+$#D',$logo))$logo=null;
            }
        }
        return ['profile'=>$profile,'logo'=>$logo,'revision'=>$revision,'ready'=>self::ready()];
    }
    private static function text(array $data,string $key,int $max,bool $required=false):string
    {
        $v=$data[$key]??'';
        if(!is_string($v)||strlen($v)>$max*4||!preg_match('//u',$v))throw new ValidationException(['Invalid print field: '.$key.'.']);
        $v=trim($v);
        if(strlen($v)>$max*4||($required&&$v==='')||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$v))
            throw new ValidationException(['Invalid print field: '.$key.'.']);
        return $v;
    }
    private static function choice(mixed $v,array $choices,string $label):string
    {
        if(!is_string($v)&&!is_int($v))throw new ValidationException(['Choose a valid '.$label.'.']);
        $v=(string)$v;
        if(!in_array($v,array_map('strval',$choices),true))throw new ValidationException(['Choose a valid '.$label.'.']);
        return $v;
    }
    public static function options(array $v,string $kind):array
    {
        if(!isset(self::TYPES[$kind]))throw new ValidationException(['Unknown document type.']);
        $papers=array_keys(self::PAPERS);
        if(!in_array($kind,['invoice','receipt'],true))$papers=array_values(array_diff($papers,['roll80','roll58']));
        $paper=self::choice($v['paper']??null,$papers,'paper size');
        $orientation=self::choice($v['orientation']??null,['portrait','landscape'],'orientation');
        $width_mm=(int)self::choice($v['width_mm']??210,range(70,420),'custom width (mm)');
        $height_mm=(int)self::choice($v['height_mm']??297,range(90,600),'custom height (mm)');
        $font=self::choice($v['font']??null,array_keys(self::FONTS),'font');
        $size=(int)self::choice($v['size']??null,range(9,14),'font size');
        $margin=(int)self::choice($v['margin']??null,self::MARGINS,'margin');
        $tone=self::choice($v['tone']??null,['mono','accent'],'print colors');
        $logo_width=(int)self::choice($v['logo_width']??null,[18,25,32],'logo width');
        $signatures=self::choice($v['signatures']??null,['yes','no'],'signature boxes');
        if(str_starts_with($paper,'roll')){
            $orientation='portrait';$margin=5;$logo_width=18;$tone='mono';
        }
        if($paper==='custom'){
            $orientation='portrait';
            if($width_mm-2*$margin<45||$height_mm-2*$margin<50)throw new ValidationException(['Choose larger custom dimensions or smaller margins.']);
        }
        return compact('paper','orientation','width_mm','height_mm','font','size','margin','tone','logo_width','signatures');
    }
    public static function validate(array $input):array
    {
        $out=[];
        foreach(['hospital'=>150,'local_name'=>150,'registration'=>100,'address'=>300,'phone'=>100,'email'=>150,'footer'=>300] as $k=>$max)
            $out[$k]=self::text($input,$k,$max,$k==='hospital');
        $out['direction']=self::choice($input['direction']??null,['ltr','rtl'],'reading direction');
        $out['logo_position']=self::choice($input['logo_position']??null,['start','end','center'],'logo position');
        if(!is_array($input['templates']??null))throw new ValidationException(['Document layouts are required.']);
        foreach(self::TYPES as $kind=>$label){
            if(!is_array($input['templates'][$kind]??null))throw new ValidationException(['Missing layout for '.$label.'.']);
            $out['templates'][$kind]=self::options($input['templates'][$kind],$kind);
        }
        return $out;
    }
    public static function logo(?array $file):?string
    {
        if(!$file||($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)return null;
        if(($file['error']??null)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name'])||($file['size']??0)>524288)
            throw new ValidationException(['Upload a PNG or JPEG logo, at most 512 KB.']);
        $bytes=file_get_contents($file['tmp_name']);
        $info=is_string($bytes)&&strlen($bytes)<=524288?@getimagesizefromstring($bytes):false;
        if(!$info||!in_array($info[2],[IMAGETYPE_PNG,IMAGETYPE_JPEG],true)||$info[0]<1||$info[1]<1||$info[0]>1800||$info[1]>1800)
            throw new ValidationException(['Logo must be a PNG or JPEG up to 1800 × 1800 pixels.']);
        return 'data:'.($info[2]===IMAGETYPE_PNG?'image/png':'image/jpeg').';base64,'.base64_encode($bytes);
    }
    public static function save(array $input,?array $file):void
    {
        Auth::require('users.manage');
        if(!self::ready())throw new ValidationException(['Apply the print settings migration first.']);
        $profile=self::validate($input);$logo=self::logo($file);
        $rev=AccountingInput::id($input['revision']??null,'Settings revision');
        $password=$input['current_password']??'';
        if(!is_string($password)||strlen($password)>1024)throw new ValidationException(['Enter your current password.']);
        Auth::reauthenticate($password);
        $db=Database::get();
        $db->transaction(function()use($db,$profile,$logo,$input,$rev):void{
            $old=$db->one('SELECT revision,logo_data FROM print_settings WHERE id=1'.$db->lock());
            if(!$old||(int)$old['revision']!==$rev)throw new ValidationException(['Print settings changed. Reload and try again.']);
            $newLogo=$logo??(($input['remove_logo']??'')==='1'?null:$old['logo_data']);
            $db->update('print_settings',1,['profile_json'=>json_encode($profile,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'logo_data'=>$newLogo,'revision'=>$rev+1,'updated_by'=>Auth::id(),'updated_at'=>now()]);
            Audit::log('print_settings_updated','printing_settings',1,['revision:'.($rev+1),$logo!==null?'logo_uploaded':(($input['remove_logo']??'')==='1'?'logo_removed':'logo_unchanged')]);
        });
    }
    public static function migrate():void
    {
        if(PHP_SAPI!=='cli')throw new \RuntimeException('Use the reviewed CLI migration.');
        $db=Database::get();
        if(!$db->value('SELECT version FROM schema_migrations WHERE version=?',['001_initial']))throw new \RuntimeException('Install HMIS first.');
        $mysql=$db->driver==='mysql';$lock='hmis_print_'.substr(hash('sha256',(string)env('DB_DATABASE')),0,32);
        if($mysql&&(int)$db->value('SELECT GET_LOCK(?,10)',[$lock])!==1)throw new \RuntimeException('Print migration already running.');
        try{
            if(self::ready())return;
            $sql=file_get_contents(ROOT.'/database/migrations/005_print_settings.'.$db->driver.'.sql');
            if($sql===false)throw new \RuntimeException('Print migration missing.');
            $db->raw($sql);
            $db->transaction(function()use($db):void{
                if(self::ready())return;
                if(!$db->value('SELECT id FROM print_settings WHERE id=1'))
                    $db->insert('print_settings',['id'=>1,'profile_json'=>json_encode(self::defaults(),JSON_THROW_ON_ERROR),'revision'=>1,'updated_at'=>now()]);
                $db->insert('schema_migrations',['version'=>self::VERSION,'applied_at'=>now()]);
            });
        }finally{if($mysql)$db->value('SELECT RELEASE_LOCK(?)',[$lock]);}
    }
}
