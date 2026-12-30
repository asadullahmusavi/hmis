<?php
declare(strict_types=1);
namespace App\Support;
final class Audit {
    public static function log(string $action,string $entity,?int $id=null,array $fields=[]): void {
        self::record(Auth::id(),$action,$entity,$id,$fields);
    }
    /** Fields are an allowlisted description, never raw POST, passwords or clinical notes. */
    public static function record(?int $actor,string $action,string $entity,?int $id=null,array $fields=[]): void {
        Database::get()->insert('audit_logs',[
            'user_id'=>$actor,'action'=>$action,'entity'=>$entity,'entity_id'=>$id,
            'field_names'=>json_encode(array_values($fields),JSON_THROW_ON_ERROR),
            'ip_address'=>substr($_SERVER['REMOTE_ADDR']??'cli',0,45),'created_at'=>now()
        ]);
    }
}
