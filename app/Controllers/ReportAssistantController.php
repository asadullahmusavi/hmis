<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Services\ReportAssistant;
use App\Support\{Auth,ValidationException,View};

final class ReportAssistantController
{
    public function index():void {
        Auth::require('dashboard.view');
        if(!ReportAssistant::available()){
            http_response_code(403);throw new ValidationException(['No reporting datasets are available to your role.']);
        }
        View::render('assistant',['title'=>'HMIS AI','active'=>'assistant','assistantReport'=>null,'assistantError'=>'','assistantQuery'=>'']);
    }

    public function report():void {
        Auth::require('dashboard.view');
        $json=str_contains($_SERVER['HTTP_ACCEPT']??'','application/json');
        $report=null;$error='';$query=$_POST['query']??null;
        try {
            $report=(new ReportAssistant())->generate($query);
        }catch(ValidationException $e){
            if(http_response_code()<400)http_response_code(422);
            $error=implode(' ',array_map('t',$e->errors));
        }
        if($json){
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($report?['ok'=>true,'report'=>$report]:['ok'=>false,'message'=>$error],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            return;
        }
        // Do not echo arbitrary free text back into the page or session.
        // Successful reports contain only validated dates and fixed labels.
        View::render('assistant',['title'=>'HMIS AI','active'=>'assistant','assistantReport'=>$report,
            'assistantError'=>$error,'assistantQuery'=>'']);
    }
}
