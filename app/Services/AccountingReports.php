<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\{Database,AccountingInput as Input,ValidationException};

/**
 * Financial reports use posted journal lines only. Drafts, void drafts,
 * operational document totals and unreviewed source records are not income
 * or cash movements in this ledger.
 *
 * The output is a management/reporting working paper, not a claim that the
 * entity has satisfied every IFRS recognition, measurement or disclosure rule.
 */
final class AccountingReports
{
    private Database $db;
    private AccountingSources $sources;
    private AccountingControls $controls;
    private AccountingPayables $payables;

    public function __construct(private AccountingLedger $ledger)
    {
        $this->db=$ledger->database();
        $this->sources=new AccountingSources($ledger);
        $this->controls=new AccountingControls($ledger);
        $this->payables=new AccountingPayables($ledger);
    }

    public static function catalog(): array
    {
        return [
            'trial-balance'=>['title'=>'Trial balance','category'=>'Financial statements','description'=>'Opening balances, period debits and credits, and closing balances.'],
            'profit-loss'=>['title'=>'Statement of profit or loss','category'=>'Financial statements','description'=>'Income, expenses and classified performance subtotals with a comparative period.'],
            'financial-position'=>['title'=>'Statement of financial position','category'=>'Financial statements','description'=>'Assets, liabilities and equity, including accumulated posted earnings.'],
            'cash-flow'=>['title'=>'Statement of cash flows — direct method','category'=>'Financial statements','description'=>'Classified cash movements and reconciliation of opening and closing cash.'],
            'equity'=>['title'=>'Statement of changes in equity','category'=>'Financial statements','description'=>'Opening equity, capital and reserve movements, and period earnings.'],
            'general-ledger'=>['title'=>'General ledger','category'=>'Ledger & controls','description'=>'Account opening balance, source vouchers, movements and running balance.'],
            'journal-register'=>['title'=>'Journal register','category'=>'Ledger & controls','description'=>'Chronological posted vouchers and exact debit/credit totals.'],
            'source-coverage'=>['title'=>'Source document reconciliation','category'=>'Ledger & controls','description'=>'Operational invoices, receipts and expenses compared with posted source vouchers.'],
            'receivables'=>['title'=>'Receivables ageing and control','category'=>'Ledger & controls','description'=>'As-of invoice balances by age since issue, with general-ledger reconciliation.'],
            'payables'=>['title'=>'Supplier payables ageing and control','category'=>'Ledger & controls','description'=>'Posted supplier bills, allocated settlements, due-date ageing and control account reconciliation.'],
            'cash-register'=>['title'=>'Cash and bank movement register','category'=>'Ledger & controls','description'=>'Gross cash inflows and outflows by account and classification.'],
            'inventory'=>['title'=>'Inventory valuation working paper','category'=>'Ledger & controls','description'=>'Current batch-cost estimates and stock-movement quantity checks.'],
            'department'=>['title'=>'Department performance','category'=>'Management accounting','description'=>'Posted income and expenses by assigned department, including unallocated amounts.'],
            'budget'=>['title'=>'Budget versus actual','category'=>'Management accounting','description'=>'Latest approved budget revisions compared with posted income and expense.'],
            'notes'=>['title'=>'Accounting notes and close working papers','category'=>'Management accounting','description'=>'Authored notes retained with accounting periods.'],
        ];
    }

    public function defaults(): array
    {
        $this->ledger->requireReady();
        return [
            'start'=>date('Y-m-01'),'end'=>date('Y-m-d'),
            'first_posting'=>$this->db->value("SELECT MIN(journal_date) FROM accounting_journals WHERE status='posted'"),
            'last_posting'=>$this->db->value("SELECT MAX(journal_date) FROM accounting_journals WHERE status='posted'"),
        ];
    }

    /**
     * A report table has explicit typed columns. Values are raw integer minor
     * units (or text), not HTML, so HTML and CSV share the same calculations.
     */
    private function table(string $name,array $columns,array $rows): array
    {
        return compact('name','columns','rows');
    }

    private function row(array $cells,string $style='normal',?string $url=null): array
    {
        return compact('cells','style','url');
    }

    private function moneyColumns(array $labels): array
    {
        return array_map(static fn($label)=>['label'=>$label,'type'=>'money'],$labels);
    }

    private function textColumn(string $label): array
    {
        return ['label'=>$label,'type'=>'text'];
    }

    private function paper(string $key,string $start,string $end,array $tables,array $notes=[],array $metrics=[]): array
    {
        $meta=self::catalog()[$key];
        // Every printable/exported paper includes a completeness caveat,
        // including a zero ledger that has not been populated.
        $first=$this->db->value("SELECT MIN(journal_date) FROM accounting_journals WHERE status='posted'");
        if (!$first) {
            $notes[]='There are no posted ledger records. Zero balances do not establish that the entity has no financial activity.';
        } elseif ($first>$start) {
            $notes[]='Earliest recorded ledger posting: '.$first.'. Review opening balances and coverage before interpreting the earlier interval.';
        }
        $notes[]='The ledger includes independently posted vouchers only. Review all operational source records and external accounting events; this paper does not certify completeness.';

        return [
            'key'=>$key,'title'=>$meta['title'],'description'=>$meta['description'],
            'start'=>$start,'end'=>$end,'currency'=>'AFN','generated_at'=>now(),
            'tables'=>$tables,'notes'=>$notes,'metrics'=>$metrics
        ];
    }

    private function previousDay(string $date): string
    {
        return date('Y-m-d',strtotime($date.' -1 day'));
    }

    private function comparison(string $start,string $end): array
    {
        // Equal-length preceding interval, not a misleading year-over-year label.
        $days=(int)(new \DateTimeImmutable($start))->diff(new \DateTimeImmutable($end))->format('%a')+1;
        $prior=date('Y-m-d',strtotime($start.' -'.$days.' days'));
        if ($prior<'1900-01-01') throw new ValidationException(['Choose a shorter or more recent comparative reporting interval.']);
        return [$prior,$this->previousDay($start)];
    }

    public function make(string $key,string $start,string $end,array $filters=[]): array
    {
        $this->ledger->requireReady();
        [$start,$end]=Input::range($start,$end);
        if (!isset(self::catalog()[$key])) throw new ValidationException(['Unknown financial report.']);
        if ($end>date('Y-m-d')) throw new ValidationException(['Reports through a future date are not supported.']);

        return match($key) {
            'trial-balance'=>$this->trialBalance($start,$end),
            'profit-loss'=>$this->profitLoss($start,$end),
            'financial-position'=>$this->financialPosition($start,$end),
            'cash-flow'=>$this->cashFlow($start,$end),
            'equity'=>$this->equity($start,$end),
            'general-ledger'=>$this->generalLedger($start,$end,Input::id($filters['account_id']??null,'Ledger account'),Input::page($filters['page']??null)),
            'journal-register'=>$this->journalRegister($start,$end,Input::page($filters['page']??null)),
            'source-coverage'=>$this->coverageReport($start,$end),
            'receivables'=>$this->receivablesReport($end),
            'payables'=>$this->payablesReport($end),
            'cash-register'=>$this->cashRegister($start,$end),
            'inventory'=>$this->inventoryReport(),
            'department'=>$this->departmentReport($start,$end),
            'budget'=>$this->budgetReport(Input::id($filters['period_id']??null,'Budget period')),
            'notes'=>$this->notesReport($start,$end),
        };
    }

    /**
     * Account aggregates: use a derived posted-lines query so a draft's line
     * cannot leak into a sum through an outer join. Includes zero accounts.
     */
    public function accountBalances(string $start,string $end): array
    {
        $this->ledger->requireReady();
        [$start,$end]=Input::range($start,$end);
        $rows=$this->db->all(
            "SELECT a.id,a.code,a.name,a.section,a.is_cash,a.active,
                COALESCE(x.opening_net,0) AS opening_net,
                COALESCE(x.period_debit,0) AS period_debit,
                COALESCE(x.period_credit,0) AS period_credit
             FROM accounting_accounts a LEFT JOIN (
                SELECT l.account_id,
                    SUM(CASE WHEN j.journal_date<? THEN l.debit_minor-l.credit_minor ELSE 0 END) AS opening_net,
                    SUM(CASE WHEN j.journal_date>=? THEN l.debit_minor ELSE 0 END) AS period_debit,
                    SUM(CASE WHEN j.journal_date>=? THEN l.credit_minor ELSE 0 END) AS period_credit
                FROM accounting_journal_lines l JOIN accounting_journals j ON j.id=l.journal_id
                WHERE j.status='posted' AND j.journal_date<=? GROUP BY l.account_id
             ) x ON x.account_id=a.id ORDER BY a.code",[$start,$start,$start,$end]
        );
        foreach ($rows as &$row) {
            foreach (['opening_net','period_debit','period_credit'] as $field) $row[$field]=(int)$row[$field];
            $row['movement']=$row['period_debit']-$row['period_credit'];
            $row['closing_net']=$row['opening_net']+$row['movement'];
        }
        unset($row);
        return $rows;
    }

    public function trialBalance(string $start,string $end): array
    {
        $accounts=$this->accountBalances($start,$end);
        $columns=[$this->textColumn('Code'),$this->textColumn('Account'),
            ...$this->moneyColumns(['Opening debit','Opening credit','Period debit','Period credit','Closing debit','Closing credit'])];
        $rows=[];
        $totals=array_fill(0,6,0);
        foreach ($accounts as $account) {
            $amounts=[max(0,$account['opening_net']),max(0,-$account['opening_net']),
                $account['period_debit'],$account['period_credit'],
                max(0,$account['closing_net']),max(0,-$account['closing_net'])];
            if (!array_filter($amounts)) continue;
            foreach ($amounts as $i=>$value) $totals[$i]+=$value;
            $rows[]=$this->row([$account['code'],$account['name'],...$amounts],'normal',
                '/accounting/reports/general-ledger?'.http_build_query(['start'=>$start,'end'=>$end,'account_id'=>$account['id']]));
        }
        $rows[]=$this->row(['','Total',...$totals],'total');
        $differences=[$totals[0]-$totals[1],$totals[2]-$totals[3],$totals[4]-$totals[5]];
        $rows[]=$this->row(['','Debit minus credit',$differences[0],null,$differences[1],null,$differences[2],null],'check');

        return $this->paper('trial-balance',$start,$end,[$this->table('Ledger control balances',$columns,$rows)],[
            'A zero difference checks arithmetic balance, not completeness or correct classification.',
            'Accounts with no opening balance or period movements are omitted from this working paper.'
        ],[
            ['label'=>'Closing debits','value'=>$totals[4],'type'=>'money'],
            ['label'=>'Closing credits','value'=>$totals[5],'type'=>'money'],
            ['label'=>'Difference','value'=>$differences[2],'type'=>'money'],
        ]);
    }

    private function performance(array $accounts,string $field='movement'): array
    {
        $totals=array_fill_keys(array_keys(Input::sectionLabels()),0);
        foreach ($accounts as $account) {
            $section=$account['section'];
            if (!Input::isPerformance($section)) continue;
            $totals[$section]+=Input::normalBalance($section,(int)$account[$field]);
        }
        $operating=$totals['operating_income']-$totals['operating_expense'];
        $investing=$totals['investing_income']-$totals['investing_expense'];
        $financing=$totals['financing_income']-$totals['financing_expense'];
        $beforeFinance=$operating+$investing;
        $beforeTax=$beforeFinance+$financing;
        return $totals+[
            'operating_profit'=>$operating,'investing_result'=>$investing,'financing_result'=>$financing,
            'before_financing_tax'=>$beforeFinance,'before_tax'=>$beforeTax,
            'profit'=>$beforeTax-$totals['tax_expense']
        ];
    }

    public function profitLoss(string $start,string $end): array
    {
        [$priorStart,$priorEnd]=$this->comparison($start,$end);
        $currentAccounts=$this->accountBalances($start,$end);
        $priorAccounts=array_column($this->accountBalances($priorStart,$priorEnd),null,'id');
        $current=$this->performance($currentAccounts);
        $prior=$this->performance(array_values($priorAccounts));
        $columns=[$this->textColumn('Account / subtotal'),...$this->moneyColumns(['Current period','Preceding interval','Change'])];
        $rows=[];
        $addSection=function(string $section)use(&$rows,$currentAccounts,$priorAccounts,$current,$prior):void {
            $rows[]=$this->row([Input::sectionLabels()[$section],null,null,null],'section');
            foreach ($currentAccounts as $account) {
                if ($account['section']!==$section) continue;
                $actual=Input::normalBalance($section,$account['movement']);
                $compare=Input::normalBalance($section,$priorAccounts[$account['id']]['movement']??0);
                if ($actual===0&&$compare===0) continue;
                $rows[]=$this->row([$account['code'].' · '.$account['name'],$actual,$compare,$actual-$compare]);
            }
            $rows[]=$this->row(['Total '.strtolower(Input::sectionLabels()[$section]),$current[$section],$prior[$section],$current[$section]-$prior[$section]],'subtotal');
        };
        $addTotal=function(string $label,string $key)use(&$rows,$current,$prior):void {
            $rows[]=$this->row([$label,$current[$key],$prior[$key],$current[$key]-$prior[$key]],'total');
        };
        $addSection('operating_income');
        $addSection('operating_expense');
        $addTotal('Operating profit / (loss)','operating_profit');
        $addSection('investing_income');
        $addSection('investing_expense');
        $addTotal('Profit / (loss) before financing and income tax','before_financing_tax');
        $addSection('financing_income');
        $addSection('financing_expense');
        $addTotal('Profit / (loss) before income tax','before_tax');
        $addSection('tax_expense');
        $addTotal('Profit / (loss) for the period','profit');
        return $this->paper('profit-loss',$start,$end,[$this->table('Classified performance',$columns,$rows)],[
            'Comparative interval: '.$priorStart.' through '.$priorEnd.'. This is an equal-length preceding interval, not necessarily the previous financial year.',
            'Classifications and recognition are the entity’s reviewed accounting choices. Expenses are shown as positive balances and deducted in subtotals.',
            'This management working paper is not a complete IFRS 18 statement. It does not include other comprehensive income or all required disclosures.'
        ],[
            ['label'=>'Operating income','value'=>$current['operating_income'],'type'=>'money'],
            ['label'=>'Operating profit / (loss)','value'=>$current['operating_profit'],'type'=>'money'],
            ['label'=>'Profit / (loss)','value'=>$current['profit'],'type'=>'money'],
        ]);
    }

    public function financialPosition(string $start,string $end): array
    {
        $accounts=$this->accountBalances($start,$end);
        $columns=[$this->textColumn('Account / subtotal'),...$this->moneyColumns(['At '.$end,'At '.$this->previousDay($start)])];
        $rows=[];
        $closing=array_fill_keys(array_keys(Input::sectionLabels()),0);
        $opening=$closing;
        foreach (['asset_current','asset_noncurrent','liability_current','liability_noncurrent','equity'] as $section) {
            $rows[]=$this->row([Input::sectionLabels()[$section],null,null],'section');
            foreach ($accounts as $account) {
                if ($account['section']!==$section) continue;
                $a=Input::normalBalance($section,$account['closing_net']);
                $b=Input::normalBalance($section,$account['opening_net']);
                $closing[$section]+=$a;$opening[$section]+=$b;
                if ($a!==0||$b!==0) $rows[]=$this->row([$account['code'].' · '.$account['name'],$a,$b]);
            }
            if ($section==='equity') {
                // Revenue and expense accounts are not automatically closed to
                // retained earnings. Their cumulative net is presented here.
                $p=$this->performance($accounts,'closing_net')['profit'];
                $q=$this->performance($accounts,'opening_net')['profit'];
                $closing[$section]+=$p;$opening[$section]+=$q;
                $rows[]=$this->row(['Cumulative unclosed posted earnings',$p,$q]);
            }
            $rows[]=$this->row(['Total '.strtolower(Input::sectionLabels()[$section]),$closing[$section],$opening[$section]],'subtotal');
        }
        $assets=$closing['asset_current']+$closing['asset_noncurrent'];
        $priorAssets=$opening['asset_current']+$opening['asset_noncurrent'];
        $liabilities=$closing['liability_current']+$closing['liability_noncurrent'];
        $priorLiabilities=$opening['liability_current']+$opening['liability_noncurrent'];
        $rows[]=$this->row(['Total assets',$assets,$priorAssets],'total');
        $rows[]=$this->row(['Total liabilities',$liabilities,$priorLiabilities],'total');
        $rows[]=$this->row(['Total equity and liabilities',$closing['equity']+$liabilities,$opening['equity']+$priorLiabilities],'total');
        $difference=$assets-$liabilities-$closing['equity'];
        $rows[]=$this->row(['Accounting equation difference',$difference,$priorAssets-$priorLiabilities-$opening['equity']],'check');

        return $this->paper('financial-position',$start,$end,[$this->table('Financial position',$columns,$rows)],[
            'The comparison date is the day immediately before the selected period.',
            'Opening balances must be reviewed and posted for the ledger to represent the whole entity.',
            'No automatic depreciation, impairment, tax calculation, lease measurement or external audit is supplied.'
        ],[
            ['label'=>'Total assets','value'=>$assets,'type'=>'money'],
            ['label'=>'Total liabilities','value'=>$liabilities,'type'=>'money'],
            ['label'=>'Equity / funds','value'=>$closing['equity'],'type'=>'money'],
            ['label'=>'Equation difference','value'=>$difference,'type'=>'money'],
        ]);
    }

    public function cashFlow(string $start,string $end): array
    {
        $accounts=$this->accountBalances($start,$end);
        $opening=$closing=0;
        foreach ($accounts as $account) {
            if (!(int)$account['is_cash']) continue;
            $opening+=$account['opening_net'];$closing+=$account['closing_net'];
        }
        $entries=$this->db->all(
            "SELECT l.cash_class,COALESCE(SUM(l.debit_minor),0) AS receipts,
                 COALESCE(SUM(l.credit_minor),0) AS payments
             FROM accounting_journal_lines l JOIN accounting_journals j ON j.id=l.journal_id
             JOIN accounting_accounts a ON a.id=l.account_id
             WHERE j.status='posted' AND a.is_cash=1 AND j.journal_date>=? AND j.journal_date<=?
             GROUP BY l.cash_class",[$start,$end]
        );
        $classes=[];
        foreach ($entries as $entry) {
            $key=$entry['cash_class']??'unclassified';
            $classes[$key]=['receipts'=>(int)$entry['receipts'],'payments'=>(int)$entry['payments']];
        }
        $rows=[];
        $net=0;
        foreach (['operating'=>'Operating activities','investing'=>'Investing activities','financing'=>'Financing activities'] as $key=>$label) {
            $a=$classes[$key]??['receipts'=>0,'payments'=>0];
            $value=$a['receipts']-$a['payments'];$net+=$value;
            $rows[]=$this->row([$label,null,null,null],'section');
            $rows[]=$this->row(['Gross cash receipts',$a['receipts'],null,null]);
            $rows[]=$this->row(['Gross cash payments',null,$a['payments'],null]);
            $rows[]=$this->row(['Net cash from '.strtolower($label),null,null,$value],'subtotal');
        }
        $initial=($classes['opening']['receipts']??0)-($classes['opening']['payments']??0);
        $transfers=($classes['transfer']['receipts']??0)-($classes['transfer']['payments']??0);
        $unclassified=($classes['unclassified']['receipts']??0)-($classes['unclassified']['payments']??0);
        $rows[]=$this->row(['Net movement from classified activities',null,null,$net],'total');
        $rows[]=$this->row(['Opening cash before the selected period',null,null,$opening]);
        $rows[]=$this->row(['Initial ledger opening cash introduced (not a cash flow)',null,null,$initial]);
        $rows[]=$this->row(['Net internal cash transfers (should be zero)',null,null,$transfers],'check');
        $rows[]=$this->row(['Unclassified cash movement (should be zero)',null,null,$unclassified],'check');
        $rows[]=$this->row(['Closing cash and cash equivalents',null,null,$closing],'total');
        $difference=$closing-$opening-$initial-$net-$transfers-$unclassified;
        $rows[]=$this->row(['Cash reconciliation difference',null,null,$difference],'check');
        return $this->paper('cash-flow',$start,$end,[$this->table('Direct cash movement and reconciliation',[
            $this->textColumn('Cash flow'),...$this->moneyColumns(['Receipts','Payments','Net movement'])],$rows)],[
            'Classification is recorded on each cash line by the preparer and independently reviewed before posting.',
            'Cash-to-cash transfers are excluded from operating, investing and financing activities.',
            'The aggregate categories are a direct-method working paper; a complete external statement requires policy review, disaggregation and supporting disclosures.'
        ],[
            ['label'=>'Opening cash','value'=>$opening,'type'=>'money'],
            ['label'=>'Net cash flows','value'=>$net,'type'=>'money'],
            ['label'=>'Closing cash','value'=>$closing,'type'=>'money'],
            ['label'=>'Reconciliation difference','value'=>$difference,'type'=>'money'],
        ]);
    }

    public function equity(string $start,string $end): array
    {
        $accounts=$this->accountBalances($start,$end);
        $rows=[];
        $opening=$movement=$closing=0;
        foreach ($accounts as $account) {
            if ($account['section']!=='equity') continue;
            $a=-$account['opening_net'];$b=-$account['movement'];$c=-$account['closing_net'];
            $opening+=$a;$movement+=$b;$closing+=$c;
            if ($a||$b||$c) $rows[]=$this->row([$account['code'].' · '.$account['name'],$a,$b,$c]);
        }
        $priorProfit=$this->performance($accounts,'opening_net')['profit'];
        $periodProfit=$this->performance($accounts)['profit'];
        $cumulative=$this->performance($accounts,'closing_net')['profit'];
        $rows[]=$this->row(['Cumulative unclosed earnings',$priorProfit,$periodProfit,$cumulative]);
        $rows[]=$this->row(['Total equity / funds',$opening+$priorProfit,$movement+$periodProfit,$closing+$cumulative],'total');
        $rows[]=$this->row(['Opening plus movement less closing',null,null,$opening+$priorProfit+$movement+$periodProfit-$closing-$cumulative],'check');
        return $this->paper('equity',$start,$end,[$this->table('Equity movement by account',[
            $this->textColumn('Equity component'),...$this->moneyColumns(['Opening','Movement','Closing'])
        ],$rows)],[
            'Movements include reviewed capital, reserves and distribution postings, with net earnings shown separately.',
            'Opening vouchers dated within the selected interval appear in movement. No OCI or automatic year-end closing entries are generated.'
        ]);
    }

    public function generalLedger(string $start,string $end,int $id,int $page=1): array
    {
        $account=$this->ledger->account($id);
        $params=[$id,$start,$end];
        $where=" FROM accounting_journal_lines l JOIN accounting_journals j ON j.id=l.journal_id
                 WHERE l.account_id=? AND j.status='posted' AND j.journal_date>=? AND j.journal_date<=?";
        $count=(int)$this->db->value('SELECT COUNT(*)'.$where,$params);
        $page=min(max(1,$page),max(1,(int)ceil($count/50)));
        $offset=($page-1)*50;
        $opening=$this->ledger->balance($id,$this->previousDay($start));
        $brought=$opening;
        if ($offset>0) {
            $brought+=(int)$this->db->value(
                'SELECT COALESCE(SUM(prior.net),0) FROM (SELECT l.debit_minor-l.credit_minor AS net'.$where.
                ' ORDER BY j.journal_date,j.id,l.line_no LIMIT '.$offset.') prior',$params
            );
        }
        $items=$this->db->all('SELECT j.id AS voucher_id,j.number,j.journal_date,j.description,l.debit_minor,l.credit_minor,l.memo'.
            $where.' ORDER BY j.journal_date,j.id,l.line_no LIMIT 50 OFFSET '.$offset,$params);
        $balance=$brought;
        $rows=[$this->row(['','Balance brought forward','',null,null,$brought],'subtotal')];
        foreach ($items as $item) {
            $debit=(int)$item['debit_minor'];$credit=(int)$item['credit_minor'];$balance+=$debit-$credit;
            $rows[]=$this->row([$item['journal_date'],$item['number'],$item['memo']?:$item['description'],$debit,$credit,$balance],'normal',
                '/accounting/journals/'.(int)$item['voucher_id']);
        }
        $rows[]=$this->row(['','Closing balance on this page','',null,null,$balance],'subtotal');
        $closing=$this->ledger->balance($id,$end);
        $report=$this->paper('general-ledger',$start,$end,[$this->table($account['code'].' · '.$account['name'],[
            $this->textColumn('Date'),$this->textColumn('Voucher'),$this->textColumn('Description'),
            ...$this->moneyColumns(['Debit','Credit','Running debit less credit'])
        ],$rows)],[
            'Balances are shown as debit less credit. A negative value is a net credit.',
            'The general ledger is paginated; print or CSV exports cover the displayed page and its brought-forward balance.'
        ],[
            ['label'=>'Period opening','value'=>$opening,'type'=>'money'],
            ['label'=>'Period closing','value'=>$closing,'type'=>'money'],
        ]);
        $report['pagination']=['page'=>$page,'pages'=>max(1,(int)ceil($count/50)),'count'=>$count];
        return $report;
    }

    public function journalRegister(string $start,string $end,int $page): array
    {
        $params=[$start,$end];
        $where=" FROM accounting_journals j WHERE j.status='posted' AND j.journal_date>=? AND j.journal_date<=?";
        $count=(int)$this->db->value('SELECT COUNT(*)'.$where,$params);
        $page=min(max(1,$page),max(1,(int)ceil($count/50)));
        $rows=[];
        $items=$this->db->all(
            'SELECT j.id,j.number,j.journal_date,j.kind,j.description,
            (SELECT COALESCE(SUM(l.debit_minor),0) FROM accounting_journal_lines l WHERE l.journal_id=j.id) AS debit,
            (SELECT COALESCE(SUM(l.credit_minor),0) FROM accounting_journal_lines l WHERE l.journal_id=j.id) AS credit'.
            $where.' ORDER BY j.journal_date,j.id LIMIT 50 OFFSET '.(($page-1)*50),$params
        );
        foreach ($items as $item) {
            $rows[]=$this->row([$item['journal_date'],$item['number'],ucfirst($item['kind']),$item['description'],(int)$item['debit'],(int)$item['credit']],'normal','/accounting/journals/'.(int)$item['id']);
        }
        $report=$this->paper('journal-register',$start,$end,[$this->table('Posted journals',[
            $this->textColumn('Date'),$this->textColumn('Voucher'),$this->textColumn('Type'),$this->textColumn('Description'),
            ...$this->moneyColumns(['Debit','Credit'])
        ],$rows)],['Register is paginated. Draft and void vouchers remain in the journal workflow, not this report.']);
        $report['pagination']=['page'=>$page,'pages'=>max(1,(int)ceil($count/50)),'count'=>$count];
        return $report;
    }

    public function coverageReport(string $start,string $end): array
    {
        $summary=$this->sources->coverage($start,$end);
        $rows=[];
        foreach ($summary as $type=>$item) {
            $rows[]=$this->row([$item['label'],(string)$item['document_count'],$item['source_minor'],(string)$item['posted_count'],
                $item['posted_minor'],(string)$item['unposted_count'],$item['unposted_minor'],(string)$item['mismatch_count']],
                $item['unposted_count']||$item['mismatch_count']?'check':'normal',
                '/accounting/sources?'.http_build_query(['type'=>$type,'start'=>$start,'end'=>$end,'status'=>'unposted']));
        }
        return $this->paper('source-coverage',$start,$end,[$this->table('Operational source documents',[
            $this->textColumn('Register'),$this->textColumn('Documents'),$this->moneyColumns(['Source amount'])[0],
            $this->textColumn('Posted'),$this->moneyColumns(['Posted source amount'])[0],
            $this->textColumn('Unposted'),$this->moneyColumns(['Unposted amount'])[0],$this->textColumn('Amount exceptions')
        ],$rows)],[
            'Zero-value invoices and void invoices are excluded. Drafts are included in the unposted count.',
            'Amounts are shown separately by register: an invoice and its receipt are not two revenues and must not be added together.',
            'A zero exception count does not establish that all external transactions, opening balances or adjustments have been captured.'
        ]);
    }

    public function receivablesReport(string $asOf): array
    {
        $data=$this->sources->receivables($asOf);
        $bucketRows=[];
        foreach ($data['buckets'] as $label=>$amount) $bucketRows[]=$this->row([$label,$amount]);
        $bucketRows[]=$this->row(['Total operational receivables',$data['operational_total']],'total');
        $control=[
            $this->row(['Operational invoice balance',$data['operational_total']]),
            $this->row(['Net posted linked invoices and receipts',$data['linked_posted_total']]),
            $this->row(['General ledger patient receivables',$data['ledger_total']]),
            $this->row(['Ledger less operational balance',$data['ledger_difference']],'check'),
            $this->row(['Unlinked opening balances and adjustments',$data['unlinked_or_adjustments']],'check'),
        ];
        $details=[];
        foreach ($data['details'] as $item) {
            $details[]=$this->row([$item['number'],$item['date'],(string)$item['age'],$item['bucket'],$item['balance'],$item['posted_balance']]);
        }
        $two=[$this->textColumn('Description'),...$this->moneyColumns(['AFN'])];
        return $this->paper('receivables',$asOf,$asOf,[
            $this->table('Age since invoice issue',$two,$bucketRows),
            $this->table('Control account reconciliation',$two,$control),
            $this->table('Open operational invoice balances',[
                $this->textColumn('Invoice'),$this->textColumn('Issued'),$this->textColumn('Days'),
                $this->textColumn('Age band'),...$this->moneyColumns(['Operational','Posted linked'])
            ],$details)
        ],[
            'There are no invoice due dates in the original register. Age is measured from issue date, not delinquency or overdue status.',
            'The as-of balance is reconstructed using dated receipts, not the current paid_minor cache.',
            'This report does not calculate expected credit losses, insurance claims or write-offs.'
        ]);
    }

    public function payablesReport(string $asOf): array
    {
        $data=$this->payables->ageing($asOf);
        $buckets=[];
        foreach ($data['buckets'] as $label=>$amount) $buckets[]=$this->row([$label,$amount]);
        $buckets[]=$this->row(['Total posted supplier balances',$data['subledger_total']],'total');
        $control=[
            $this->row(['Supplier subledger balance',$data['subledger_total']]),
            $this->row(['General ledger supplier payables',$data['ledger_total']]),
            $this->row(['Ledger less supplier subledger',$data['difference']],'check')
        ];
        $rows=[];
        foreach ($data['details'] as $item) {
            $rows[]=$this->row([
                $item['supplier_name'],$item['document_number'],$item['bill_date'],$item['due_date'],
                $item['bucket'],$item['amount'],$item['paid'],$item['balance']
            ],'normal','/accounting/payables/'.$item['id']);
        }
        $columns=[$this->textColumn('Description'),...$this->moneyColumns(['AFN'])];
        return $this->paper('payables',$asOf,$asOf,[
            $this->table('Due-date ageing',$columns,$buckets),
            $this->table('Supplier control account',$columns,$control),
            $this->table('Outstanding supplier bills',[
                $this->textColumn('Supplier'),$this->textColumn('Bill reference'),$this->textColumn('Bill date'),
                $this->textColumn('Due date'),$this->textColumn('Age band'),
                ...$this->moneyColumns(['Billed','Settled','Outstanding'])
            ],$rows)
        ],[
            'Only posted supplier bills and their posted allocated payments are included.',
            'Any manual or opening supplier-control balance not represented by supplier bills appears as a reconciliation difference.',
            'Supplier returns, credits, discounts and foreign-currency settlement require additional reviewed workflows.'
        ],[
            ['label'=>'Supplier balances','value'=>$data['subledger_total'],'type'=>'money'],
            ['label'=>'Ledger payables','value'=>$data['ledger_total'],'type'=>'money'],
            ['label'=>'Reconciliation difference','value'=>$data['difference'],'type'=>'money'],
        ]);
    }

    public function cashRegister(string $start,string $end): array
    {
        $rows=[];
        $items=$this->db->all(
            "SELECT a.code,a.name,l.cash_class,
                COALESCE(SUM(l.debit_minor),0) AS receipts,COALESCE(SUM(l.credit_minor),0) AS payments
             FROM accounting_journal_lines l JOIN accounting_journals j ON j.id=l.journal_id
             JOIN accounting_accounts a ON a.id=l.account_id
             WHERE a.is_cash=1 AND j.status='posted' AND j.journal_date>=? AND j.journal_date<=?
             GROUP BY a.code,a.name,l.cash_class ORDER BY a.code,l.cash_class",[$start,$end]
        );
        foreach ($items as $item) {
            $debit=(int)$item['receipts'];$credit=(int)$item['payments'];
            $rows[]=$this->row([$item['code'],$item['name'],ucfirst($item['cash_class']??'unclassified'),$debit,$credit,$debit-$credit]);
        }
        return $this->paper('cash-register',$start,$end,[$this->table('Cash by account and class',[
            $this->textColumn('Code'),$this->textColumn('Cash account'),$this->textColumn('Classification'),
            ...$this->moneyColumns(['Debit / receipts','Credit / payments','Net'])
        ],$rows)],['Opening-balance and internal-transfer movements are separately identified. Use the cash-flow statement for classified net cash flows.']);
    }

    public function inventoryReport(): array
    {
        $today=date('Y-m-d');
        $items=$this->db->all(
            "SELECT b.id,m.name,b.batch_number,b.expires_on,b.quantity_available,b.unit_cost_minor,
              COALESCE((SELECT SUM(s.quantity) FROM stock_movements s WHERE s.batch_id=b.id),0) AS movement_qty
             FROM medicine_batches b JOIN medicines m ON m.id=b.medicine_id ORDER BY m.name,b.expires_on,b.id"
        );
        $rows=[];
        $cost=$expired=$differences=0;
        foreach ($items as $item) {
            $qty=(int)$item['quantity_available'];
            $movement=(int)$item['movement_qty'];
            $value=$qty*(int)$item['unit_cost_minor'];
            if (!is_int($value)||!is_int($cost+$value)) throw new ValidationException(['Inventory totals exceed the supported reporting range.']);
            $cost+=$value;
            if ($item['expires_on']<$today) $expired+=$value;
            if ($movement!==$qty) $differences++;
            $rows[]=$this->row([$item['name'],$item['batch_number'],$item['expires_on'],(string)$qty,(string)$movement,
                (int)$item['unit_cost_minor'],$value],$movement!==$qty||$item['expires_on']<$today?'check':'normal');
        }
        $ledgerAccount=$this->ledger->accountCode('1200');
        $gl=$this->ledger->balance((int)$ledgerAccount['id'],$today);
        return $this->paper('inventory',$today,$today,[
            $this->table('Current operational batches',[
                $this->textColumn('Medicine'),$this->textColumn('Batch'),$this->textColumn('Expiry'),
                $this->textColumn('Available units'),$this->textColumn('Movement units'),
                ...$this->moneyColumns(['Unit cost','Recorded batch cost'])
            ],$rows),
            $this->table('Inventory control comparison',[$this->textColumn('Description'),...$this->moneyColumns(['AFN'])],[
                $this->row(['Gross current batch-cost estimate',$cost]),
                $this->row(['Of which expired stock at recorded cost',$expired],'check'),
                $this->row(['Medicine inventory general ledger',$gl]),
                $this->row(['Ledger less batch-cost estimate',$gl-$cost],'check'),
            ])
        ],[
            'This is a current snapshot, not a historic stock valuation. Date filters do not backdate the operational batch balance.',
            'Recorded batch costs do not establish net realisable value, impairment, or a compliant cost-flow method.',
            'Inventory receipts, consumption, write-downs and adjustments must be reviewed and posted separately; no automatic stock valuation journals are generated.'
        ],[
            ['label'=>'Batch-cost estimate','value'=>$cost,'type'=>'money'],
            ['label'=>'Expired batch cost','value'=>$expired,'type'=>'money'],
            ['label'=>'Quantity exceptions','value'=>(string)$differences,'type'=>'text'],
        ]);
    }

    public function departmentReport(string $start,string $end): array
    {
        $items=$this->db->all(
            "SELECT l.department_id,d.name AS department,a.section,SUM(l.debit_minor-l.credit_minor) AS net
             FROM accounting_journal_lines l JOIN accounting_journals j ON j.id=l.journal_id
             JOIN accounting_accounts a ON a.id=l.account_id LEFT JOIN departments d ON d.id=l.department_id
             WHERE j.status='posted' AND j.journal_date>=? AND j.journal_date<=?
             GROUP BY l.department_id,d.name,a.section ORDER BY d.name,a.section",[$start,$end]
        );
        $groups=[];
        foreach ($items as $item) {
            $section=$item['section'];
            if (!Input::isPerformance($section)) continue;
            $id=(int)($item['department_id']??0);
            $groups[$id]??=['name'=>$item['department']??'Unallocated','income'=>0,'expense'=>0];
            $groups[$id][Input::isIncome($section)?'income':'expense']+=Input::normalBalance($section,(int)$item['net']);
        }
        $rows=[];$income=$expense=0;
        foreach ($groups as $group) {
            $income+=$group['income'];$expense+=$group['expense'];
            $rows[]=$this->row([$group['name'],$group['income'],$group['expense'],$group['income']-$group['expense']]);
        }
        $rows[]=$this->row(['Total',$income,$expense,$income-$expense],'total');
        return $this->paper('department',$start,$end,[$this->table('Recorded department allocation',[
            $this->textColumn('Department'),...$this->moneyColumns(['Income','Expenses','Net'])
        ],$rows)],[
            'Only the department explicitly recorded on a journal line is used. Unallocated amounts are shown rather than allocated by guesswork.',
            'This is not a fully allocated costing or departmental profitability model.'
        ]);
    }

    public function budgetReport(int $id): array
    {
        $data=$this->controls->budgetReport($id);
        $period=$data['period'];
        $rows=[];
        foreach ($data['out'] as $item) {
            $rows[]=$this->row([$item['code'],$item['name'],$item['budget'],$item['actual'],$item['variance']],
                $item['budget']===null?'check':'normal');
        }
        return $this->paper('budget',$period['starts_on'],$period['ends_on'],[$this->table('Approved budgets · '.$period['label'],[
            $this->textColumn('Code'),$this->textColumn('Account'),...$this->moneyColumns(['Approved budget','Actual','Favourable / (adverse)'])
        ],$rows)],[
            'Only the latest approved revision per account and period is included.',
            'Favourable means actual income above budget or actual expense below budget. A blank budget means no approved allocation, not a zero budget.',
            'No forecast, commitment accounting or automatic budget enforcement is inferred.'
        ]);
    }

    public function notesReport(string $start,string $end): array
    {
        $notes=$this->db->all(
            'SELECT n.topic,n.body,n.prepared_at,u.name AS preparer,p.label
             FROM accounting_notes n JOIN accounting_periods p ON p.id=n.period_id
             JOIN users u ON u.id=n.prepared_by WHERE p.starts_on<=? AND p.ends_on>=?
             ORDER BY p.starts_on,n.id',[$end,$start]
        );
        $rows=[];
        foreach ($notes as $note) {
            $rows[]=$this->row([$note['label'],$note['topic'],$note['body'],$note['preparer'],$note['prepared_at']]);
        }
        return $this->paper('notes',$start,$end,[$this->table('Authored working papers',array_map(fn($label)=>$this->textColumn($label),[
            'Period','Topic','Note','Prepared by','Prepared at'
        ]),$rows)],[
            'Notes are authored working papers, not independently audited disclosures.',
            'The latest note does not silently replace earlier evidence. The period-close record contains its separate review explanation.'
        ]);
    }

    public function dashboard(string $start,string $end): array
    {
        $accounts=$this->accountBalances($start,$end);
        $performance=$this->performance($accounts);
        $cash=0;$ar=0;$ap=0;
        foreach ($accounts as $account) {
            if ((int)$account['is_cash']) $cash+=$account['closing_net'];
            if ($account['code']==='1100') $ar=$account['closing_net'];
            if ($account['code']==='2000') $ap=-$account['closing_net'];
        }
        $summary=$this->sources->coverage($start,$end);
        $drafts=(int)$this->db->value("SELECT COUNT(*) FROM accounting_journals WHERE status='draft'");
        $openPeriods=(int)$this->db->value("SELECT COUNT(*) FROM accounting_periods WHERE status='open'");
        $recent=$this->db->all("SELECT id,number,journal_date,description,status,kind FROM accounting_journals ORDER BY id DESC LIMIT 7");
        $controls=[
            ['label'=>'Draft vouchers awaiting review','count'=>$drafts,'url'=>'/accounting/journals?status=draft'],
            ['label'=>'Open accounting periods','count'=>$openPeriods,'url'=>'/accounting/periods'],
            ['label'=>'Unposted source records in this period','count'=>array_sum(array_column($summary,'unposted_count')),'url'=>'/accounting/sources'],
            ['label'=>'Draft budget revisions','count'=>(int)$this->db->value("SELECT COUNT(*) FROM accounting_budget_versions WHERE status='draft'"),'url'=>'/accounting/budgets'],
            ['label'=>'Draft reconciliation papers','count'=>(int)$this->db->value("SELECT COUNT(*) FROM accounting_reconciliations WHERE status='draft'"),'url'=>'/accounting/reconciliations'],
        ];
        return compact('performance','cash','ar','ap','summary','recent','controls')+$this->defaults();
    }
}
