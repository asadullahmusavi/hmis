<?php
declare(strict_types=1);
namespace App\Support;
final class Validator {
    public static function minor(mixed $value): int {
        if(!is_scalar($value) || !preg_match('/^\d{1,9}(?:\.\d{1,2})?$/',trim((string)$value))) throw new ValidationException(['Enter an amount with no more than two decimal places.']);
        $parts=explode('.',trim((string)$value));
        return (int)$parts[0]*100+(int)str_pad($parts[1] ?? '',2,'0');
    }
    public static function date(mixed $value,bool $time=false): string {
        if(!is_string($value)) throw new ValidationException(['Enter a valid date.']);
        $format=$time ? 'Y-m-d\TH:i' : 'Y-m-d';
        $d=\DateTimeImmutable::createFromFormat('!'.$format,$value);
        if(!$d || $d->format($format)!==$value) throw new ValidationException(['Enter a valid date'.($time?' and time':'').'.']);
        return $d->format($time?'Y-m-d H:i:s':'Y-m-d');
    }
    public static function fields(array $fields,array $input): array {
        $out=[];$errors=[];
        foreach($fields as $name=>$field) {
            $v=$input[$name] ?? null;
            if(is_array($v)||is_object($v)) {$errors[]=$field['label'].': invalid value.';continue;}
            $v=is_string($v)?trim($v):$v;
            $column=$field['type']==='money'?$name.'_minor':$name;
            if($v===null || $v==='') {
                if($field['required']) $errors[]=$field['label'].' is required.';
                else $out[$column]=null;
                continue;
            }
            try {
                switch($field['type']) {
                    case 'number':
                        if(filter_var($v,FILTER_VALIDATE_INT)===false) throw new ValidationException([$field['label'].' must be a whole number.']);
                        $v=(int)$v; break;
                    case 'decimal':
                        if(!preg_match('/^\d{1,6}(?:\.\d{1,2})?$/',(string)$v)) throw new ValidationException([$field['label'].' must be a valid number.']);
                        $v=(float)$v; break;
                    case 'money': $out[$column]=self::minor($v); $v=(float)$v; break;
                    case 'date': case 'datetime-local':
                        $v=self::date($v,$field['type']==='datetime-local');
                        if(($field['past']??false) && $v>date('Y-m-d')) throw new ValidationException([$field['label'].' cannot be in the future.']);
                        break;
                    case 'select':
                        if(!in_array($v,$field['options'],true)) throw new ValidationException(['Select a valid '.$field['label'].'.']);
                        break;
                    case 'reference':
                        if(!ctype_digit((string)$v) || (int)$v<1) throw new ValidationException(['Select a valid '.$field['label'].'.']);
                        $v=(int)$v;
                        $row=Database::get()->one('SELECT * FROM `'.$field['table'].'` WHERE id=?',[$v]);
                        if(!$row) throw new ValidationException([$field['label'].' was not found.']);
                        if(($field['filter']??'')==='doctor' && ($row['role']!=='doctor'||!(int)$row['active'])) throw new ValidationException(['Choose an active clinician.']);
                        break;
                    default:
                        $v=(string)$v;
                        if(!preg_match('//u',$v) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/',$v)) throw new ValidationException([$field['label'].' contains invalid characters.']);
                        if(preg_match_all('/./us',$v)>($field['max']??2000)) throw new ValidationException([$field['label'].' is too long.']);
                        if($field['type']==='tel' && !preg_match('/^[+0-9 ()\-]{5,30}$/',$v)) throw new ValidationException(['Enter a valid phone number or leave it blank.']);
                }
                if(isset($field['min']) && (float)$v<$field['min']) throw new ValidationException([$field['label'].' is below the allowed minimum.']);
                if(isset($field['max']) && in_array($field['type'],['number','decimal','money'],true) && (float)$v>$field['max']) throw new ValidationException([$field['label'].' is above the allowed maximum.']);
                if($field['type']!=='money') $out[$column]=$field['type']==='secret'?Security::encrypt((string)$v):$v;
            } catch(ValidationException $e) {$errors=array_merge($errors,$e->errors);}
        }
        if($errors) throw new ValidationException($errors);
        return $out;
    }
    public static function requestKey(array $input): string {
        $key=$input['_request_key']??'';
        if(!is_string($key)||!preg_match('/^[a-f0-9]{48}$/',$key)) throw new ValidationException(['This form expired. Reload it before saving.']);
        return $key;
    }
    /** Passwords are opaque bytes: never trim or normalize a user's secret. */
    public static function password(array $input,string $key): string {
        $value=$input[$key]??null;
        if(!is_string($value)||$value===''||strlen($value)>1024||str_contains($value,"\0")) {
            throw new ValidationException(['Enter a valid password.']);
        }
        return $value;
    }
    public static function text(array $input,string $key,int $max=6000,bool $required=true): ?string {
        return self::fields([$key=>['label'=>ucwords(str_replace('_',' ',$key)),'type'=>'textarea','required'=>$required,'max'=>$max]],$input)[$key]??null;
    }
}
