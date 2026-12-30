<?php
declare(strict_types=1);
namespace App\Services;
use App\Support\{Database,Validator,ValidationException};
final class FinanceReports {
    private Database $db;
    public function __construct(){ $this->db=Database::get(); }
    public function balances(string $end,?string $start=null):array{
        Validator::date($end);if($start!==null)Validator::date($start);
        $where="j.status='posted' AND j.journal_date<=?";
        $params=[$end];if($start!==null){$where.=' AND j.journal_date>=?';$params[]=$start;}
        return $this->db->all("SELECT a.id,a.code,a.name,a.kind,a.cash_account,COALESCE(SUM(x.dr),0) AS debit,COALESCE(SUM(x.cr),0) AS credit FROM finance_accounts a LEFT JOIN (SELECT l.account_id,SUM(l.debit_minor) AS dr,SUM(l.credit_minor) AS cr FROM finance_lines l JOIN finance_journals j ON j.id=l.journal_id WHERE $where GROUP BY l.account_id) x ON x.account_id=a.id GROUP BY a.id,a.code,a.name,a.kind,a.cash_account ORDER BY a.code",$params);
    }
    public function report(string $type,string $start,string $end):array{
        Validator::date($start);Validator::date($end);if($start>$end)throw new ValidationException(['Start date must precede end date.']);
        $rows=[];$totals=[];$notes=[];
        switch($type){
        case 'trial':
            $dr=$cr=0;
            foreach($this->balances($end) as $a){$net=(int)$a['debit']-(int)$a['credit'];$d=max(0,$net);$c=max(0,-$net);$dr+=$d;$cr+=$c;$rows[]=[$a['code'],$a['name'],money($d),money($c)];}
            $headers=['Code','Account','Debit balance','Credit balance'];$totals=['Debit total'=>money($dr),'Credit total'=>money($cr),'Difference'=>money($dr-$cr)];$notes[]='Cumulative balances through the end date; start date is not applied.';break;
        case 'profit':
            $income=$expense=0;
            foreach($this->balances($end,$start) as $a){if(!in_array($a['kind'],['income','expense'],true))continue;$v=$a['kind']==='income'?(int)$a['credit']-(int)$a['debit']:(int)$a['debit']-(int)$a['credit'];if($a['kind']==='income')$income+=$v;else $expense+=$v;$rows[]=[$a['code'],$a['name'],ucfirst($a['kind']),money($v)];}
            $headers=['Code','Account','Class','Net amount'];$totals=['Net income'=>money($income),'Expenses'=>money($expense),'Surplus / (deficit)'=>money($income-$expense)];break;
        case 'position':
            $assets=$liabilities=$equity=$earnings=0;
            foreach($this->balances($end) as $a){$net=(int)$a['debit']-(int)$a['credit'];switch($a['kind']){case 'asset':$assets+=$net;break;case 'liability':$liabilities-=$net;break;case 'equity':$equity-=$net;break;default:$earnings-=$net;continue 2;}$rows[]=[$a['code'],$a['name'],ucfirst($a['kind']),money($a['kind']==='asset'?$net:-$net)];}
            $rows[]=['—','Cumulative unclosed earnings','Equity',money($earnings)];$headers=['Code','Account','Class','Balance'];$totals=['Assets'=>money($assets),'Liabilities'=>money($liabilities),'Equity including earnings'=>money($equity+$earnings),'Equation difference'=>money($assets-$liabilities-$equity-$earnings)];$notes[]='Cumulative balances through end date; no current/non-current or statutory disclosure assessment.';break;
        case 'cash':
            $opening=0;foreach($this->balances(date('Y-m-d',strtotime($start.' -1 day'))) as $a)if($a['cash_account'])$opening+=(int)$a['debit']-(int)$a['credit'];
            $groups=['operating'=>0,'investing'=>0,'financing'=>0,'transfer'=>0,'unclassified'=>0];
            foreach($this->db->all("SELECT j.cash_flow,SUM(l.debit_minor-l.credit_minor) AS net FROM finance_journals j JOIN finance_lines l ON l.journal_id=j.id JOIN finance_accounts a ON a.id=l.account_id WHERE j.status='posted' AND a.cash_account=1 AND j.journal_date BETWEEN ? AND ? GROUP BY j.cash_flow",[$start,$end]) as $g)$groups[$g['cash_flow']]=(int)$g['net'];
            foreach($groups as $key=>$v)$rows[]=[ucfirst($key),money($v)];
            $headers=['Classification','Net cash movement'];$totals=['Opening cash'=>money($opening),'Net movement'=>money(array_sum($groups)),'Closing cash'=>money($opening+array_sum($groups))];$notes[]='Management cash movement report, not a complete IAS 7 statement. Review unclassified movements, transfers and noncash disclosures.';break;
        case 'ledger':
            $headers=['Date','Journal','Account','Description','Debit','Credit'];
            foreach($this->db->all("SELECT j.journal_date,j.reference,a.code,a.name,l.description,l.debit_minor,l.credit_minor FROM finance_lines l JOIN finance_journals j ON j.id=l.journal_id JOIN finance_accounts a ON a.id=l.account_id WHERE j.status='posted' AND j.journal_date BETWEEN ? AND ? ORDER BY a.code,j.journal_date,j.id,l.id",[$start,$end]) as $l)$rows[]=[$l['journal_date'],$l['reference'],$l['code'].' '.$l['name'],$l['description'],money($l['debit_minor']),money($l['credit_minor'])];break;
        case 'budget':
            if(substr($start,0,7)!==substr($end,0,7)||substr($start,8)!=='01'||$end!==date('Y-m-t',strtotime($start)))throw new ValidationException(['Budget comparison requires one full calendar month.']);
            $actual=[];foreach($this->balances($end,$start) as $a)$actual[$a['id']]=$a['kind']==='income'?(int)$a['credit']-(int)$a['debit']:(int)$a['debit']-(int)$a['credit'];
            $headers=['Account','Budget','Actual','Favorable / (adverse)'];
            foreach($this->db->all('SELECT b.*,a.code,a.name,a.kind FROM finance_budgets b JOIN finance_accounts a ON a.id=b.account_id WHERE period_key=? ORDER BY a.code',[substr($start,0,7)]) as $b){$v=$actual[$b['account_id']]??0;$budget=(int)$b['amount_minor'];$rows[]=[$b['code'].' '.$b['name'],money($budget),money($v),money($b['kind']==='income'?$v-$budget:$budget-$v)];}break;
        case 'receivables':
            $headers=['Invoice','Issued','Original net','Receipts to date','Outstanding','Days since issue'];
            $total=0;
            foreach($this->db->all("SELECT i.id,i.number,i.created_at,i.total_minor,COALESCE(SUM(p.amount_minor),0) AS received FROM invoices i LEFT JOIN payments p ON p.invoice_id=i.id AND p.created_at<? WHERE i.created_at<? AND i.status<>'void' GROUP BY i.id,i.number,i.created_at,i.total_minor ORDER BY i.created_at,i.id",[date('Y-m-d',strtotime($end.' +1 day')),date('Y-m-d',strtotime($end.' +1 day'))]) as $i){$v=(int)$i['total_minor']-(int)$i['received'];if($v===0)continue;$total+=$v;$rows[]=[$i['number'],substr($i['created_at'],0,10),money($i['total_minor']),money($i['received']),money($v),(string)max(0,(int)((strtotime($end)-strtotime(substr($i['created_at'],0,10)))/86400))];}
            $totals=['Operational receivables'=>money($total)];$notes[]='Operational register, including unposted invoices and receipts. Age is measured from issue, not a contractual due date.';break;
        default:
            if(isset(FinanceAnalysis::REPORTS[$type]))return (new FinanceAnalysis($this))->report($type,$start,$end);
            throw new ValidationException(['Unknown finance report.']);
        }
        return compact('headers','rows','totals','notes');
    }
    public function unposted():array{
        $result=[];
        foreach(['invoice'=>'invoices','payment'=>'payments','expense'=>'expenses'] as $type=>$table){
            $date=$type==='expense'?'spent_on':'created_at';$amount=$type==='invoice'?'total_minor':'amount_minor';
            $result[$type]=$this->db->all("SELECT s.id,s.$date AS source_date,s.$amount AS amount_minor FROM $table s WHERE NOT EXISTS (SELECT 1 FROM finance_journals j WHERE j.source_type=? AND j.source_id=s.id AND j.status='posted') ORDER BY s.id LIMIT 100",[$type]);
        }
        return $result;
    }
}
