<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Services\PatientRegistry;
use App\Support\{Auth,View,ValidationException};

final class PatientRegistryController {
    public function dispatch(string $method,string $path):void{
        Auth::require('trash.manage');Auth::require('patients.write');Auth::require('patients.view');
        if(!preg_match('#^/patients/manage/([1-9][0-9]{0,17})(?:/(archive|reactivate|merge|unmerge))?$#D',$path,$m)){
            http_response_code(404);throw new ValidationException(['Registry action not found.']);
        }
        $id=(int)$m[1];$action=$m[2]??'';$base='/patients/manage/'.$id;
        $service=new PatientRegistry();
        if($method==='GET'&&$action===''){
            $raw=$_GET['target']??null;$target=is_string($raw)&&ctype_digit($raw)&&strlen($raw)<=18&&(int)$raw>0?(int)$raw:null;
            $data=$service->preview($id,$target);
            View::render('patients/manage',$data+['title'=>'Patient management','active'=>'patients']);return;
        }
        if($method==='POST'&&$action!==''){
            try{
                $result=$service->change($id,$action,$_POST);
                $_SESSION['flash']=match($action){
                    'archive'=>'Patient archived. Medical and financial history is preserved.',
                    'reactivate'=>'Patient reactivated.',
                    'merge'=>'Unused duplicate linked to the retained patient. Both identities and all history are preserved.',
                    'unmerge'=>'Duplicate registration reactivated.',
                };
                redirect('/modules/patients/'.$result);
            }catch(ValidationException $e){
                $_SESSION['errors']=$e->errors;
                $_SESSION['old']=['reason'=>is_string($_POST['reason']??null)?substr($_POST['reason'],0,2000):''];
                $raw=$_POST['target_id']??null;
                redirect($base.($action==='merge'&&is_string($raw)&&ctype_digit($raw)&&strlen($raw)<=18?'?target='.$raw:''));
            }
        }
        http_response_code(405);throw new ValidationException(['This registry action is not available.']);
    }
}
