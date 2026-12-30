<?php
declare(strict_types=1);
namespace App\Services;

use App\Support\{Database,Validator,ValidationException};
use DateTimeImmutable;

/**
 * ACCA-oriented management working papers, not audited IFRS statements.
 * Monetary arithmetic stays in AFN minor units until presentation; ratios
 * never divide by zero or use invented account maturities.
 */
final class FinanceAnalysis {
    private Database $db;
    public function __construct(private FinanceReports $ledger) {
        $this->db=Database::get();
    }

    public const REPORTS=[
        'analysis'=>'Financial performance & ratios',
        'trend'=>'Monthly performance and cash trend',
        'aging'=>'Receivables aging & GL reconciliation',
        'budget_review'=>'Budget performance & exceptions',
        'controls'=>'Accounting controls & close readiness',
    ];

    public function report(string $type,string $start,string $end):array {
        Validator::date($start); Validator::date($end);
        if($start>$end || $start<'1901-01-01' || $end>'2199-12-31') {
            throw new ValidationException(['Select an ordered reporting interval between 1901 and 2199.']);
        }
        // Read a consistent snapshot of ledger/source registers. No posting,
        // closing, migration or correction is performed by these reports.
        return $this->db->transaction(fn()=>match($type){
            'analysis'=>$this->comparison($start,$end),
            'trend'=>$this->trend($start,$end),
            'aging'=>$this->aging($end),
            'budget_review'=>$this->budget($start,$end),
            'controls'=>$this->controls($end),
            default=>throw new ValidationException(['Unknown analysis report.']),
        });
    }

    private static function day(string $date,int $offset):string {
        return (new DateTimeImmutable($date))->modify(($offset>=0?'+':'').$offset.' days')->format('Y-m-d');
    }

    private static function days(string $from,string $to):int {
        return (int)(new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->format('%r%a')+1;
    }

    private static function ratio(int|float $numerator,int|float $denominator,float $scale=1):?float {
        return $denominator>0 ? $numerator/$denominator*$scale : null;
    }

    private static function formatRatio(?float $value,string $unit):string {
        return $value===null?'N/A':number_format($value,2).$unit;
    }

    /** Signed balances; contra income and contra assets are not added twice. */
    private function snapshot(string $end,?string $start=null):array {
        $s=['assets'=>0,'liabilities'=>0,'equity'=>0,'income'=>0,'expenses'=>0,
            'cash'=>0,'receivables'=>0,'service'=>0,'staff'=>0,'finance'=>0,'tax'=>0,'trial'=>0];
        foreach($this->ledger->balances($end,$start) as $a) {
            $net=(int)$a['debit']-(int)$a['credit'];
            $s['trial']+=$net;
            switch($a['kind']){
                case 'asset': $s['assets']+=$net;break;
                case 'liability': $s['liabilities']-=$net;break;
                case 'equity': $s['equity']-=$net;break;
                case 'income': $s['income']-=$net;break;
                case 'expense': $s['expenses']+=$net;break;
            }
            if((int)$a['cash_account']===1)$s['cash']+=$net;
            switch($a['code']){
                case '1100': $s['receivables']+=$net;break;
                case '4000': case '4900': $s['service']-=$net;break;
                case '5100': $s['staff']+=$net;break;
                case '5700': $s['finance']+=$net;break;
                case '5900': $s['tax']+=$net;break;
            }
        }
        return $s;
    }

    private function period(string $start,string $end,array $opening,array $closing):array {
        $p=$this->snapshot($end,$start);
        $p['surplus']=$p['income']-$p['expenses'];
        $p['operating']=$p['surplus']+$p['finance']+$p['tax'];
        $p['cash_change']=$closing['cash']-$opening['cash'];
        $p['position_equity']=$closing['equity']+$closing['income']-$closing['expenses'];
        $p['assets']=$closing['assets'];
        $p['liabilities']=$closing['liabilities'];
        $p['cash']=$closing['cash'];
        $p['receivables']=$closing['receivables'];
        $p['journals']=(int)$this->db->value("SELECT COUNT(*) FROM finance_journals WHERE status='posted' AND journal_date BETWEEN ? AND ?",[$start,$end]);
        $p['margin']=self::ratio($p['surplus'],$p['income'],100);
        $p['operating_margin']=self::ratio($p['operating'],$p['income'],100);
        $p['cost_income']=self::ratio($p['expenses'],$p['income'],100);
        $p['staff_income']=self::ratio($p['staff'],$p['income'],100);
        $p['liabilities_assets']=self::ratio($closing['liabilities'],$closing['assets'],100);
        $p['cash_coverage']=self::ratio($closing['cash'],$closing['liabilities']);
        // Period return, not annualized. Average assets includes opening/closing.
        $p['roa']=self::ratio($p['surplus'],($opening['assets']+$closing['assets'])/2,100);
        $p['interest_cover']=self::ratio($p['operating'],$p['finance']);
        return $p;
    }

    private function comparison(string $start,string $end):array {
        $length=self::days($start,$end);
        if($length>1096)throw new ValidationException(['Comparative analysis supports up to three years per interval.']);
        $priorEnd=self::day($start,-1);
        $priorStart=self::day($start,-$length);
        $opening=$this->snapshot($priorEnd);
        $closing=$this->snapshot($end);
        $priorOpening=$this->snapshot(self::day($priorStart,-1));
        $p=$this->period($start,$end,$opening,$closing);
        $q=$this->period($priorStart,$priorEnd,$priorOpening,$opening);
        $headers=['Measure','Selected period','Prior equal-length period','Change','Interpretation / basis'];
        $rows=[];
        foreach([
            'service'=>['Net service revenue','Service revenue less service discounts.'],
            'income'=>['Total net income','All posted income, net of contra-income.'],
            'expenses'=>['Total expenses','Includes finance and tax expense.'],
            'operating'=>['Result before finance and tax','Net result plus mapped finance and tax expense.'],
            'surplus'=>['Surplus / (deficit)','Income less expenses.'],
            'cash_change'=>['Net cash movement','Change in ledger cash balances during the interval.'],
            'cash'=>['Closing cash and clearing balances','Cumulative cash-account balance at interval end; not bank-reconciled.'],
            'receivables'=>['Closing patient receivables (GL)','Control account 1100.'],
            'assets'=>['Closing assets','Cumulative ledger assets, net of depreciation.'],
            'liabilities'=>['Closing total liabilities','All maturities combined.'],
            'position_equity'=>['Closing equity including earnings','Ledger equity plus unclosed cumulative income less expense.'],
        ] as $key=>[$label,$basis]){
            $rows[]=[$label,money($p[$key]),money($q[$key]),money($p[$key]-$q[$key]),$basis];
        }
        foreach([
            'margin'=>['Net surplus margin','%','Surplus / total net income; change in percentage points.'],
            'operating_margin'=>['Operating margin','%','Result before finance and tax / total net income.'],
            'cost_income'=>['Expense-to-income ratio','%','Total expenses / total net income.'],
            'staff_income'=>['Staff cost-to-income ratio','%','Account 5100 / net income; incomplete if costs are unallocated.'],
            'liabilities_assets'=>['Liabilities-to-assets ratio','%','Total liabilities / total assets, not gearing by interest-bearing debt.'],
            'cash_coverage'=>['Cash / total liabilities','x','Cash and clearing balances / all liabilities; not the current ratio.'],
            'roa'=>['Return on average assets (period)','%','Surplus / mean opening and closing assets; not annualized.'],
            'interest_cover'=>['Finance cost coverage','x','Result before finance and tax / finance costs (5700).'],
        ] as $key=>[$label,$unit,$basis]){
            $change=$p[$key]===null||$q[$key]===null?null:$p[$key]-$q[$key];
            $rows[]=[$label,self::formatRatio($p[$key],$unit),self::formatRatio($q[$key],$unit),self::formatRatio($change,$unit==='%'?' pp':'x'),$basis];
        }
        $rows[]=['Posted journals',(string)$p['journals'],(string)$q['journals'],(string)($p['journals']-$q['journals']),'Counts, not evidence of completeness.'];
        $totals=[
            'Net income'=>money($p['income']),
            'Expenses'=>money($p['expenses']),
            'Surplus / (deficit)'=>money($p['surplus']),
            'Closing cash'=>money($p['cash']),
            'Patient receivables (GL)'=>money($p['receivables']),
            'Net surplus margin'=>self::formatRatio($p['margin'],'%'),
        ];
        $notes=[
            'Selected interval: '.$start.' to '.$end.'; comparator: '.$priorStart.' to '.$priorEnd.' ('.$length.' days each). This is not a same-season prior-year comparison.',
            'Positive changes are arithmetic increases, not automatically favorable. Ratios with nonpositive denominators are N/A.',
            'Current/quick ratios, ROCE and contractual debt gearing are withheld until maturity and capital classifications are verified. Opening balances, posting coverage and account mapping must be reviewed.',
            'Income and costs follow the starter chart of accounts. Unallocated operating expenses are included in total expense, but cannot be assumed to be staff costs.',
        ];
        if(!$p['journals']||!$q['journals'])$notes[]='One or both periods have no posted journals. Zero amounts may reflect missing records rather than no activity.';
        return compact('headers','rows','totals','notes');
    }

    private function trend(string $start,string $end):array {
        $first=new DateTimeImmutable(substr($start,0,7).'-01');
        $last=new DateTimeImmutable(substr($end,0,7).'-01');
        $months=[];
        for($m=$first;$m<=$last;$m=$m->modify('+1 month')){
            if(count($months)>=36)throw new ValidationException(['Monthly trend supports at most 36 calendar months.']);
            $months[$m->format('Y-m')]=['income'=>0,'expense'=>0,'cash'=>0,'journals'=>0];
        }
        foreach($this->db->all("SELECT SUBSTR(j.journal_date,1,7) AS month_key,a.kind,a.cash_account,SUM(l.debit_minor-l.credit_minor) AS net
            FROM finance_lines l JOIN finance_journals j ON j.id=l.journal_id JOIN finance_accounts a ON a.id=l.account_id
            WHERE j.status='posted' AND j.journal_date BETWEEN ? AND ?
            GROUP BY SUBSTR(j.journal_date,1,7),a.kind,a.cash_account",[$start,$end]) as $r){
            $key=$r['month_key'];$net=(int)$r['net'];
            if($r['kind']==='income')$months[$key]['income']-=$net;
            if($r['kind']==='expense')$months[$key]['expense']+=$net;
            if((int)$r['cash_account']===1)$months[$key]['cash']+=$net;
        }
        foreach($this->db->all("SELECT SUBSTR(journal_date,1,7) AS month_key,COUNT(*) AS n FROM finance_journals
            WHERE status='posted' AND journal_date BETWEEN ? AND ? GROUP BY SUBSTR(journal_date,1,7)",[$start,$end]) as $r){
            $months[$r['month_key']]['journals']=(int)$r['n'];
        }
        $headers=['Month','Net income','Expenses','Surplus / (deficit)','Net margin','Net cash movement','Posted journals'];
        $rows=[];$income=0;$expense=0;$cash=0;
        foreach($months as $key=>$m){
            $income+=$m['income'];$expense+=$m['expense'];$cash+=$m['cash'];
            $result=$m['income']-$m['expense'];
            $rows[]=[$key,money($m['income']),money($m['expense']),money($result),self::formatRatio(self::ratio($result,$m['income'],100),'%'),money($m['cash']),(string)$m['journals']];
        }
        $totals=['Net income'=>money($income),'Expenses'=>money($expense),'Surplus / (deficit)'=>money($income-$expense),'Net cash movement'=>money($cash)];
        $notes=['Months at the start/end may be partial. Months without posted journals show zero, not proof of inactivity. Cash movements include transfers and all classifications; inspect the cash movement statement.'];
        return compact('headers','rows','totals','notes');
    }

    /** Operational invoices and receipts as of a date, independent of posting. */
    private function receivableSummary(string $end):array {
        $buckets=array_fill_keys(['0–30 days','31–60 days','61–90 days','91+ days'],['count'=>0,'amount'=>0]);
        $cutoff=self::day($end,1);$credit=0;$creditCount=0;$gross=0;
        foreach($this->db->all("SELECT i.id,i.created_at,i.total_minor,COALESCE(SUM(p.amount_minor),0) AS received
            FROM invoices i LEFT JOIN payments p ON p.invoice_id=i.id AND p.created_at<?
            WHERE i.created_at<? AND i.status<>'void'
            GROUP BY i.id,i.created_at,i.total_minor",[$cutoff,$cutoff]) as $i){
            $balance=(int)$i['total_minor']-(int)$i['received'];
            if($balance<0){$credit+=$balance;$creditCount++;continue;}
            if($balance===0)continue;
            $age=self::days(substr($i['created_at'],0,10),$end)-1;
            $bucket=match(true){$age<=30=>'0–30 days',$age<=60=>'31–60 days',$age<=90=>'61–90 days',default=>'91+ days'};
            $buckets[$bucket]['count']++;$buckets[$bucket]['amount']+=$balance;$gross+=$balance;
        }
        $net=$gross+$credit;
        $gl=$this->snapshot($end)['receivables'];
        return compact('buckets','credit','creditCount','gross','net','gl')+['difference'=>$net-$gl];
    }

    private function aging(string $end):array {
        $a=$this->receivableSummary($end);
        $headers=['Age from invoice issue','Open invoice count','Outstanding AFN','Share of positive balances'];
        $rows=[];
        foreach($a['buckets'] as $label=>$b){
            $rows[]=[$label,(string)$b['count'],money($b['amount']),self::formatRatio(self::ratio($b['amount'],$a['gross'],100),'%')];
        }
        $rows[]=['Credit balances / exceptions',(string)$a['creditCount'],money($a['credit']),'N/A'];
        $totals=['Positive receivables'=>money($a['gross']),'Credit balances'=>money($a['credit']),
            'Operational net receivables'=>money($a['net']),'GL control account 1100'=>money($a['gl']),
            'Operational less GL'=>money($a['difference'])];
        $notes=['As of '.$end.'. Start date is not applied. Aging is by issue date, not contractual due date. The schedule uses current void status; historical void timing is not recorded.',
            'Reconcile differences against unposted invoices and receipts, dates, corrections and control-account postings; never create a balancing plug.',
            'Credit balances are displayed separately. No IFRS 9 impairment or expected credit loss is calculated automatically.'];
        return compact('headers','rows','totals','notes');
    }

    private function budget(string $start,string $end):array {
        if(substr($start,8)!=='01'||$end!==(new DateTimeImmutable($end))->format('Y-m-t')){
            throw new ValidationException(['Budget review requires complete calendar months (first day through last day).']);
        }
        $first=substr($start,0,7);$last=substr($end,0,7);
        if(self::days($start,$end)>1096)throw new ValidationException(['Budget review supports up to three years.']);
        $entries=[];
        foreach($this->db->all("SELECT SUBSTR(j.journal_date,1,7) AS period_key,a.id,a.code,a.name,a.kind,SUM(l.debit_minor-l.credit_minor) AS net
            FROM finance_journals j JOIN finance_lines l ON l.journal_id=j.id JOIN finance_accounts a ON a.id=l.account_id
            WHERE j.status='posted' AND j.journal_date BETWEEN ? AND ? AND a.kind IN ('income','expense')
            GROUP BY SUBSTR(j.journal_date,1,7),a.id,a.code,a.name,a.kind",[$start,$end]) as $r){
            $key=$r['period_key'].':'.$r['id'];
            $entries[$key]=['month'=>$r['period_key'],'code'=>$r['code'],'name'=>$r['name'],'kind'=>$r['kind'],
                'actual'=>$r['kind']==='income'?-(int)$r['net']:(int)$r['net'],'budget'=>null];
        }
        foreach($this->db->all("SELECT b.period_key,b.account_id,b.amount_minor,a.code,a.name,a.kind
            FROM finance_budgets b JOIN finance_accounts a ON a.id=b.account_id WHERE b.period_key BETWEEN ? AND ?",[$first,$last]) as $r){
            $key=$r['period_key'].':'.$r['account_id'];
            if(!isset($entries[$key]))$entries[$key]=['month'=>$r['period_key'],'code'=>$r['code'],'name'=>$r['name'],'kind'=>$r['kind'],'actual'=>0,'budget'=>null];
            $entries[$key]['budget']=(int)$r['amount_minor'];
        }
        uasort($entries,static fn($a,$b)=>[$a['month'],$a['code']]<=>[$b['month'],$b['code']]);
        $headers=['Month','Account','Budget','Actual','Favorable / (adverse)','Variance %','Coverage'];
        $rows=[];$matched=0;$unbudgetedExpense=0;$unbudgetedIncome=0;$missing=0;
        $budgetIncome=0;$budgetExpense=0;$actualIncome=0;$actualExpense=0;
        foreach($entries as $r){
            $v=$r['actual'];$b=$r['budget'];$income=$r['kind']==='income';
            if($income)$actualIncome+=$v;else $actualExpense+=$v;
            if($b===null){
                if($v===0)continue;
                $missing++;if($income)$unbudgetedIncome+=$v;else $unbudgetedExpense+=$v;
                $rows[]=[$r['month'],$r['code'].' '.$r['name'],'Not set',money($v),'N/A','N/A','Unbudgeted'];
                continue;
            }
            if($income)$budgetIncome+=$b;else $budgetExpense+=$b;
            $variance=$income?$v-$b:$b-$v;
            $matched+=$variance;
            $rows[]=[$r['month'],$r['code'].' '.$r['name'],money($b),money($v),money($variance),self::formatRatio(self::ratio($variance,$b,100),'%'),$variance<0?'Adverse':($variance>0?'Favorable':'On budget')];
        }
        $totals=['Budget net income'=>money($budgetIncome),'Budget expenses'=>money($budgetExpense),'Actual net income (all accounts)'=>money($actualIncome),
            'Actual expenses (all accounts)'=>money($actualExpense),'Matched favorable / (adverse)'=>money($matched),
            'Unbudgeted income (net)'=>money($unbudgetedIncome),'Unbudgeted expenses (net)'=>money($unbudgetedExpense),'Unbudgeted account-months'=>(string)$missing];
        $notes=['A missing budget is not a zero budget. Variance is actual minus budget for income, budget minus actual for expenses. Zero budgets have no percentage denominator.',
            'Matched variance excludes unbudgeted account-months; actual totals include all posted income and expenses. No budget is inferred for unrecorded accounts.',
            'Future/open months may be incomplete. Budgets use the existing monthly account register, without a departmental or revised-budget dimension.'];
        if(!$entries)$notes[]='No posted income/expense activity or budgets exist in the interval.';
        return compact('headers','rows','totals','notes');
    }

    /** Exact backlog counts (not the 100-record queue preview). */
    private function controls(string $end):array {
        $cutoff=self::day($end,1);
        $headers=['Control','Exceptions / value','Status','Review action'];
        $rows=[];$exceptions=0;
        $check=function(string $name,int $count,string $action)use(&$rows,&$exceptions):void{
            $rows[]=[$name,(string)$count,$count===0?'No exception detected':'Review required',$action];
            if($count!==0)$exceptions++;
        };
        foreach(['invoice'=>'invoices','payment'=>'payments','expense'=>'expenses'] as $type=>$table){
            $date=$type==='expense'?'spent_on':'created_at';
            $amount=$type==='invoice'?'total_minor':'amount_minor';
            $r=$this->db->one("SELECT COUNT(*) AS n,COALESCE(SUM(s.$amount),0) AS amount FROM $table s
                WHERE s.$date<? AND NOT EXISTS(SELECT 1 FROM finance_journals j WHERE j.source_type=? AND j.source_id=s.id
                AND j.status='posted' AND j.journal_date<=?)",[$cutoff,$type,$end]);
            $n=(int)$r['n'];$check('Unposted '.ucfirst($type).' sources',$n,'Review source queue and evidence. Register amount: '.money($r['amount']).'. Zero/void invoices may require separate review.');
        }
        $check('Draft journals',(int)$this->db->value("SELECT COUNT(*) FROM finance_journals WHERE status='draft' AND journal_date<=?",[$end]),'Obtain independent approval or resolve the draft.');
        $check('Unbalanced or incomplete posted journals',(int)$this->db->value("SELECT COUNT(*) FROM (
            SELECT j.id FROM finance_journals j LEFT JOIN finance_lines l ON l.journal_id=j.id
            WHERE j.status='posted' AND j.journal_date<=? GROUP BY j.id
            HAVING COUNT(l.id)<2 OR COALESCE(SUM(l.debit_minor-l.credit_minor),0)<>0
            ) q",[$end]),'Investigate journal integrity; never edit posted lines directly.');
        $check('Manual journals without independent approval',(int)$this->db->value("SELECT COUNT(*) FROM finance_journals
            WHERE status='posted' AND source_type='manual' AND journal_date<=? AND (posted_by IS NULL OR posted_by=created_by)",[$end]),'Investigate maker-checker exceptions.');
        $check('Unclassified cash journals',(int)$this->db->value("SELECT COUNT(*) FROM finance_journals j
            WHERE j.status='posted' AND j.cash_flow='unclassified' AND j.journal_date<=?
            AND EXISTS(SELECT 1 FROM finance_lines l JOIN finance_accounts a ON a.id=l.account_id WHERE l.journal_id=j.id AND a.cash_account=1)",[$end]),'Review operating, investing and financing classification.');
        $check('Transfer journals with nonzero net cash',(int)$this->db->value("SELECT COUNT(*) FROM (
            SELECT j.id FROM finance_journals j JOIN finance_lines l ON l.journal_id=j.id JOIN finance_accounts a ON a.id=l.account_id
            WHERE j.status='posted' AND j.cash_flow='transfer' AND j.journal_date<=? AND a.cash_account=1 GROUP BY j.id
            HAVING SUM(l.debit_minor-l.credit_minor)<>0) q",[$end]),'Check transfer classification; internal transfers should net to zero.');
        $check('Currently void invoices with posted journals',(int)$this->db->value("SELECT COUNT(*) FROM invoices i
            JOIN finance_journals j ON j.source_type='invoice' AND j.source_id=i.id
            WHERE i.status='void' AND j.status='posted' AND j.journal_date<=?",[$end]),'Review source correction and reversal evidence.');
        $s=$this->snapshot($end);$ar=$this->receivableSummary($end);
        foreach(['Trial balance difference'=>$s['trial'],'Receivables reconciliation difference'=>$ar['difference']] as $label=>$value){
            if($value!==0)$exceptions++;
            $rows[]=[$label,money($value),$value===0?'No exception detected':'Review required','Trace supporting journals and source records; do not force a match.'];
        }
        $totals=['Checks requiring review'=>(string)$exceptions,'Checks executed'=>(string)count($rows)];
        $notes=['Cumulative checks through '.$end.'. Start date is not applied. This is a diagnostic working paper, not authorization to close a period.',
            'No detected exception is not an audit opinion. Opening balances, bank reconciliation, completeness, recognition, tax and financial-statement disclosures require separate review.'];
        return compact('headers','rows','totals','notes');
    }
}
