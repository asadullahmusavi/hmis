<?php
declare(strict_types=1);

namespace App\Support;

/** Strict boundary validation for financial forms. Amounts are integer minor units. */
final class AccountingInput
{
    public const MAX_MINOR = 99999999999;

    public static function id(mixed $input,string $label='Record'): int
    {
        if ((!is_string($input)&&!is_int($input)) || !ctype_digit((string)$input)
            || (int)$input<=0 || strlen((string)$input)>18) {
            throw new ValidationException([$label.' is invalid.']);
        }
        return (int)$input;
    }

    public static function optionalId(mixed $input,string $label): ?int
    {
        return $input===null||$input===''?null:self::id($input,$label);
    }

    public static function amount(mixed $value,bool $signed=false): int
    {
        if (!is_string($value)&&!is_int($value)) {
            throw new ValidationException(['Enter an exact AFN amount.']);
        }
        $value=trim((string)$value);
        $negative=$signed&&str_starts_with($value,'-');
        $minor=Validator::minor($negative?substr($value,1):$value);
        if ($minor>self::MAX_MINOR) {
            throw new ValidationException(['The amount exceeds the supported limit.']);
        }
        return $negative?-$minor:$minor;
    }

    public static function amountOrZero(mixed $value): int
    {
        return $value===null||$value===''?0:self::amount($value);
    }

    public static function date(mixed $value): string
    {
        $day=Validator::date($value);
        if ($day<'1900-01-01'||$day>'2199-12-31') {
            throw new ValidationException(['Choose a date from 1900 through 2199.']);
        }
        return $day;
    }

    public static function postingDate(mixed $value): string
    {
        $day=self::date($value);
        if ($day>date('Y-m-d')) {
            throw new ValidationException(['Financial postings cannot be dated in the future.']);
        }
        return $day;
    }

    public static function text(array $input,string $name,int $limit,bool $required=true): ?string
    {
        return Validator::text($input,$name,$limit,$required);
    }

    public static function choice(mixed $value,array $allowed,string $label): string
    {
        if (!is_string($value)||!in_array($value,$allowed,true)) {
            throw new ValidationException(['Select a valid '.$label.'.']);
        }
        return $value;
    }

    public static function confirm(array $input,string $message): void
    {
        if (($input['confirm']??'')!=='1') throw new ValidationException([$message]);
    }

    public static function range(mixed $start,mixed $end): array
    {
        $from=self::date($start);
        $through=self::date($end);
        if ($from>$through) throw new ValidationException(['The start date must not follow the end date.']);
        return [$from,$through];
    }

    public static function minorText(int $amount): string
    {
        // Formatting without a binary floating-point conversion.
        $absolute=abs($amount);
        return ($amount<0?'-':'').intdiv($absolute,100).'.'.str_pad((string)($absolute%100),2,'0',STR_PAD_LEFT);
    }

    public static function display(int $amount): string
    {
        $raw=self::minorText($amount);
        [$whole,$fraction]=explode('.',$raw);
        return preg_replace('/\B(?=(\d{3})+(?!\d))/',',',$whole).'.'.$fraction;
    }

    public static function page(mixed $value): int
    {
        return is_string($value)&&ctype_digit($value)?max(1,min(100000,(int)$value)):1;
    }

    public static function isIncome(string $section): bool
    {
        return in_array($section,['operating_income','investing_income','financing_income'],true);
    }

    public static function isExpense(string $section): bool
    {
        return in_array($section,['operating_expense','investing_expense','financing_expense','tax_expense'],true);
    }

    public static function isPerformance(string $section): bool
    {
        return self::isIncome($section)||self::isExpense($section);
    }

    public static function normalBalance(string $section,int $netDebit): int
    {
        return str_starts_with($section,'liability_')||$section==='equity'||self::isIncome($section)
            ?-$netDebit:$netDebit;
    }

    public static function sectionLabels(): array
    {
        return [
            'asset_current'=>'Current assets',
            'asset_noncurrent'=>'Non-current assets',
            'liability_current'=>'Current liabilities',
            'liability_noncurrent'=>'Non-current liabilities',
            'equity'=>'Equity / accumulated funds',
            'operating_income'=>'Operating income',
            'operating_expense'=>'Operating expenses',
            'investing_income'=>'Investing income',
            'investing_expense'=>'Investing expenses',
            'financing_income'=>'Financing income',
            'financing_expense'=>'Financing expenses',
            'tax_expense'=>'Income tax expense',
        ];
    }
}
