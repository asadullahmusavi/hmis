<?php
declare(strict_types=1);
/** Isolated access-control regression; never uses the configured hospital database. */
if(PHP_SAPI!=='cli')exit;
ob_start();
$file=sys_get_temp_dir().'/hmis-access-'.bin2hex(random_bytes(12)).'.sqlite';
putenv('APP_ENV=testing');putenv('DB_DRIVER=sqlite');putenv('DB_DATABASE='.$file);putenv('APP_KEY='.base64_encode(random_bytes(32)));
require dirname(__DIR__).'/app/bootstrap.php';
use App\Support\{AccessRoles,AdminRecovery,Audit,Auth,Database,Migrator,ValidationException};
use App\Services\{ActivityLog,UserAccess};
session_start();$_SERVER['REMOTE_ADDR']='127.0.0.1';$passed=$failed=0;
function same(mixed $a,mixed $b):void{if($a!==$b)throw new RuntimeException('Expected '.var_export($b,true).', got '.var_export($a,true));}
function check(bool $v):void{if(!$v)throw new RuntimeException('Assertion failed.');}
function test(string $name,callable $fn):void{global $passed,$failed;try{$fn();$passed++;echo "PASS $name\n";}catch(Throwable $e){$failed++;echo "FAIL $name: ".$e->getMessage()."\n";}http_response_code(200);}
function rejects(callable $fn,string $text=''):void{try{$fn();}catch(ValidationException|RuntimeException $e){if($text!==''&&!str_contains(strtolower($e->getMessage()),strtolower($text)))throw new RuntimeException('Wrong rejection: '.$e->getMessage());http_response_code(200);return;}throw new RuntimeException('Invalid request accepted.');}
function actor(string $key):void{global $users,$db;$id=$users[$key];$_SESSION['user_id']=$id;$_SESSION['auth_version']=(int)$db->value('SELECT auth_version FROM users WHERE id=?',[$id]);}
try{
 Migrator::run();$db=Database::get();$service=new UserAccess();$users=[];$secret='Synthetic-'.bin2hex(random_bytes(12));$hash=password_hash($secret,PASSWORD_DEFAULT);
 foreach(['admin','admin2','accountant','finance_controller','financial_auditor','doctor']as$role)$users[$role]=$db->insert('users',['name'=>'Synthetic '.$role,'email'=>$role.'@example.test','role'=>$role==='admin2'?'admin':$role,'active'=>1,'auth_version'=>1,'must_change_password'=>0,'password_hash'=>$hash,'created_at'=>now(),'updated_at'=>now()]);
 actor('admin');
 test('Built-in permissions work before optional custom-role migration',function(){same(AccessRoles::ready(),false);check(Auth::can('users.manage'));actor('financial_auditor');check(Auth::can('accounting.view'));check(!Auth::can('accounting.post'));actor('admin');});
 test('Role migration preserves users and is repeatable',function()use($db){AccessRoles::migrate();AccessRoles::migrate();same((int)$db->value('SELECT COUNT(*) FROM users'),6);same(AccessRoles::ready(),true);});
 $profile=['code'=>'custom_finance_view','label'=>'Finance observer','permissions'=>['accounting.view'],'active'=>'1','current_password'=>$secret];
 test('Custom roles reject wildcards, unknown permissions and admin administration',function()use($service,$profile){foreach(['*','users.manage','audit.view','finance.post','invented.edit']as$p)rejects(fn()=>$service->saveRole([...$profile,'permissions'=>[$p]]),'reserved');});
 test('Action permissions require view and a landing page',function()use($service,$profile){rejects(fn()=>$service->saveRole([...$profile,'permissions'=>['accounting.post']]),'landing');rejects(fn()=>$service->saveRole([...$profile,'permissions'=>['dashboard.view','patients.write']]),'patients.view');});
 $role=$service->saveRole($profile);
 test('Custom role stores only explicit permissions',function(){same(AccessRoles::permissions('custom_finance_view'),['accounting.view']);});
 $newPassword='Temporary-'.bin2hex(random_bytes(12));
 $input=['name'=>'Synthetic observer','email'=>'observer@example.test','role'=>'custom_finance_view','password'=>$newPassword,'password_confirmation'=>$newPassword,'current_password'=>$secret];
 $observer=$service->create($input);$users['observer']=$observer;
 test('New account requires password change and stores a hash',function()use($db,$observer,$newPassword){$r=$db->one('SELECT * FROM users WHERE id=?',[$observer]);same((int)$r['must_change_password'],1);check(password_verify($newPassword,$r['password_hash']));check($newPassword!==$r['password_hash']);});
 test('Wrong administrator password prevents writes',function()use($db,$service,$input){$before=$db->value('SELECT COUNT(*) FROM users');rejects(fn()=>$service->create([...$input,'email'=>'blocked@example.test','current_password'=>'wrong-password']),'incorrect');same($db->value('SELECT COUNT(*) FROM users'),$before);});
 test('Duplicate email and unknown role are rejected',function()use($service,$input){rejects(fn()=>$service->create($input),'already');rejects(fn()=>$service->create([...$input,'email'=>'x@example.test','role'=>'nonexistent']),'active role');});
 test('Custom observer cannot write finance or administer users',function()use($service,$input){actor('observer');check(Auth::can('accounting.view'));check(!Auth::can('accounting.post'));rejects(fn()=>$service->create($input),'permission');actor('admin');});
 $edit=['name'=>'Observer revised','email'=>'observer@example.test','role'=>'accountant','active'=>'1','version'=>'1','current_password'=>$secret];
 $service->update($observer,$edit);
 test('Role change revokes prior session version',function()use($db,$observer){same((int)$db->value('SELECT auth_version FROM users WHERE id=?',[$observer]),2);$_SESSION['user_id']=$observer;$_SESSION['auth_version']=1;same(Auth::user(),null);actor('admin');});
 test('Stale account edits are rejected',fn()=>rejects(fn()=>$service->update($observer,$edit),'changed'));
 test('Administrator cannot change own role or disable self',function()use($service,$users,$secret){$v=['name'=>'Synthetic admin','email'=>'admin@example.test','role'=>'doctor','active'=>'1','version'=>'1','current_password'=>$secret];rejects(fn()=>$service->update($users['admin'],$v),'own');rejects(fn()=>$service->update($users['admin'],[...$v,'role'=>'admin','active'=>'0']),'own');});
 $service->update($observer,[...$edit,'role'=>'custom_finance_view','version'=>'2']);
 test('Assigned active custom roles cannot be disabled',fn()=>rejects(fn()=>$service->saveRole([...$profile,'version'=>'1','active'=>'0']),'reassign'));
 $before=(int)$db->value('SELECT auth_version FROM users WHERE id=?',[$observer]);
 $service->saveRole([...$profile,'version'=>'1','permissions'=>['accounting.view','accounting.export']]);
 test('Custom role update invalidates all assigned user sessions',function()use($db,$observer,$before){same((int)$db->value('SELECT auth_version FROM users WHERE id=?',[$observer]),$before+1);same(AccessRoles::permissions('custom_finance_view'),['accounting.export','accounting.view']);});
 test('Stale role versions are rejected',fn()=>rejects(fn()=>$service->saveRole([...$profile,'version'=>'1']),'changed'));
 test('Revocation keeps password and audit history',function()use($service,$db,$observer,$secret){$before=$db->one('SELECT password_hash,auth_version FROM users WHERE id=?',[$observer]);$service->revoke($observer,['current_password'=>$secret,'version'=>(string)$before['auth_version']]);same($db->value('SELECT password_hash FROM users WHERE id=?',[$observer]),$before['password_hash']);same((int)$db->value('SELECT auth_version FROM users WHERE id=?',[$observer]),(int)$before['auth_version']+1);});
 test('Finance audit is scoped and cannot be broadened with filters',function(){Audit::log('view','patients',1,['name']);Audit::log('report','accounting_reports',null,['trial-balance']);actor('financial_auditor');$r=(new ActivityLog())->search([]);check(count($r['rows'])>0);foreach($r['rows']as$row)check(str_starts_with($row['entity'],'accounting_'));same((new ActivityLog())->search(['entity'=>'patients'])['count'],0);check((new ActivityLog())->search([],true)['count']>0);actor('admin');});
 test('Clinical roles cannot read activity log',function(){actor('doctor');rejects(fn()=>(new ActivityLog())->search([]),'permission');actor('admin');});
 test('Administrator can distinguish actor from target user',function()use($observer){$r=(new ActivityLog())->search(['target'=>(string)$observer]);check($r['count']>0);foreach($r['rows']as$row){same($row['entity'],'users');same((int)$row['entity_id'],$observer);}});
 $recovery='Recovery-'.bin2hex(random_bytes(12));
 test('Recovery refuses unknown, disabled and non-admin accounts',function()use($db,$recovery,$observer){$old=$db->value('SELECT password_hash FROM users WHERE id=?',[$observer]);rejects(fn()=>AdminRecovery::reset('missing@example.test',$recovery),'No active');rejects(fn()=>AdminRecovery::reset('observer@example.test',$recovery),'No active');same($db->value('SELECT password_hash FROM users WHERE id=?',[$observer]),$old);});
 test('Recovery changes only chosen administrator, revokes sessions and requires password change',function()use($db,$users,$recovery,$secret){$other=$db->one('SELECT * FROM users WHERE id=?',[$users['admin2']]);AdminRecovery::reset('admin@example.test',$recovery);$u=$db->one('SELECT * FROM users WHERE id=?',[$users['admin']]);check(password_verify($recovery,$u['password_hash']));check(!password_verify($secret,$u['password_hash']));same((int)$u['auth_version'],2);same((int)$u['must_change_password'],1);same(Auth::user(),null);same($db->one('SELECT * FROM users WHERE id=?',[$users['admin2']]),$other);actor('admin2');});
 test('Recovery refuses weak or reused passwords',function()use($recovery){rejects(fn()=>AdminRecovery::reset('admin@example.test','weak'));rejects(fn()=>AdminRecovery::reset('admin@example.test',$recovery),'new');});
 test('Activity contains no plaintext secrets',function()use($db,$secret,$newPassword,$recovery){$text=json_encode($db->all('SELECT * FROM audit_logs'));foreach([$secret,$newPassword,$recovery]as$value)check(!str_contains($text,$value));$r=$db->one("SELECT * FROM audit_logs WHERE action='password_reset_cli' ORDER BY id DESC LIMIT 1");same($r['user_id'],null);});
 test('Malformed activity filters are rejected safely',function(){rejects(fn()=>(new ActivityLog())->search(['action'=>['invalid']]));rejects(fn()=>(new ActivityLog())->search(['start'=>'2026-02-30']));});
 test('Disabled custom roles fail closed even if directly corrupted',function()use($db,$role){$db->update('access_roles',$role,['active'=>0]);actor('observer');same(Auth::user(),null);actor('admin2');});
}catch(Throwable $e){$failed++;echo 'FAIL suite: '.$e->getMessage().' at '.$e->getFile().':'.$e->getLine()."\n";}
finally{@unlink($file);}
echo "Access domain: $passed passed; $failed failed (isolated SQLite).\n";
exit($failed?1:0);
