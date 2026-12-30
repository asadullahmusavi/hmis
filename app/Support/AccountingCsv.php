<?php
declare(strict_types=1);
namespace App\Support;

/** The same typed values are used by print and CSV. */
final class AccountingCsv
{
    public static function safeText(string $value): string
    {
        return preg_match('/^[\s\x{FEFF}]*[=+\-@]/u',$value)||preg_match('/^[\t\r\n]/',$value)
            ?"'".$value:$value;
    }
    public static function write($stream,array $paper): void
    {
        fwrite($stream,"\xEF\xBB\xBF");
        $put=static function(array $row)use($stream):void {fputcsv($stream,$row,',','"','');};
        $put([self::safeText($paper['title'])]);
        $put(['Currency',$paper['currency'],'Start',$paper['start'],'Through',$paper['end']]);
        $put(['Generated',$paper['generated_at'],'Status','Unaudited management working paper']);
        if(isset($paper['pagination'])) {
            $p=$paper['pagination'];
            $put(['Page',(string)$p['page'],'Pages',(string)$p['pages'],'Records',(string)$p['count']]);
        }
        $put([]);
        foreach($paper['tables'] as $table) {
            $put([self::safeText($table['name'])]);
            $put(array_column($table['columns'],'label'));
            foreach($table['rows'] as $row) {
                $cells=[];
                foreach($table['columns'] as $i=>$column) {
                    $value=$row['cells'][$i]??null;
                    $cells[]=$value===null?'':($column['type']==='money'
                        ?AccountingInput::minorText((int)$value):self::safeText((string)$value));
                }
                $put($cells);
            }
            $put([]);
        }
        $put(['Notes and limitations']);
        foreach($paper['notes'] as $note) $put([self::safeText($note)]);
    }
}
