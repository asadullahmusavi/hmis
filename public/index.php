<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use App\Support\{Security,Auth,View,ValidationException};
use App\Controllers\{HospitalController,AccountController,BedBoardController,WorkspaceController};
header_remove('X-Powered-By');
$method=$_SERVER['REQUEST_METHOD'];$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)?:'/';
// A fixed, machine-authenticated endpoint, isolated from browser sessions/CSRF.
if($path==='/api/hr/fingerprint/punches'){(new \App\Controllers\FingerprintController())->api($method);exit;}
Security::start();
try {
    if($method==='POST') Security::verify();
    if($method==='GET' && $path==='/health') {header('Content-Type: application/json');echo '{"status":"ok","service":"hmis"}';exit;}
    if($method==='GET' && $path==='/login') {(new AccountController())->login();exit;}
    if($method==='POST' && $path==='/login') {(new AccountController())->authenticate();exit;}
    if(!Auth::user()) redirect('/login');
    if($method==='POST' && $path==='/logout') {Auth::logout();redirect('/login');}
    if($method==='POST' && $path==='/locale') {$l=$_POST['locale']??'en';if(in_array($l,['en','fa','ps'],true)) $_SESSION['locale']=$l;redirect('/dashboard');}
    if((int)Auth::user()['must_change_password'] && !in_array($path,['/account','/account/password'],true)) redirect('/account');
    if($method==='GET' && ($path==='/'||$path==='/dashboard')) {(new HospitalController())->dashboard();exit;}
    if(str_starts_with($path,'/patients/manage/')) {(new \App\Controllers\PatientRegistryController())->dispatch($method,$path);exit;}
    if($path==='/trash'||str_starts_with($path,'/trash/')) {(new \App\Controllers\TrashController())->dispatch($method,$path);exit;}
    if($method==='GET' && $path==='/workspace') {(new WorkspaceController())->index();exit;}
    if($method==='GET' && $path==='/bed-board') {(new BedBoardController())->index();exit;}
    if($method==='POST' && $path==='/bed-board/transfer') {(new BedBoardController())->transfer();exit;}
    if($method==='GET' && $path==='/account') {(new AccountController())->account();exit;}
    if($method==='POST' && $path==='/account/password') {(new AccountController())->updatePassword();exit;}
    if($path==='/users'||str_starts_with($path,'/users/')||$path==='/roles') {(new \App\Controllers\AccessController())->dispatch($method,$path);exit;}
    if($method==='POST' && in_array($path,['/intake/duplicates','/intake/admission-context','/intake/reference'],true)) {(new \App\Controllers\IntakeController())->dispatch($path);exit;}
    if($method==='GET' && $path==='/references') {(new HospitalController())->references();exit;}
    if($path==='/hr/fingerprint'){(new \App\Controllers\FingerprintController())->dispatch($method);exit;}
    if($path==='/hr'||str_starts_with($path,'/hr/')) {(new \App\Controllers\EmployeeController())->dispatch($method,$path);exit;}
    if($path==='/printing'||str_starts_with($path,'/printing/')) {(new \App\Controllers\PrintingController())->dispatch($method,$path);exit;}
    if($path==='/accounting'||str_starts_with($path,'/accounting/')) {(new \App\Controllers\AccountingController())->dispatch($method,$path);exit;}
    if($path==='/finance'||str_starts_with($path,'/finance/')) {
        if(\App\Support\AccountingMigrator::ready()) {
            Auth::require('accounting.view');
            if($method==='GET') redirect('/accounting');
            throw new ValidationException(['The reviewed accounting ledger is active. Legacy finance writes are disabled.']);
        }
        (new \App\Controllers\FinanceController())->handle($method,$path);exit;
    }
    if($method==='GET' && $path==='/assistant') {(new \App\Controllers\ReportAssistantController())->index();exit;}
    if($method==='POST' && $path==='/assistant/report') {(new \App\Controllers\ReportAssistantController())->report();exit;}
    if($method==='GET' && $path==='/reports') {(new HospitalController())->reports();exit;}
    if($method==='GET' && $path==='/audit') {(new \App\Controllers\ActivityController())->index();exit;}
    if($method==='GET' && preg_match('#^/modules/patients/([1-9][0-9]{0,17})/health$#',$path,$match)) {
        (new HospitalController())->patientHealth((int)$match[1]);exit;
    }
    if(preg_match('#^/modules/([a-z_]+)(?:/(create|\d+))?(?:/(edit|[a-z_]+))?$#',$path,$matches)) {
        $key=$matches[1];$part=$matches[2]??null;$action=$matches[3]??null;$controller=new HospitalController();
        if($method==='GET' && !$part) $controller->index($key);
        elseif($method==='GET' && $part==='create') $controller->form($key);
        elseif($method==='POST' && !$part) $controller->save($key);
        elseif($method==='GET' && ctype_digit($part??'') && $action==='edit') $controller->form($key,(int)$part);
        elseif($method==='GET' && ctype_digit($part??'') && !$action) $controller->show($key,(int)$part);
        elseif($method==='POST' && ctype_digit($part??'') && !$action) $controller->save($key,(int)$part);
        elseif($method==='POST' && ctype_digit($part??'') && $action) $controller->action($key,(int)$part,$action);
        else {http_response_code(405);View::render('error',['title'=>'Method not allowed','message'=>'This action is not available.']);}
        exit;
    }
    http_response_code(404);View::render('error',['title'=>'Page not found','message'=>'The requested page does not exist.']);
} catch(ValidationException $e) {
    if(http_response_code()<400) http_response_code(422);
    View::render('error',['title'=>'Request could not be completed','message'=>implode(' ',$e->errors)]);
} catch(Throwable $e) {
    $ref=bin2hex(random_bytes(6));
    $line=date('c').' '.$ref.' '.get_class($e).' '.$e->getFile().':'.$e->getLine().' code='.$e->getCode().PHP_EOL;
    @file_put_contents(ROOT.'/storage/logs/app.log',$line,FILE_APPEND|LOCK_EX);
    if(env('APP_ENV')==='testing') error_log($e->getMessage().' at '.$e->getFile().':'.$e->getLine());
    http_response_code(500);
    // A database error must not cause another authenticated layout database query.
    $message='The request could not be completed. No success has been assumed. Reference: '.$ref;
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><title>HMIS · Request failed</title><link rel="stylesheet" href="/assets/app.css"><main class="error-standalone"><h1>Something needs attention</h1><p>'.e($message).'</p><p>For a new installation, run the included XAMPP setup script first.</p><a href="/dashboard">Return to overview</a></main></html>';
}
