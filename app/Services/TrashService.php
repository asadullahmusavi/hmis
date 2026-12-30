<?php
declare(strict_types=1);
namespace App\Services;
use App\Support\{Auth,Audit,Database,Security,TrashMigration,Validator,ValidationException};

/** Reversible archive of unused catalog and patient registration rows; never clinical or posted records. */
final class TrashService {
    public const MODULES=['patients'=>['table'=>'patients','label'=>'Patients'],'medicines'=>['table'=>'medicines','label'=>'Medicines'],'suppliers'=>['table'=>'suppliers','label'=>'Suppliers'],'services'=>['table'=>'service_catalog','label'=>'Service catalog']];
    public const RETAIN_DAYS=30;
    private Database $db;
    public function __construct(){ $this->db=Database::get(); }
    public static function offered(string $key):bool {
        return isset(self::MODULES[$key]) && Auth::can('trash.manage') && TrashMigration::ready() && ($key!=='patients'||PatientRegistry::canManage());
    }
    private function authorize():void {
        Auth::require('trash.manage');
        if(!TrashMigration::ready())throw new ValidationException(['Trash is not installed. Run the CLI upgrade first.']);
    }
    private function table(string $module):string {
        if(!isset(self::MODULES[$module]))throw new ValidationException(['This record type is protected from deletion.']);
        if($module==='patients'&&!PatientRegistry::ready())throw new ValidationException(['Install patient registry management before using patient Trash.']);
        return self::MODULES[$module]['table'];
    }
    private function confirmed(array $input):string {
        if(($input['confirm']??null)!=='1')throw new ValidationException(['Confirm the action before continuing.']);
        return Validator::text($input,'reason',500);
    }
    private function quote(string $name):string {
        if(!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D',$name))throw new ValidationException(['An unrecognized dependency prevents safe deletion.']);
        return chr(96).$name.chr(96);
    }
    /** Discover incoming FKs, including optional installed modules. The parent
     * is locked first; foreign-key enforcement protects concurrent inserts. */
    private function assertUnreferenced(string $table,int $id):void {
        $refs=[];
        if($this->db->driver==='sqlite'){
            if((int)$this->db->value('PRAGMA foreign_keys')!==1)throw new ValidationException(['Foreign-key enforcement must be enabled.']);
            foreach($this->db->all("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'") as $child){
                $name=(string)$child['name'];
                foreach($this->db->all('PRAGMA foreign_key_list('.$this->quote($name).')') as $fk){
                    if(strcasecmp((string)$fk['table'],$table)!==0)continue;
                    $refs[]=['child'=>$name,'column'=>$fk['from'],'target'=>$fk['to']?:'id'];
                }
            }
        }else{
            if((int)$this->db->value('SELECT @@FOREIGN_KEY_CHECKS')!==1)throw new ValidationException(['Foreign-key enforcement must be enabled.']);
            $schema=$this->db->value('SELECT DATABASE()');
            foreach($this->db->all('SELECT TABLE_SCHEMA AS child_schema,TABLE_NAME AS child,COLUMN_NAME AS column_name,REFERENCED_COLUMN_NAME AS target FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME=?',[$table]) as $fk){
                if($fk['child_schema']!==$schema)throw new ValidationException(['A cross-database dependency prevents safe deletion.']);
                $refs[]=['child'=>$fk['child'],'column'=>$fk['column_name'],'target'=>$fk['target']];
            }
        }
        foreach($refs as $ref){
            if($ref['target']!=='id')throw new ValidationException(['A nonstandard reference requires manual review.']);
            $sql='SELECT '.$this->quote($ref['column']).' FROM '.$this->quote($ref['child']).' WHERE '.$this->quote($ref['column']).'=? LIMIT 1'.$this->db->lock();
            if($this->db->one($sql,[$id]))throw new ValidationException(['This record is referenced by existing records. Deletion is blocked to preserve history.']);
        }
    }
    public function assertPatientUnused(int $id):void {
        $this->authorize();Auth::require('patients.write');
        if(!PatientRegistry::ready())throw new ValidationException(['Install patient registry management first.']);
        $this->assertUnreferenced('patients',$id);
    }
    public function preview(string $module,int $id):array {
        $this->authorize();$table=$this->table($module);Auth::require($module.'.write');
        $row=$this->db->one('SELECT * FROM '.$this->quote($table).' WHERE id=?',[$id]);
        if(!$row)throw new ValidationException(['Record not found in the active register.']);
        if($module==='patients'&&PatientRegistry::state($id))throw new ValidationException(['Reactivate or unmerge the patient before considering Trash.']);
        return $row;
    }
    public function move(string $module,int $id,array $input):int {
        $this->authorize();$table=$this->table($module);Auth::require($module.'.write');
        $reason=$this->confirmed($input);$version=$input['_version']??null;
        if(!is_string($version)||!ctype_digit($version))throw new ValidationException(['Reload the record before deleting.']);
        return $this->db->transaction(function()use($module,$table,$id,$version,$reason):int{
            if($module==='patients')PatientRegistry::lockGate();
            $row=$this->db->one('SELECT * FROM '.$this->quote($table).' WHERE id=?'.$this->db->lock(),[$id]);
            if(!$row||(int)$version!==(int)$row['record_version'])throw new ValidationException(['The record changed or was already moved. Reload before continuing.']);
            if($module==='patients'&&PatientRegistry::state($id,true))throw new ValidationException(['Archived or merged patients cannot be moved to Trash.']);
            $this->assertUnreferenced($table,$id);
            $snapshot=Security::encrypt(json_encode(['module'=>$module,'id'=>$id,'row'=>$row,'reason'=>$reason],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
            $at=now();
            $trashId=$this->db->insert('record_trash',['module_key'=>$module,'record_id'=>$id,'active_marker'=>1,'state'=>'trashed','snapshot_cipher'=>$snapshot,'reason_cipher'=>Security::encrypt($reason),'deleted_by'=>Auth::id(),'deleted_at'=>$at,'retain_until'=>date('Y-m-d H:i:s',strtotime($at.' +'.self::RETAIN_DAYS.' days'))]);
            if($this->db->execute('DELETE FROM '.$this->quote($table).' WHERE id=? AND record_version=?',[$id,(int)$version])!==1)throw new ValidationException(['The record changed. Nothing was moved.']);
            Audit::log('trash_move',$table,$id,['record_trash_id','record_version']);
            return $trashId;
        });
    }
    private function decoded(array $entry):array {
        $data=json_decode(Security::decrypt($entry['snapshot_cipher']??null),true);
        if(!is_array($data)||($data['module']??null)!==$entry['module_key']||(int)($data['id']??0)!==(int)$entry['record_id']||!is_array($data['row']??null)||(int)($data['row']['id']??0)!==(int)$entry['record_id']||!is_string($data['reason']??null))throw new ValidationException(['The archive cannot be read. Preserve it and contact the administrator.']);
        return $data;
    }
    public function item(int $id,bool $lock=false):array {
        $this->authorize();
        $entry=$this->db->one('SELECT * FROM record_trash WHERE id=?'.($lock?$this->db->lock():''),[$id]);
        if(!$entry)throw new ValidationException(['Trash entry not found.']);
        $this->table($entry['module_key']);
        return $entry;
    }
    public function describe(array $entry):array {
        $this->authorize();
        $entry['label']='Record #'.$entry['record_id'];$entry['reason']=Security::decrypt($entry['reason_cipher']??null);$entry['closed_reason']=Security::decrypt($entry['closed_reason_cipher']??null);$entry['readable']=true;
        if($entry['state']==='trashed'){
            try{$snapshot=$this->decoded($entry);$entry['label']=$snapshot['row']['name']??$entry['label'];if($entry['module_key']==='patients')$entry['mrn']=$snapshot['row']['mrn']??'';$entry['reason']=$snapshot['reason'];}
            catch(ValidationException){$entry['readable']=false;}
        }
        unset($entry['snapshot_cipher'],$entry['reason_cipher'],$entry['closed_reason_cipher']);
        return $entry;
    }
    public function listing(string $state,string $module,string $record,int $page):array {
        $this->authorize();
        $state=in_array($state,['trashed','restored','purged'],true)?$state:'trashed';
        $module=isset(self::MODULES[$module])?$module:'';
        $record=ctype_digit($record)&&strlen($record)<=18&&(int)$record>0?$record:'';
        $where=['t.state=?'];$params=[$state];
        if($module!==''){$where[]='t.module_key=?';$params[]=$module;}
        if($record!==''){$where[]='t.record_id=?';$params[]=(int)$record;}
        $sqlWhere=' WHERE '.implode(' AND ',$where);
        $count=(int)$this->db->value('SELECT COUNT(*) FROM record_trash t'.$sqlWhere,$params);
        $pages=max(1,(int)ceil($count/20));$page=max(1,min($pages,$page));
        $rows=$this->db->all('SELECT t.*,u.name AS deleted_name,c.name AS closed_name FROM record_trash t JOIN users u ON u.id=t.deleted_by LEFT JOIN users c ON c.id=t.closed_by'.$sqlWhere.' ORDER BY t.deleted_at DESC,t.id DESC LIMIT 20 OFFSET '.(($page-1)*20),$params);
        return compact('state','module','record','page','pages','count')+['rows'=>array_map(fn($row)=>$this->describe($row),$rows)];
    }
    private function close(array $entry,string $state,string $reason):void {
        $this->db->update('record_trash',(int)$entry['id'],['state'=>$state,'active_marker'=>null,'snapshot_cipher'=>null,'closed_by'=>Auth::id(),'closed_at'=>now(),'closed_reason_cipher'=>Security::encrypt($reason)]);
        Audit::log($state==='restored'?'trash_restore':'trash_purge',$this->table($entry['module_key']),(int)$entry['record_id'],['record_trash_id']);
    }
    public function restore(int $id,array $input):array {
        $this->authorize();$reason=$this->confirmed($input);
        return $this->db->transaction(function()use($id,$reason):array{
            // Serialize patient restore with registration/merge; catalog restores also use this harmless gate.
            PatientRegistry::lockGate();
            $entry=$this->item($id,true);$module=$entry['module_key'];$table=$this->table($module);Auth::require($module.'.write');
            if($entry['state']!=='trashed')throw new ValidationException(['This entry was already resolved.']);
            $data=$this->decoded($entry)['row'];$record=(int)$entry['record_id'];
            if($this->db->one('SELECT id FROM '.$this->quote($table).' WHERE id=?'.$this->db->lock(),[$record]))throw new ValidationException(['The original record ID is in use. Nothing was overwritten.']);
            if($module==='services'&&!empty($data['department_id'])&&!$this->db->one('SELECT id FROM departments WHERE id=?'.$this->db->lock(),[$data['department_id']]))throw new ValidationException(['The original department no longer exists. The record remains in Trash.']);
            $data['record_version']=(int)$data['record_version']+1;$data['updated_at']=now();
            try{$this->db->insert($table,$data);}catch(\PDOException $e){throw new ValidationException(['The original record could not be restored because its identity, schema or dependencies changed. It remains in Trash.']);}
            $this->close($entry,'restored',$reason);
            return ['module'=>$module,'id'=>$record];
        });
    }
    public function purge(int $id,array $input):void {
        $this->authorize();$reason=$this->confirmed($input);
        if(($input['confirmation']??null)!=='DELETE')throw new ValidationException(['Type DELETE to confirm permanent deletion.']);
        Auth::reauthenticate(Validator::password($input,'current_password'));
        $this->db->transaction(function()use($id,$reason,$input):void{
            $entry=$this->item($id,true);Auth::require($entry['module_key'].'.write');
            if($entry['state']!=='trashed')throw new ValidationException(['This entry was already resolved.']);
            if($entry['retain_until']>now())throw new ValidationException(['The minimum recovery period has not expired.']);
            if($entry['module_key']==='patients'&&($input['retention_review']??null)!=='1')throw new ValidationException(['Confirm the applicable patient retention and legal-hold review before purging.']);
            $this->decoded($entry);
            $this->close($entry,'purged',$reason);
        });
    }
}
