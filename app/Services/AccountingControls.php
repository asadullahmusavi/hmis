<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\{Auth,Audit,Database,AccountingInput as Input,Validator,ValidationException};

/**
 * Management accounting and control working papers. Budget revisions, bank
 * reconciliation snapshots and disclosure notes retain their authors.
 */
final class AccountingControls
{
    private Database $db;

    public function __construct(private AccountingLedger $ledger)
    {
        $this->db=$ledger->database();
    }

    public function budgets(): array
    {
        $this->ledger->requireReady();
        return $this->db->all(
            'SELECT b.*,p.label AS period_label,a.code,a.name AS account_name,
               u.name AS prepared_name,v.name AS approved_name
             FROM accounting_budget_versions b JOIN accounting_periods p ON p.id=b.period_id
             JOIN accounting_accounts a ON a.id=b.account_id
             JOIN users u ON u.id=b.prepared_by LEFT JOIN users v ON v.id=b.approved_by
             ORDER BY p.starts_on DESC,b.id DESC'
        );
    }

    public function prepareBudget(array $input): int
    {
        return $this->ledger->write('accounting.prepare',function()use($input):int {
            $period=$this->ledger->period(Input::id($input['period_id']??null,'Period'),true);
            $account=$this->ledger->account(Input::id($input['account_id']??null,'Account'));
            if (!Input::isPerformance($account['section'])||(int)$account['active']!==1) {
                throw new ValidationException(['Budgets require an active income or expense account.']);
            }
            $key=Validator::requestKey($input);
            if ($prior=$this->prior('accounting_budget_versions',$key)) return $prior;
            $amount=Input::amount($input['amount']??null);
            $note=Input::text($input,'note',500);
            if ($this->db->value("SELECT id FROM accounting_budget_versions WHERE period_id=? AND account_id=? AND status='draft'",[$period['id'],$account['id']])) {
                throw new ValidationException(['Resolve the existing draft budget revision first.']);
            }
            $id=$this->db->insert('accounting_budget_versions',[
                'period_id'=>(int)$period['id'],'account_id'=>(int)$account['id'],'amount_minor'=>$amount,
                'note'=>$note,'status'=>'draft','prepared_by'=>Auth::id(),'prepared_at'=>now(),'request_key'=>$key
            ]);
            Audit::log('prepare','accounting_budget_versions',$id,['period_id','account_id','amount_minor']);
            return $id;
        });
    }

    public function reviewBudget(int $id,bool $approve,array $input): void
    {
        $this->ledger->write($approve?'accounting.post':'accounting.prepare',function()use($id,$approve,$input):void {
            $row=$this->db->one('SELECT * FROM accounting_budget_versions WHERE id=?',[$id]);
            if (!$row||$row['status']!=='draft') throw new ValidationException(['Only a draft budget may be reviewed.']);
            $this->ledger->period((int)$row['period_id'],true);
            Input::confirm($input,'Confirm the budget review.');
            if ($approve) {
                if ((int)$row['prepared_by']===Auth::id()) throw new ValidationException(['A different person must approve the budget.']);
                if ($this->db->value("SELECT id FROM accounting_budget_versions WHERE period_id=? AND account_id=? AND status='approved' AND id>?",[$row['period_id'],$row['account_id'],$id])) {
                    throw new ValidationException(['A newer approved revision already exists.']);
                }
                $this->db->update('accounting_budget_versions',$id,[
                    'status'=>'approved','approved_by'=>Auth::id(),'approved_at'=>now()
                ]);
            } else {
                if ((int)$row['prepared_by']!==Auth::id()&&!Auth::can('accounting.post')) {
                    throw new ValidationException(['Only the preparer or reviewer can void this budget.']);
                }
                $this->db->update('accounting_budget_versions',$id,['status'=>'void']);
            }
            Audit::log($approve?'approve':'void','accounting_budget_versions',$id,['status']);
        });
    }

    public function budgetReport(int $periodId): array
    {
        $this->ledger->requireReady();
        $period=$this->ledger->period($periodId);
        $rows=$this->db->all(
            "SELECT a.id,a.code,a.name,a.section,
              (SELECT b.amount_minor FROM accounting_budget_versions b
                WHERE b.period_id=? AND b.account_id=a.id AND b.status='approved'
                ORDER BY b.id DESC LIMIT 1) AS budget_minor,
              COALESCE((SELECT SUM(l.debit_minor-l.credit_minor)
                 FROM accounting_journal_lines l JOIN accounting_journals j ON j.id=l.journal_id
                 WHERE l.account_id=a.id AND j.status='posted' AND j.period_id=?),0) AS actual_net
             FROM accounting_accounts a ORDER BY a.code",[$periodId,$periodId]
        );
        $out=[];
        foreach ($rows as $row) {
            if (!Input::isPerformance($row['section'])) continue;
            $actual=Input::normalBalance($row['section'],(int)$row['actual_net']);
            $budget=$row['budget_minor']===null?null:(int)$row['budget_minor'];
            if ($budget===null&&$actual===0) continue;
            $variance=$budget===null?null:(Input::isIncome($row['section'])?$actual-$budget:$budget-$actual);
            $out[]=[...$row,'actual'=>$actual,'budget'=>$budget,'variance'=>$variance];
        }
        return compact('period','out');
    }

    private function prior(string $table,string $key): ?int
    {
        // Table names are private hard-coded callers, not request parameters.
        $row=$this->db->one('SELECT id,prepared_by FROM '.$table.' WHERE request_key=?',[$key]);
        if (!$row) return null;
        if ((int)$row['prepared_by']!==Auth::id()) throw new ValidationException(['This request token belongs to another preparer.']);
        return (int)$row['id'];
    }

    public function reconciliations(): array
    {
        $this->ledger->requireReady();
        return $this->db->all(
            'SELECT r.*,a.code,a.name AS account_name,u.name AS prepared_name,v.name AS approved_name
             FROM accounting_reconciliations r JOIN accounting_accounts a ON a.id=r.account_id
             JOIN users u ON u.id=r.prepared_by LEFT JOIN users v ON v.id=r.approved_by
             ORDER BY r.as_of DESC,r.id DESC'
        );
    }

    public function reconciliation(int $id): array
    {
        $this->ledger->requireReady();
        $row=$this->db->one(
            'SELECT r.*,a.code,a.name AS account_name,u.name AS prepared_name,v.name AS approved_name
             FROM accounting_reconciliations r JOIN accounting_accounts a ON a.id=r.account_id
             JOIN users u ON u.id=r.prepared_by LEFT JOIN users v ON v.id=r.approved_by
             WHERE r.id=?',[$id]
        );
        if (!$row) throw new ValidationException(['Reconciliation was not found.']);
        $items=$this->db->all('SELECT * FROM accounting_reconciliation_items WHERE reconciliation_id=? ORDER BY line_no',[$id]);
        $adjustments=array_sum(array_map(static fn($line)=>(int)$line['amount_minor'],$items));
        $adjusted=(int)$row['statement_minor']+$adjustments;
        $current=$this->ledger->balance((int)$row['account_id'],$row['as_of']);
        return $row+['items'=>$items,'adjustments'=>$adjustments,'adjusted_statement'=>$adjusted,
            'difference'=>$adjusted-(int)$row['book_minor'],'current_book'=>$current,
            'changed_since_preparation'=>$current!==(int)$row['book_minor']];
    }

    public function prepareReconciliation(array $input): int
    {
        return $this->ledger->write('accounting.prepare',function()use($input):int {
            $account=$this->ledger->account(Input::id($input['account_id']??null,'Cash account'));
            if ((int)$account['is_cash']!==1||(int)$account['active']!==1) {
                throw new ValidationException(['Choose an active cash or bank account.']);
            }
            $date=Input::postingDate($input['as_of']??null);
            $this->ledger->periodFor($date);
            $key=Validator::requestKey($input);
            if ($prior=$this->prior('accounting_reconciliations',$key)) return $prior;
            $statement=Input::amount($input['statement']??null,true);
            $reference=Input::text($input,'statement_reference',150);
            $note=Input::text($input,'note',4000);
            $raw=$input['items']??[];
            if (!is_array($raw)||count($raw)>30) throw new ValidationException(['Enter no more than 30 reconciliation items.']);
            $items=[];
            $seen=[];
            foreach ($raw as $line) {
                if (!is_array($line)) throw new ValidationException(['Invalid reconciliation item.']);
                $amount=$line['amount']??'';
                $kind=$line['kind']??'';
                $ref=Input::text($line,'reference',150,false);
                $description=Input::text($line,'description',250,false);
                if ($amount===''&&$kind===''&&$ref===null&&$description===null) continue;
                $kind=Input::choice($kind,['deposit_in_transit','outstanding_payment','bank_adjustment'],'reconciliation item type');
                $minor=Input::amount($amount,true);
                if ($minor===0||($kind==='deposit_in_transit'&&$minor<0)||($kind==='outstanding_payment'&&$minor>0)) {
                    throw new ValidationException(['Deposits in transit must be positive and outstanding payments negative.']);
                }
                if (!$ref||!$description) throw new ValidationException(['Each reconciliation item requires a reference and explanation.']);
                $refKey=strtolower($ref);
                if (isset($seen[$refKey])) throw new ValidationException(['Do not count the same reconciliation reference twice.']);
                $seen[$refKey]=true;
                $items[]=['kind'=>$kind,'amount_minor'=>$minor,'reference'=>$ref,'description'=>$description];
            }
            $book=$this->ledger->balance((int)$account['id'],$date);
            $id=$this->db->insert('accounting_reconciliations',[
                'account_id'=>(int)$account['id'],'as_of'=>$date,'statement_minor'=>$statement,'book_minor'=>$book,
                'statement_reference'=>$reference,'note'=>$note,'status'=>'draft','prepared_by'=>Auth::id(),
                'prepared_at'=>now(),'request_key'=>$key
            ]);
            foreach ($items as $i=>$item) {
                $this->db->insert('accounting_reconciliation_items',['reconciliation_id'=>$id,'line_no'=>$i+1,...$item]);
            }
            Audit::log('prepare','accounting_reconciliations',$id,['account_id','as_of','statement_minor','items']);
            return $id;
        });
    }

    public function reviewReconciliation(int $id,bool $approve,array $input): void
    {
        $this->ledger->write($approve?'accounting.post':'accounting.prepare',function()use($id,$approve,$input):void {
            $row=$this->reconciliation($id);
            if ($row['status']!=='draft') throw new ValidationException(['Only a draft reconciliation may be reviewed.']);
            Input::confirm($input,'Confirm the reconciliation review.');
            if ($approve) {
                if ((int)$row['prepared_by']===Auth::id()) throw new ValidationException(['A different person must approve the reconciliation.']);
                $this->ledger->periodFor($row['as_of']);
                if ($row['changed_since_preparation']) throw new ValidationException(['The book balance changed. Prepare a new reconciliation.']);
                if ($row['difference']!==0) throw new ValidationException(['Resolve the reconciliation difference before approval.']);
                $this->db->update('accounting_reconciliations',$id,['status'=>'approved','approved_by'=>Auth::id(),'approved_at'=>now()]);
            } else {
                if ((int)$row['prepared_by']!==Auth::id()&&!Auth::can('accounting.post')) throw new ValidationException(['Only the preparer or reviewer can void this reconciliation.']);
                $this->db->update('accounting_reconciliations',$id,['status'=>'void']);
            }
            Audit::log($approve?'approve':'void','accounting_reconciliations',$id,['status']);
        });
    }

    public function notes(): array
    {
        $this->ledger->requireReady();
        return $this->db->all(
            'SELECT n.*,p.label AS period_label,u.name AS prepared_name
             FROM accounting_notes n JOIN accounting_periods p ON p.id=n.period_id
             JOIN users u ON u.id=n.prepared_by ORDER BY p.starts_on DESC,n.id DESC'
        );
    }

    public function addNote(array $input): int
    {
        return $this->ledger->write('accounting.prepare',function()use($input):int {
            $period=$this->ledger->period(Input::id($input['period_id']??null,'Period'),true);
            $topic=Input::text($input,'topic',80);
            $body=Input::text($input,'body',12000);
            $key=Validator::requestKey($input);
            if ($prior=$this->prior('accounting_notes',$key)) return $prior;
            $id=$this->db->insert('accounting_notes',[
                'period_id'=>(int)$period['id'],'topic'=>$topic,'body'=>$body,
                'prepared_by'=>Auth::id(),'prepared_at'=>now(),'request_key'=>$key
            ]);
            Audit::log('append','accounting_notes',$id,['topic','body']);
            return $id;
        });
    }
}
