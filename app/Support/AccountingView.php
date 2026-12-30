<?php
declare(strict_types=1);
namespace App\Support;

/** Presentation helpers shared by all finance forms and papers. */
final class AccountingView
{
    public static function old(array $values,string $key,string $default=''): string
    {
        $value=$values[$key]??$default;
        return is_scalar($value)?(string)$value:$default;
    }

    public static function money(mixed $value): string
    {
        if ($value===null) return '—';
        return AccountingInput::display((int)$value);
    }

    public static function accounts(array $accounts,string $selected='',?callable $filter=null): string
    {
        $html='<option value="">Choose an account</option>';
        foreach ($accounts as $account) {
            if ($filter&&!$filter($account)) continue;
            $html.='<option value="'.e($account['id']).'"'.
                ($selected===(string)$account['id']?' selected':'').
                ' data-cash="'.(int)$account['is_cash'].'">'.
                e($account['code'].' · '.$account['name']).'</option>';
        }
        return $html;
    }

    public static function periods(array $periods,string $selected='',bool $openOnly=false): string
    {
        $html='<option value="">Choose a period</option>';
        foreach ($periods as $period) {
            if ($openOnly&&$period['status']!=='open') continue;
            $html.='<option value="'.e($period['id']).'"'.($selected===(string)$period['id']?' selected':'').'>'.e(
                $period['label'].' · '.$period['starts_on'].' to '.$period['ends_on']
            ).'</option>';
        }
        return $html;
    }

    public static function departments(array $departments,string $selected=''): string
    {
        $html='<option value="">Unallocated</option>';
        foreach ($departments as $department) {
            $html.='<option value="'.e($department['id']).'"'.($selected===(string)$department['id']?' selected':'').'>'.e($department['name']).'</option>';
        }
        return $html;
    }

    public static function choices(array $choices,string $selected='',string $placeholder='Choose'): string
    {
        $html='<option value="">'.e($placeholder).'</option>';
        foreach ($choices as $value=>$label) {
            $html.='<option value="'.e($value).'"'.((string)$value===$selected?' selected':'').'>'.e($label).'</option>';
        }
        return $html;
    }

    public static function state(string $status): string
    {
        $class=match($status){'posted','approved','open','active'=>'green','draft'=>'amber','void','closed'=>'blue',default=>'red'};
        return '<span class="badge '.$class.'">'.e(ucfirst(str_replace('_',' ',$status))).'</span>';
    }
}
