<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Services\PrintDocuments;
use App\Support\{Auth,Audit,Database,PrintSettings,PrintCenter,AccountingInput as Input,ValidationException,View};

final class PrintingController
{
    public function dispatch(string $method,string $path):void
    {
        if($method==='GET'&&$path==='/printing/style'){PrintCenter::style();return;}
        if($method==='POST'&&$path==='/printing/request'){PrintCenter::request($_POST);return;}
        if($path==='/printing/settings'){
            Auth::require('users.manage');
            if($method==='POST'){
                try{
                    PrintSettings::save($_POST,is_array($_FILES['logo']??null)?$_FILES['logo']:null);
                    $_SESSION['flash']='Print settings saved. Existing source documents remain unchanged.';
                }catch(ValidationException $e){if(http_response_code()===403)throw $e;$_SESSION['errors']=$e->errors;}
                redirect('/printing/settings');
            }
            if($method==='GET'){
                $settings=PrintSettings::profile();
                View::render('printing/settings',compact('settings')+['title'=>'Print settings','active'=>'printing']);return;
            }
        }
        if($method==='GET'&&$path==='/printing/audit'){$this->audit();return;}
        if($method==='GET'&&$path==='/printing'){
            Auth::require('dashboard.view');$settings=PrintSettings::profile();
            View::render('printing/index',compact('settings')+['title'=>'Printing center','active'=>'printing']);return;
        }
        if($method==='GET'&&preg_match('#^/printing/sample/([a-z-]+)$#',$path,$m)){
            Auth::require('dashboard.view');
            PrintCenter::show(PrintDocuments::sample($m[1]),['dashboard.view'],'/printing');return;
        }
        if($method==='GET'&&preg_match('#^/printing/document/([a-z-]+)/([1-9][0-9]{0,17})$#',$path,$m)){
            $d=PrintDocuments::record($m[1],(int)$m[2]);
            PrintCenter::show($d['doc'],$d['permissions'],$d['back'],$d['id'],$d['scope'],$d['guard']);return;
        }
        http_response_code(404);throw new ValidationException(['Unknown printing page.']);
    }

    private function audit():void
    {
        $full=Auth::can('audit.view');$permission=$full?'audit.view':'accounting.audit';Auth::require($permission);
        [$start,$end]=Input::range($_GET['start']??date('Y-m-d',strtotime('-30 days')),$_GET['end']??date('Y-m-d'));
        $action=Input::choice($_GET['action']??'all',['all','print_requested','print_preview','print_settings_updated'],'action');
        $kind=Input::choice($_GET['kind']??'all',['all',...array_keys(PrintSettings::TYPES)],'document type');
        $actor=Input::optionalId($_GET['actor']??null,'Actor');
        $where=["action IN ('print_requested','print_preview','print_settings_updated')",'l.created_at>=?','l.created_at<?'];
        $params=[$start,(new \DateTimeImmutable($end))->modify('+1 day')->format('Y-m-d')];
        $where[]=$full?"(SUBSTR(l.entity,1,9)='printing_' OR SUBSTR(l.entity,1,17)='accounting_print_')":"SUBSTR(l.entity,1,17)='accounting_print_'";
        if($kind!=='all'){
            $slug=str_replace('-','_',$kind);
            $where[]='(l.entity=? OR l.entity=?)';array_push($params,'printing_'.$slug,'accounting_print_'.$slug);
        }
        if($action!=='all'){$where[]='l.action=?';$params[]=$action;}
        if($actor!==null){$where[]='l.user_id=?';$params[]=$actor;}
        $db=Database::get();$filter=implode(' AND ',$where);
        $count=(int)$db->value('SELECT COUNT(*) FROM audit_logs l WHERE '.$filter,$params);
        $page=min(Input::page($_GET['page']??null),max(1,(int)ceil($count/50)));
        $rows=$db->all('SELECT l.id,l.created_at,l.action,l.entity,l.entity_id,l.field_names,u.name AS actor_name FROM audit_logs l LEFT JOIN users u ON u.id=l.user_id WHERE '.$filter.' ORDER BY l.id DESC LIMIT 50 OFFSET '.(($page-1)*50),$params);
        $query=compact('start','end','action','kind','page','actor');
        if(($_GET['export']??'')==='csv'){
            Auth::require($full?'audit.export':'accounting.export');
            if($count>10000)throw new ValidationException(['Narrow the audit export to 10,000 events or fewer.']);
            $all=$db->all('SELECT l.id,l.created_at,l.action,l.entity,l.entity_id,l.field_names,u.name AS actor_name FROM audit_logs l LEFT JOIN users u ON u.id=l.user_id WHERE '.$filter.' ORDER BY l.id DESC LIMIT 10000',$params);
            Audit::log('export',$full?'printing_audit':'accounting_print_audit',null,['start:'.$start,'end:'.$end]);
            header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="hmis-print-activity.csv"');
            $stream=fopen('php://output','w');fwrite($stream,"\xEF\xBB\xBF");fputcsv($stream,['Timestamp','Actor','Action','Document','Record ID','Metadata'],',','"','');
            foreach($all as $r){$cells=[$r['created_at'],$r['actor_name']??'System',$r['action'],$r['entity'],$r['entity_id']??'',\App\Services\ActivityLog::details($r['field_names'])];$cells=array_map(static fn($v)=>preg_match('/^[\s]*[=+\-@]|^[\t\r\n]/',(string)$v)?"'".$v:(string)$v,$cells);fputcsv($stream,$cells,',','"','');}fclose($stream);return;
        }
        if(($_GET['print']??'')==='1'){
            $doc=['kind'=>'audit','title'=>'Print activity report','reference'=>$start.' — '.$end,'status'=>'Request history',
                'meta'=>['Period'=>$start.' through '.$end,'Scope'=>$full?'All print activity':'Accounting print activity only','Page'=>$page.' of '.max(1,(int)ceil($count/50)).' · '.$count.' total events'],
                'sections'=>[PrintDocuments::table('Recorded activity',['Time (Kabul)','Actor','Event','Document / ID','Metadata'],array_map(static fn($r)=>[$r['created_at'],$r['actor_name']??'System',$r['action'],$r['entity'].' #'.($r['entity_id']??'—'),\App\Services\ActivityLog::details($r['field_names'])],$rows))],
                'totals'=>[],'notes'=>['This report includes the displayed page only. Requests are logged, not physical output or whether PDF saving completed. Browser-native Ctrl+P is not captured.'],'signatures'=>[]];
            PrintCenter::show($doc,[$permission],'/printing/audit?'.http_build_query($query),null,['finance'=>!$full,'start'=>$start,'end'=>$end,'page'=>$page,'action'=>$action,'kind'=>$kind,'actor'=>$actor]);return;
        }
        View::render('printing/audit',compact('rows','count','page','full','start','end','action','kind','query','actor')+['title'=>'Printing audit','active'=>'printing']);
    }
}
