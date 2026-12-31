<?php
declare(strict_types=1);
namespace App\Support;

/** Literal, Unicode-safe search input. No user-controlled SQL identifiers. */
final class SearchInput {
    public static function text(mixed $value,int $limit=150):string {
        if(!is_string($value))return '';
        if(!preg_match('//u',$value))throw new ValidationException(['Enter a valid search term.']);
        $value=trim($value);
        $limit=max(1,min(150,$limit));
        preg_match('/^.{0,'.$limit.'}/us',$value,$match);
        return $match[0]??'';
    }
    public static function pattern(string $value):string {
        return '%'.strtr($value,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
    }
    /** Only apply to server-authored LIKE placeholders; values remain bound. */
    public static function literal(string $clause):string {
        return str_replace('LIKE ?', "LIKE ? ESCAPE '!'", $clause);
    }
}
