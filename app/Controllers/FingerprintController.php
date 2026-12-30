<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Services\FingerprintAttendance as FP;
use App\Support\{Auth,Database,FingerprintMigrator,AccountingInput as Input,ValidationException,View};
final class FingerprintController
{
    /** Machine-only endpoint: exact route, scoped bearer, no browser session.
     * Remote connections require server-verified TLS; no forwarded headers.
     */
    public function api(string $method):void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
        try{
            if($method!=='POST'){http_response_code(405);header('Allow: POST');throw new ValidationException(['POST required.']);}
            $local=in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true);
            $secure=in_array(strtolower((string)($_SERVER['HTTPS']??'')),['on','1'],true);
            if(!$local&&!$secure){http_response_code(403);throw new ValidationException(['HTTPS required.']);}
            $header=$_SERVER['HTTP_AUTHORIZATION']??'';
            if(!is_string($header)||!preg_match('/^Bearer ([a-f0-9]{64})$/D',$header,$match)){http_response_code(401);throw new ValidationException(['Invalid device credential.']);}
            if(!FingerprintMigrator::ready()){http_response_code(503);throw new ValidationException(['Fingerprint attendance upgrade required.']);}
            if(strtolower(trim(explode(';',(string)($_SERVER['CONTENT_TYPE']??''))[0]))!=='application/json'){http_response_code(415);throw new ValidationException(['Use application/json.']);}
            if((int)($_SERVER['CONTENT_LENGTH']??0)>262144){http_response_code(413);throw new ValidationException(['Payload too large.']);}
            $raw=file_get_contents('php://input',false,null,0,262145);
            if($raw===false||strlen($raw)>262144){http_response_code(413);throw new ValidationException(['Payload too large.']);}
            try{$body=json_decode($raw,true,16,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new ValidationException(['Invalid JSON.']);}
            if(!is_array($body)||array_keys($body)!==['events']||!is_array($body['events']))throw new ValidationException(['Expected an object containing an events array.']);
            echo json_encode(['ok'=>true]+(new FP())->receive($match[1],$body['events']),JSON_THROW_ON_ERROR);
        }catch(ValidationException $e){
            if(http_response_code()<400)http_response_code(422);echo json_encode(['ok'=>false,'errors'=>$e->errors],JSON_THROW_ON_ERROR);
        }catch(\Throwable $e){
            http_response_code(500);error_log('HMIS fingerprint ingestion failed: '.get_class($e));
            echo '{"ok":false,"errors":["Batch not saved. Retry with the same event IDs."]}';
        }
    }
    public function dispatch(string $method):void
    {
        Auth::require('hr.view');Auth::require('hr.attendance.view');Auth::require('hr.fingerprint.view');
        if(!FingerprintMigrator::ready()){
            View::render('hr/fingerprint-setup',['title'=>'Fingerprint attendance','active'=>'hr']);return;
        }
        $service=new FP();$db=Database::get();
        $tab=Input::choice($_GET['tab']??'review',['review','history','devices','mappings','import'],'fingerprint section');
        [$start,$end]=Input::range($_GET['start']??date('Y-m-d',strtotime('-6 days')),$_GET['end']??date('Y-m-d'));
        if((strtotime($end)-strtotime($start))/86400>93)throw new ValidationException(['Select no more than 94 days.']);
        $status=Input::choice($_GET['status']??($tab==='review'?'pending':'all'),['all','pending','unmapped','applied','excluded'],'punch status');
        $employee=Input::optionalId($_GET['employee']??null,'Employee');$device=Input::optionalId($_GET['device']??null,'Device');$page=Input::page($_GET['page']??null);
        if($method==='POST'){
            $action=Input::choice($_POST['action']??null,['register','rotate','set_active','map','revoke_mapping','import','resolve','exclude','pair'],'fingerprint action');
            try{
                if($action==='register'||$action==='rotate'){
                    $secret=$action==='register'?$service->register($_POST):$service->rotate(Input::id($_POST['id']??null,'Device'),$_POST);
                    View::render('hr/fingerprint-token',['secret'=>$secret,'title'=>'Device credential','active'=>'hr']);return;
                }
                if($action==='set_active')$service->setActive(Input::id($_POST['id']??null,'Device'),$_POST);
                elseif($action==='map')$service->map($_POST);
                elseif($action==='revoke_mapping')$service->revokeMapping(Input::id($_POST['id']??null,'Mapping'),$_POST);
                elseif($action==='import'){
                    Auth::require('hr.fingerprint.import');$file=$_FILES['csv']??null;
                    if(!is_array($file)||($file['error']??null)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name'])||($file['size']??0)>262144)throw new ValidationException(['Select a CSV file no larger than 256 KiB.']);
                    $csv=file_get_contents($file['tmp_name'],false,null,0,262145);if($csv===false)throw new ValidationException(['Unable to read CSV.']);
                    $r=$service->import(Input::id($_POST['device_id']??null,'Device'),FP::csv($csv));
                    $_SESSION['flash']=$r['inserted'].' new punches · '.$r['duplicates'].' duplicates skipped · '.$r['unmapped'].' need employee mapping.';
                }
                elseif($action==='resolve')$service->resolve(Input::id($_POST['id']??null,'Punch'),$_POST);
                elseif($action==='exclude')$service->exclude(Input::id($_POST['id']??null,'Punch'),$_POST);
                elseif($action==='pair'){$service->applyPair($_POST);$_SESSION['flash']='Fingerprint pair reviewed and saved to attendance.';}
                $_SESSION['flash']??='Fingerprint attendance updated.';
            }catch(ValidationException $e){if(http_response_code()===403)throw $e;$_SESSION['errors']=$e->errors;}
            redirect('/hr/fingerprint?'.http_build_query(compact('tab','start','end','status','employee','device','page')));
        }
        if($method!=='GET'){http_response_code(405);throw new ValidationException(['Method not allowed.']);}
        if(in_array($tab,['devices','mappings'],true))Auth::require('hr.fingerprint.manage');
        if($tab==='import')Auth::require('hr.fingerprint.import');
        $stats=$service->dashboard();$devices=$service->devices();
        $staff=$db->all('SELECT id,name,staff_code,status FROM staff ORDER BY name,id');
        $rows=[];$count=0;$mappings=[];
        if(in_array($tab,['review','history'],true))extract($service->listing($start,$end,$status,$employee,$device,$page),EXTR_OVERWRITE);
        if($tab==='mappings')$mappings=$service->mappings();
        $query=compact('tab','start','end','status','employee','device','page');
        View::render('hr/fingerprint',compact('tab','start','end','status','employee','device','page','stats','devices','staff','rows','count','mappings','query')+['title'=>'Fingerprint attendance','active'=>'hr']);
    }
}
