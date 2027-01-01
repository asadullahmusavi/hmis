<?php
declare(strict_types=1);

namespace App\Support;

/** Age entry is a declared estimate, never a claim of an exact birthday.
 * The existing date and accuracy columns remain the source of truth. */
final class PatientBirthInput
{
    public static function normalize(array $input,?\DateTimeImmutable $asOf=null):array
    {
        // Older clients may still submit the original DOB fields directly.
        if(!array_key_exists('_birth_mode',$input))return $input;
        $mode=$input['_birth_mode'];
        if(!is_string($mode)||!in_array($mode,['age','dob'],true))
            throw new ValidationException(['Choose Age or Date of birth.']);
        if($mode==='dob'){
            if(($input['date_of_birth']??'')==='')$input['birth_date_estimated']='unknown';
            return $input;
        }
        $years=self::part($input['_age_years']??'',130,'Age in years');
        $months=self::part($input['_age_months']??'',11,'Age in months');
        if($years===null&&$months===null){
            $input['date_of_birth']='';$input['birth_date_estimated']='unknown';
            return $input;
        }
        $today=$asOf??new \DateTimeImmutable('today');
        $total=12*($years??0)+($months??0);
        // Subtract calendar months from the first of the month and clamp
        // the day. This avoids PHP rolling leap day or month-end forward.
        $month=$today->modify('first day of this month')->modify('-'.$total.' months');
        $birth=$month->setDate((int)$month->format('Y'),(int)$month->format('m'),min((int)$today->format('d'),(int)$month->format('t')));
        $input['date_of_birth']=$birth->format('Y-m-d');
        $input['birth_date_estimated']='estimated';
        return $input;
    }
    private static function part(mixed $value,int $max,string $label):?int
    {
        if($value==='')return null;
        if(!is_string($value)&&!is_int($value))throw new ValidationException([$label.' must be a whole number.']);
        if(!preg_match('/^\d{1,3}$/D',(string)$value)||(int)$value>$max)
            throw new ValidationException([$label.' must be between 0 and '.$max.'.']);
        return (int)$value;
    }
    /** For display only; a missing or invalid stored date never becomes age 0. */
    public static function ageParts(?string $date,?\DateTimeImmutable $asOf=null):?array
    {
        if(!$date)return null;
        try{$day=Validator::date($date);}catch(ValidationException){return null;}
        $today=$asOf??new \DateTimeImmutable('today');
        $birth=new \DateTimeImmutable($day);
        if($birth>$today)return null;
        $diff=$birth->diff($today);
        return ['years'=>$diff->y,'months'=>$diff->m];
    }
}
