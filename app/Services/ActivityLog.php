<?php
declare(strict_types=1);
namespace App\Services;
use App\Support\{Auth,Database,AccountingInput as Input,Validator,ValidationException};
final class ActivityLog {
    public function search(array $input,bool $export=false): array {
        $full=Auth::can('audit.view');if(!$full)Auth::require('accounting.audit');
        if($export)Auth::require($full?'audit.export':'accounting.export');
        [$start,$end]=Input::range($input['start']??date('Y-m-d',strtotime('-30 days')),$input['end']??date('Y-m-d'));
        $actor=Input::optionalId($input['actor']??null,'Actor');$target=Input::optionalId($input['target']??null,'Target user');
        $action=Validator::text($input,'action',80,false)??'';$entity=Validator::text($input,'entity',80,false)??'';
        foreach([$action,$entity]as$v)if($v!==''&&!preg_match('/^[a-z0-9_]+$/',$v))throw new ValidationException(['Use an exact action or entity code.']);
        $where=['l.created_at>=?','l.created_at<?'];$params=[$start,(new \DateTimeImmutable($end))->modify('+1 day')->format('Y-m-d')];
        if(!$full)$where[]="SUBSTR(l.entity,1,11)='accounting_'";
        if($actor!==null){$where[]='l.user_id=?';$params[]=$actor;}
        if($target!==null){$where[]="l.entity='users' AND l.entity_id=?";$params[]=$target;}
        if($action!==''){$where[]='l.action=?';$params[]=$action;}
        if($entity!==''){$where[]='l.entity=?';$params[]=$entity;}
        $db=Database::get();$sql=implode(' AND ',$where);$count=(int)$db->value('SELECT COUNT(*) FROM audit_logs l WHERE '.$sql,$params);
        if($export&&$count>10000)throw new ValidationException(['Narrow the export filters to at most 10,000 events. No partial export was generated.']);
        $page=min(Input::page($input['page']??null),max(1,(int)ceil($count/50)));
        $rows=$db->all('SELECT l.*,u.name AS actor_name FROM audit_logs l LEFT JOIN users u ON u.id=l.user_id WHERE '.$sql.' ORDER BY l.id DESC LIMIT '.($export?10000:50).' OFFSET '.($export?0:($page-1)*50),$params);
        return compact('rows','count','page','full','start','end','actor','target','action','entity');
    }
    public static function details(string $json): string {
        $v=json_decode($json,true);return is_array($v)?implode(', ',array_filter($v,'is_string')):'[Unavailable]';
    }
}
