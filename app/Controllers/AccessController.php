<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Services\UserAccess;
use App\Support\{AccessRoles,Auth,Audit,Database,AccountingInput as Input,Validator,ValidationException,View};

final class AccessController {
    public function dispatch(string $method,string $path): void {
        Auth::require('users.manage');$db=Database::get();$roles=AccessRoles::choices();
        if($method==='POST'){
            $return='/users';$service=new UserAccess();
            try {
                if($path==='/users'){$id=$service->create($_POST);$return='/users/'.$id;}
                elseif($path==='/roles'){
                    $return='/roles';
                    if(AccessRoles::ready()&&is_string($_POST['code']??null)){
                        $existing=$db->value('SELECT id FROM access_roles WHERE code=?',[$_POST['code']]);
                        if($existing)$return.='?edit='.(int)$existing;
                    }
                    $id=$service->saveRole($_POST);$return='/roles?edit='.$id;
                }
                elseif(preg_match('#^/users/(\d+)(/revoke)?$#',$path,$m)){
                    $id=Input::id($m[1]);$return='/users/'.$id;
                    if(isset($m[2]))$service->revoke($id,$_POST);else $service->update($id,$_POST);
                }else{http_response_code(404);throw new ValidationException(['Access action not found.']);}
                $_SESSION['flash']='Access settings saved. Affected sessions were invalidated where required.';
            }catch(ValidationException $e){
                if(in_array(http_response_code(),[403,404],true))throw $e;
                $_SESSION['errors']=$e->errors;
                $safe=array_intersect_key($_POST,array_flip(['name','email','role','active','code','label','version']));
                $safe=array_filter($safe,'is_string');
                if(is_array($_POST['permissions']??null))$safe['permissions']=array_values(array_filter($_POST['permissions'],'is_string'));
                if(strlen(serialize($safe))<12000)$_SESSION['old']=$safe;
            }
            redirect($return);
        }
        if($method!=='GET'){http_response_code(405);throw new ValidationException(['Method not allowed.']);}
        if($path==='/users'){
            $q=Validator::text($_GET,'q',190,false)??'';$role=Validator::text($_GET,'role',40,false)??'';
            $state=Input::choice($_GET['state']??'',['','0','1'],'access filter');
            if($role!==''&&!array_key_exists($role,$roles))throw new ValidationException(['Unknown role filter.']);
            $where=['1=1'];$params=[];
            if($q!==''){$like='%'.str_replace(['!','%','_'],['!!','!%','!_'],$q).'%';$where[]="(name LIKE ? ESCAPE '!' OR email LIKE ? ESCAPE '!')";$params[]=$like;$params[]=$like;}
            if($role!==''){$where[]='role=?';$params[]=$role;}
            if($state!==''){$where[]='active=?';$params[]=(int)$state;}
            $sql=implode(' AND ',$where);$count=(int)$db->value('SELECT COUNT(*) FROM users WHERE '.$sql,$params);
            $page=min(Input::page($_GET['page']??null),max(1,(int)ceil($count/25)));
            $rows=$db->all('SELECT id,name,email,role,active,auth_version,must_change_password FROM users WHERE '.$sql.' ORDER BY name,id LIMIT 25 OFFSET '.(($page-1)*25),$params);
            $totals=$db->one("SELECT COUNT(*) AS total,COALESCE(SUM(active),0) AS active_count,COALESCE(SUM(CASE WHEN role='admin' AND active=1 THEN 1 ELSE 0 END),0) AS admins FROM users");
            View::render('access/users',compact('rows','roles','q','role','state','count','page','totals')+['title'=>'Users & access','active'=>'users']);return;
        }
        if(preg_match('#^/users/(\d+)$#',$path,$m)){
            $target=$db->one('SELECT id,name,email,role,active,auth_version,must_change_password FROM users WHERE id=?',[Input::id($m[1])]);
            if(!$target){http_response_code(404);throw new ValidationException(['User not found.']);}
            $permissions=AccessRoles::permissions($target['role']);
            Audit::log('view_access','users',(int)$target['id']);
            View::render('access/user',compact('target','roles','permissions')+['title'=>'Manage user access','active'=>'users']);return;
        }
        if($path==='/roles'){
            $builtin=AccessRoles::builtins();$catalog=AccessRoles::catalog();$ready=AccessRoles::ready();
            $custom=$ready?$db->all('SELECT * FROM access_roles ORDER BY label,id'):[];
            $selected=Input::optionalId($_GET['edit']??null,'Role');$editing=null;
            foreach($custom as$row)if((int)$row['id']===$selected)$editing=$row;
            if($selected&&!$editing)throw new ValidationException(['Custom role not found.']);
            View::render('access/roles',compact('builtin','catalog','custom','ready','editing')+['title'=>'Roles & permissions','active'=>'roles']);return;
        }
        http_response_code(404);throw new ValidationException(['Access page not found.']);
    }
}
