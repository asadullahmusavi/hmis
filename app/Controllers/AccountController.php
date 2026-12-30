<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Support\{Auth,Audit,Database,View,Validator,ValidationException};
final class AccountController {
    private function home(): string {
        return in_array(Auth::user()['role']??'',['accountant','finance_controller','financial_auditor'],true)?'/accounting':'/dashboard';
    }
    public function login(): void {if(Auth::user()) redirect($this->home());View::render('login',['title'=>'Sign in']);}
    public function authenticate(): void {
        try {
            $email=Validator::text($_POST,'email',190);$password=Validator::password($_POST,'password');
            if(!Auth::attempt($email,$password)) throw new ValidationException(['Email or password is incorrect.']);
            redirect(Auth::user()['must_change_password']?'/account':$this->home());
        } catch(ValidationException $e) {$_SESSION['errors']=$e->errors;redirect('/login');}
    }
    public function account(): void {View::render('account',['title'=>'My account','active'=>'account']);}
    public function updatePassword(): void {
        try {
            $u=Auth::user();$current=Validator::password($_POST,'current_password');$password=Validator::password($_POST,'password');$confirmation=Validator::password($_POST,'password_confirmation');
            if(!password_verify($current,$u['password_hash'])) throw new ValidationException(['The current password is incorrect.']);
            if(strlen($password)<12||strlen($password)>72) throw new ValidationException(['Use a password between 12 and 72 bytes.']);
            if($password!==$confirmation) throw new ValidationException(['The new passwords do not match.']);
            if(password_verify($password,$u['password_hash'])) throw new ValidationException(['Choose a different password.']);
            Database::get()->transaction(function() use($u,$password):void {
                Database::get()->update('users',(int)$u['id'],['password_hash'=>password_hash($password,PASSWORD_DEFAULT),'must_change_password'=>0,'auth_version'=>(int)$u['auth_version']+1,'updated_at'=>now()]);
                Audit::log('password_change','users',(int)$u['id']);
            });
            $_SESSION['auth_version']=(int)$u['auth_version']+1;session_regenerate_id(true);$_SESSION['flash']='Password updated. Other sessions have been invalidated.';redirect($this->home());
        } catch(ValidationException $e) {$_SESSION['errors']=$e->errors;redirect('/account');}
    }
    public function users(): void {
        Auth::require('users.manage');$rows=Database::get()->all('SELECT id,name,email,role,active,created_at FROM users ORDER BY id');
        $roles=(require ROOT.'/config/afghanistan.php')['roles'];View::render('users',compact('rows','roles')+['title'=>'User access','active'=>'users']);
    }
    public function createUser(): void {
        Auth::require('users.manage');
        try {
            $name=Validator::text($_POST,'name',150);$email=strtolower(Validator::text($_POST,'email',190));$password=Validator::password($_POST,'password');$role=(string)($_POST['role']??'');
            if(!filter_var($email,FILTER_VALIDATE_EMAIL)) throw new ValidationException(['Enter a valid email address.']);
            if(strlen($password)<12||strlen($password)>72) throw new ValidationException(['Use a password between 12 and 72 bytes.']);
            $roles=(require ROOT.'/config/afghanistan.php')['roles'];if(!in_array($role,$roles,true)) throw new ValidationException(['Choose a valid role.']);
            Database::get()->transaction(function() use($name,$email,$password,$role):void {
                $id=Database::get()->insert('users',['name'=>$name,'email'=>$email,'password_hash'=>password_hash($password,PASSWORD_DEFAULT),'role'=>$role,'active'=>1,'must_change_password'=>1,'created_at'=>now(),'updated_at'=>now()]);
                Audit::log('create','users',$id,['name','email','role']);
            });$_SESSION['flash']='User created. A password change is required on first sign-in.';
        } catch(ValidationException $e) {$_SESSION['errors']=$e->errors;}
        catch(\Throwable $e) {$_SESSION['errors']=['The account could not be created. Check for a duplicate email address.'];}
        redirect('/users');
    }
    public function toggle(int $id): void {
        Auth::require('users.manage');
        try {
            if($id===Auth::id()) throw new ValidationException(['You cannot disable your own account.']);
            Database::get()->transaction(function() use($id):void {
                // Serialize account administration to protect the last active administrator.
                Database::get()->one('SELECT version FROM schema_migrations WHERE version=?'.Database::get()->lock(),['001_initial']);
                $row=Database::get()->one('SELECT * FROM users WHERE id=?'.Database::get()->lock(),[$id]);
                if(!$row) throw new ValidationException(['Account not found.']);
                if($row['role']==='admin' && (int)$row['active'] && (int)Database::get()->value("SELECT COUNT(*) FROM users WHERE role='admin' AND active=1")<=1) throw new ValidationException(['The last administrator must stay active.']);
                Database::get()->update('users',$id,['active'=>(int)$row['active']?0:1,'auth_version'=>(int)$row['auth_version']+1,'updated_at'=>now()]);Audit::log('toggle_access','users',$id,['active']);
            });$_SESSION['flash']='Account access updated.';
        } catch(ValidationException $e) {$_SESSION['errors']=$e->errors;}
        redirect('/users');
    }
}
