<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Services\{TrashService,PatientRecovery};
use App\Support\{Auth,TrashMigration,View,ValidationException};

final class TrashController {
    public function dispatch(string $method,string $path):void {
        Auth::require('trash.manage');
        $service=new TrashService();
        if($path==='/trash'&&$method==='GET'){
            $ready=TrashMigration::ready();$data=[];
            $query=static fn($key,$default='')=>is_string($_GET[$key]??null)?$_GET[$key]:$default;
            if($ready)$data=$service->listing($query('state','trashed'),$query('module'),$query('record'),(int)$query('page','1'));
            View::render('trash/index',$data+['title'=>'Trash','active'=>'trash','ready'=>$ready]);return;
        }
        if(preg_match('#^/trash/move/([a-z_]+)/([1-9][0-9]{0,17})$#D',$path,$m)){
            $module=$m[1];$id=(int)$m[2];$operation='move';$linked=$module===PatientRecovery::TRASH_MODULE;
            if($linked)PatientRecovery::requireAdmin();
            if($method==='POST'){
                try{$service->move($module,$id,$_POST);$_SESSION['flash']='Record moved to Trash. You can restore it there.';redirect('/trash');}
                catch(ValidationException $e){$_SESSION['errors']=$e->errors;$_SESSION['old']=['reason'=>is_string($_POST['reason']??null)?substr($_POST['reason'],0,2000):''];redirect($path);}
            }
            if($method==='GET'){
                $row=$service->preview($module,$id);$entry=['label'=>$row['name'],'record_id'=>$id,'module_key'=>$module,'mrn'=>$row['mrn']??null];
                if($linked)$entry['linked_counts']=PatientRecovery::counts($id);
                View::render('trash/confirm',compact('operation','entry','path','row')+['title'=>$linked?'Force delete patient (recoverable)':'Move to Trash','active'=>'trash']);return;
            }
        }
        if(preg_match('#^/trash/([1-9][0-9]{0,17})/(restore|purge)$#D',$path,$m)){
            $id=(int)$m[1];$operation=$m[2];
            if($method==='POST'){
                try{
                    if($operation==='restore'){$result=$service->restore($id,$_POST);$_SESSION['flash']='Record restored to its original module.';redirect('/modules/'.$result['module'].'/'.$result['id']);}
                    $service->purge($id,$_POST);$_SESSION['flash']='Archived copy permanently deleted. Audit history retained.';redirect('/trash?state=purged');
                }catch(ValidationException $e){$_SESSION['errors']=$e->errors;$_SESSION['old']=['reason'=>is_string($_POST['reason']??null)?substr($_POST['reason'],0,2000):''];redirect($path);}
            }
            if($method==='GET'){
                $entry=$service->describe($service->item($id));if($entry['state']!=='trashed')redirect('/trash');
                if($operation==='purge'&&$entry['module_key']===PatientRecovery::TRASH_MODULE)throw new ValidationException(['Linked patient records cannot be permanently deleted here.']);
                View::render('trash/confirm',compact('operation','entry','path')+['title'=>$operation==='restore'?'Restore record':'Permanent delete','active'=>'trash']);return;
            }
        }
        http_response_code(404);throw new ValidationException(['Trash action not found.']);
    }
}
