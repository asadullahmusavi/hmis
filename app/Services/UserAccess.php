<?php
declare(strict_types=1);
namespace App\Services;
use App\Support\{AccessRoles,Auth,Audit,Database,AccountingInput as Input,Validator,ValidationException};

/** All access changes are serialized, reauthenticated, version checked and audited. */
final class UserAccess
{
    private Database $db;
    public function __construct(){ $this->db=Database::get(); }
    private function write(array $input,callable $fn): mixed {
        Auth::require('users.manage');
        Auth::reauthenticate(Validator::password($input,'current_password'));
        return $this->db->transaction(function()use($fn){
            $this->db->one('SELECT version FROM schema_migrations WHERE version=?'.$this->db->lock(),['001_initial']);
            Auth::require('users.manage');return $fn();
        });
    }
    private function password(array $input): string {
        $p=Validator::password($input,'password');
        if(strlen($p)<12||strlen($p)>72)throw new ValidationException(['Use 12–72 bytes for the temporary password.']);
        if($p!==Validator::password($input,'password_confirmation'))throw new ValidationException(['Temporary passwords do not match.']);
        return $p;
    }
    private function identity(array $input): array {
        $name=Validator::text($input,'name',150);$email=strtolower(Validator::text($input,'email',190));
        $role=Validator::text($input,'role',40);
        if(!filter_var($email,FILTER_VALIDATE_EMAIL))throw new ValidationException(['Enter a valid email address.']);
        if(!AccessRoles::valid($role))throw new ValidationException(['Choose an active role.']);
        return compact('name','email','role');
    }
    public function create(array $input): int {
        return $this->write($input,function()use($input):int {
            $data=$this->identity($input);$password=$this->password($input);
            if($this->db->value('SELECT id FROM users WHERE email=?',[$data['email']]))throw new ValidationException(['This email is already registered.']);
            $id=$this->db->insert('users',$data+['password_hash'=>password_hash($password,PASSWORD_DEFAULT),'active'=>1,'auth_version'=>1,'must_change_password'=>1,'created_at'=>now(),'updated_at'=>now()]);
            Audit::log('create','users',$id,['name','email','role:'.$data['role']]);return $id;
        });
    }
    public function update(int $id,array $input): void {
        $this->write($input,function()use($id,$input):void {
            $row=$this->db->one('SELECT * FROM users WHERE id=?'.$this->db->lock(),[$id]);
            if(!$row)throw new ValidationException(['User not found.']);
            if(Input::id($input['version']??null)!==(int)$row['auth_version'])throw new ValidationException(['This account changed. Reload before saving.']);
            $data=$this->identity($input);
            $data['active']=(int)Input::choice($input['active']??null,['0','1'],'access status');
            if($id===Auth::id()&&($data['role']!==$row['role']||$data['active']!==(int)$row['active']))throw new ValidationException(['You cannot change your own role or access status.']);
            if($row['role']==='admin'&&(int)$row['active']===1&&($data['role']!=='admin'||!$data['active'])&&(int)$this->db->value("SELECT COUNT(*) FROM users WHERE role='admin' AND active=1")<=1)throw new ValidationException(['The last active administrator must remain active.']);
            if($this->db->value('SELECT id FROM users WHERE email=? AND id<>?',[$data['email'],$id]))throw new ValidationException(['This email is already registered.']);
            $fields=[];foreach($data as$key=>$value)if((string)$row[$key]!== (string)$value)$fields[]=in_array($key,['role','active'],true)?$key.':'.$row[$key].' -> '.$value:$key;
            if(!$fields)return;
            $version=(int)$row['auth_version']+1;
            $this->db->update('users',$id,$data+['auth_version'=>$version,'updated_at'=>now()]);
            Audit::log('access_update','users',$id,$fields);
            if($id===Auth::id())$_SESSION['auth_version']=$version;
        });
    }
    public function revoke(int $id,array $input): void {
        $this->write($input,function()use($id,$input):void {
            $row=$this->db->one('SELECT auth_version FROM users WHERE id=?'.$this->db->lock(),[$id]);
            if(!$row)throw new ValidationException(['User not found.']);
            if(Input::id($input['version']??null)!==(int)$row['auth_version'])throw new ValidationException(['This account changed. Reload before revoking sessions.']);
            $this->db->update('users',$id,['auth_version'=>(int)$row['auth_version']+1,'updated_at'=>now()]);
            Audit::log('sessions_revoked','users',$id,['auth_version']);
            // Deliberately do not preserve the requesting session when revoking self.
        });
    }
    public function saveRole(array $input): int {
        return $this->write($input,function()use($input):int {
            if(!AccessRoles::ready())throw new ValidationException(['Install the additive access-role migration first.']);
            $code=Validator::text($input,'code',40);$label=Validator::text($input,'label',100);
            if(!preg_match('/^custom_[a-z0-9_]{1,32}$/',$code))throw new ValidationException(['Use a role code beginning custom_ followed by lowercase letters, numbers or underscores.']);
            $raw=$input['permissions']??[];
            if(!is_array($raw)||count($raw)>150)throw new ValidationException(['Select valid permissions.']);
            foreach($raw as$p)if(!is_string($p)||!isset(AccessRoles::catalog()[$p]))throw new ValidationException(['Unknown or reserved permission.']);
            $permissions=array_values(array_unique($raw));sort($permissions);
            if(!$permissions)throw new ValidationException(['A role must have at least one explicit permission.']);
            if(!in_array('dashboard.view',$permissions,true)&&!in_array('accounting.view',$permissions,true))throw new ValidationException(['Include dashboard.view or accounting.view for an accessible landing page.']);
            foreach($permissions as$p){
                $prefix=explode('.',$p)[0];
                if($prefix==='accounting'&&!in_array('accounting.view',$permissions,true))throw new ValidationException(['Accounting permissions require accounting.view.']);
                if(!str_ends_with($p,'.view')&&isset(AccessRoles::catalog()[$prefix.'.view'])&&!in_array($prefix.'.view',$permissions,true))throw new ValidationException(['Include '.$prefix.'.view with its action permissions.']);
            }
            $active=(int)Input::choice($input['active']??'1',['0','1'],'role status');
            $role=$this->db->one('SELECT * FROM access_roles WHERE code=?'.$this->db->lock(),[$code]);
            if(!$active&&$this->db->value('SELECT id FROM users WHERE role=? AND active=1',[$code]))throw new ValidationException(['Reassign or disable active users before deactivating their role.']);
            if($role){
                if(Input::id($input['version']??null)!==(int)$role['record_version'])throw new ValidationException(['This role changed. Reload before saving.']);
                $old=json_decode($role['permissions_json'],true,512,JSON_THROW_ON_ERROR);
                $fields=['label','active'];
                foreach(array_diff($permissions,$old)as$p)$fields[]='grant:'.$p;
                foreach(array_diff($old,$permissions)as$p)$fields[]='remove:'.$p;
                $this->db->update('access_roles',(int)$role['id'],['label'=>$label,'permissions_json'=>json_encode($permissions,JSON_THROW_ON_ERROR),'active'=>$active,'record_version'=>(int)$role['record_version']+1,'updated_at'=>now()]);
                $this->db->execute('UPDATE users SET auth_version=auth_version+1,updated_at=? WHERE role=?',[now(),$code]);
                Audit::log('role_update','access_roles',(int)$role['id'],$fields);return (int)$role['id'];
            }
            if(($input['version']??'')!=='')throw new ValidationException(['Role no longer exists. Reload before saving.']);
            $id=$this->db->insert('access_roles',['code'=>$code,'label'=>$label,'permissions_json'=>json_encode($permissions,JSON_THROW_ON_ERROR),'active'=>$active,'record_version'=>1,'created_by'=>Auth::id(),'created_at'=>now(),'updated_at'=>now()]);
            Audit::log('role_create','access_roles',$id,array_map(static fn($p)=>'grant:'.$p,$permissions));return $id;
        });
    }
}
