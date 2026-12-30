<?php
declare(strict_types=1);
namespace App\Services;
use App\Support\{AccountingInput as Input,ValidationException};

/** One set of close gates drives both the review screen and the actual close transaction. */
final class AccountingCloseReview {
    public function __construct(private AccountingLedger $ledger){}
    public function inspect(int $id): array {
        $this->ledger->requireReady();$db=$this->ledger->database();$period=$this->ledger->period($id);
        $start=$period['starts_on'];$end=$period['ends_on'];$checks=[];
        $add=function(string $name,bool $ok,string $detail,string $url)use(&$checks):void {
            $checks[]=['name'=>$name,'ok'=>$ok,'detail'=>$detail,'url'=>$url];
        };
        $add('Completed accounting period',$end<date('Y-m-d'),'Close only a completed accounting period, after its last calendar day.','/accounting/periods');
        $earlier=(int)$db->value("SELECT COUNT(*) FROM accounting_periods WHERE ends_on<? AND status='open'",[$start]);
        $add('Earlier periods closed',$earlier===0,$earlier.' earlier periods remain open. Close earlier accounting periods first.','/accounting/periods');
        $drafts=(int)$db->value("SELECT COUNT(*) FROM accounting_journals WHERE period_id=? AND status='draft'",[$id]);
        $add('Draft journals resolved',$drafts===0,$drafts.' draft journals require independent review or voiding.','/accounting/review');
        $budgets=(int)$db->value("SELECT COUNT(*) FROM accounting_budget_versions WHERE period_id=? AND status='draft'",[$id]);
        $add('Draft budgets resolved',$budgets===0,$budgets.' draft budget revisions remain.','/accounting/budgets');
        $coverage=(new AccountingSources($this->ledger))->coverage($start,$end);
        $query=http_build_query(['start'=>$start,'end'=>$end]);
        foreach($coverage as$type=>$c){
            $n=$c['unposted_count']+$c['mismatch_count'];
            $add(ucfirst($type).' source coverage',$n===0,$c['unposted_count'].' unposted and '.$c['mismatch_count'].' mismatched source documents.','/accounting/sources?'.$query.'&type='.$type);
        }
        $draftRecon=(int)$db->value("SELECT COUNT(*) FROM accounting_reconciliations WHERE as_of BETWEEN ? AND ? AND status='draft'",[$start,$end]);
        $add('Draft reconciliations resolved',$draftRecon===0,$draftRecon.' draft reconciliation papers remain.','/accounting/reconciliations');
        // Detect individual errors; two unbalanced vouchers must not cancel each other out.
        $bad=(int)$db->value("SELECT COUNT(*) FROM (SELECT j.id FROM accounting_journals j LEFT JOIN accounting_journal_lines l ON l.journal_id=j.id
            WHERE j.status='posted' AND j.journal_date<=? GROUP BY j.id
            HAVING COUNT(l.id)<2 OR COALESCE(SUM(l.debit_minor),0)<>COALESCE(SUM(l.credit_minor),0)
                OR COALESCE(SUM(l.debit_minor),0)=0) invalid",[$end]);
        $add('Individual posted vouchers balance',$bad===0,$bad.' posted vouchers fail the individual balance check.','/accounting/journals?status=posted&'.$query);
        $difference=(int)$db->value("SELECT COALESCE(SUM(l.debit_minor-l.credit_minor),0) FROM accounting_journal_lines l JOIN accounting_journals j ON j.id=l.journal_id WHERE j.status='posted' AND j.journal_date<=?",[$end]);
        $add('Cumulative trial balance equality',$difference===0,'Debit less credit: '.Input::display($difference).' AFN.','/accounting/reports/trial-balance?'.$query);
        $ar=(new AccountingSources($this->ledger))->receivables($end);
        $add('Patient receivables agree to operational register',$ar['ledger_difference']===0,'Ledger less operational receivables: '.Input::display($ar['ledger_difference']).' AFN.','/accounting/reports/receivables?'.$query);
        $ap=(new AccountingPayables($this->ledger))->ageing($end);
        $add('Supplier payables agree to subledger',$ap['difference']===0,'Ledger less supplier subledger: '.Input::display($ap['difference']).' AFN.','/accounting/reports/payables?'.$query);
        $cash=[];
        foreach($this->ledger->accounts() as$a){
            if(!(int)$a['is_cash'])continue;
            $balance=$this->ledger->balance((int)$a['id'],$end);
            $movements=(int)$db->value("SELECT COUNT(*) FROM accounting_journal_lines l JOIN accounting_journals j ON j.id=l.journal_id WHERE l.account_id=? AND j.status='posted' AND j.journal_date BETWEEN ? AND ?",[$a['id'],$start,$end]);
            if($balance===0&&$movements===0)continue;
            $recon=$db->one("SELECT r.*,COALESCE((SELECT SUM(amount_minor) FROM accounting_reconciliation_items WHERE reconciliation_id=r.id),0) AS adjustments FROM accounting_reconciliations r WHERE r.account_id=? AND r.as_of=? AND r.status='approved' ORDER BY r.id DESC LIMIT 1",[$a['id'],$end]);
            $valid=$recon && (int)$recon['book_minor']===$balance && (int)$recon['statement_minor']+(int)$recon['adjustments']===$balance;
            // Event IDs, rather than one-second timestamps, catch later backdated
            // postings with offsetting net cash. Missing approval evidence fails closed.
            if($valid){
                $approvedEvent=(int)$db->value("SELECT COALESCE(MAX(id),0) FROM audit_logs WHERE entity='accounting_reconciliations' AND entity_id=? AND action='approve'",[$recon['id']]);
                $valid=$approvedEvent>0 && !$db->value("SELECT al.id FROM audit_logs al JOIN accounting_journals j ON j.id=al.entity_id
                    JOIN accounting_journal_lines l ON l.journal_id=j.id WHERE al.entity='accounting_journals' AND al.action='post'
                    AND al.id>? AND l.account_id=? AND j.status='posted' AND j.journal_date<=? LIMIT 1",[$approvedEvent,$a['id'],$end]);
            }
            $url=$recon?'/accounting/reconciliations/'.$recon['id']:'/accounting/reconciliations/create';
            $detail=$recon?'Closing reconciliation must match the current ledger and have no later backdated postings.':'An independently approved reconciliation dated '.$end.' is required.';
            $cash[]=['code'=>$a['code'],'name'=>$a['name'],'balance'=>$balance,'ok'=>(bool)$valid,'url'=>$url];
            $add($a['code'].' · '.$a['name'].' closing reconciliation',(bool)$valid,$detail,$url);
        }
        $failures=array_values(array_filter($checks,static fn($c)=>!$c['ok']));
        return compact('period','checks','failures','cash')+['ready'=>!$failures&&$period['status']==='open'];
    }
    public function assertReady(int $id): void {
        $review=$this->inspect($id);
        if($review['failures'])throw new ValidationException(array_map(static fn($c)=>$c['name'].': '.$c['detail'],$review['failures']));
    }
}
