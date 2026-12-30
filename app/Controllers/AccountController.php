<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Support\{Auth,Audit,Database,View,Validator,ValidationException};
final class AccountController {
    private function home(): string {
        return (Auth::can('accounting.view')&&!Auth::can('patients.view'))?'/accounting':'/dashboard';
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
}
