<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\{Auth,Audit,Database,AccountingInput as Input,AccountingMigrator,Validator,ValidationException};

/**
 * Posted lines are the authoritative general ledger.
 * All writes serialize on a single finance settings row. This deliberately
 * favours correctness over throughput for the local, single-entity release.
 * Existing hospital tables are not changed by this service.
 */
final class AccountingLedger
{
    private Database $db;

    public function __construct()
    {
        $this->db=Database::get();
    }

    public function database(): Database
    {
        return $this->db;
    }

    public function requireReady(): void
    {
        Auth::require('accounting.view');
        if (!AccountingMigrator::ready()) {
            throw new ValidationException(['Finance is not installed. Apply the reviewed additive migration first.']);
        }
    }

    /** All finance mutation services must use this transaction boundary. */
    public function write(string $permission,callable $callback): mixed
    {
        $this->requireReady();
        Auth::require($permission);
        return $this->db->transaction(function() use($permission,$callback) {
            // First database read inside this transaction is a locking read.
            // Subsequent consistent reads see all earlier finance commits.
            $settings=$this->db->one('SELECT * FROM accounting_settings WHERE id=1'.$this->db->lock());
            if (!$settings||$settings['currency']!=='AFN') {
                throw new ValidationException(['Finance settings are missing or invalid.']);
            }
            Auth::require($permission);
            return $callback();
        });
    }

    public function accounts(bool $activeOnly=false): array
    {
        $this->requireReady();
        return $this->db->all('SELECT * FROM accounting_accounts'.($activeOnly?' WHERE active=1':'').' ORDER BY code');
    }

    public function periods(): array
    {
        $this->requireReady();
        return $this->db->all('SELECT * FROM accounting_periods ORDER BY starts_on DESC,id DESC');
    }

    public function account(int $id): array
    {
        $row=$this->db->one('SELECT * FROM accounting_accounts WHERE id=?',[$id]);
        if (!$row) throw new ValidationException(['Ledger account does not exist.']);
        return $row;
    }

    public function accountCode(string $code): array
    {
        $row=$this->db->one('SELECT * FROM accounting_accounts WHERE code=?',[$code]);
        if (!$row||(int)$row['active']!==1) {
            throw new ValidationException(['Required ledger account '.$code.' is not available.']);
        }
        return $row;
    }

    public function period(int $id,bool $open=false): array
    {
        $row=$this->db->one('SELECT * FROM accounting_periods WHERE id=?',[$id]);
        if (!$row) throw new ValidationException(['Accounting period was not found.']);
        if ($open&&$row['status']!=='open') throw new ValidationException(['The accounting period is closed.']);
        return $row;
    }

    public function periodFor(string $date): array
    {
        $row=$this->db->one('SELECT * FROM accounting_periods WHERE starts_on<=? AND ends_on>=?',[$date,$date]);
        if (!$row) throw new ValidationException(['Create an accounting period covering this posting date first.']);
        if ($row['status']!=='open') throw new ValidationException(['The accounting period is closed.']);
        return $row;
    }

    public function createAccount(array $input): int
    {
        return $this->write('accounting.admin',function()use($input):int {
            $code=Input::text($input,'code',12);
            if (!preg_match('/^[0-9]{4,12}$/',$code)) {
                throw new ValidationException(['Account codes must contain 4–12 digits.']);
            }
            $name=Input::text($input,'name',150);
            $section=Input::choice($input['section']??null,array_keys(Input::sectionLabels()),'account classification');
            $cash=($input['is_cash']??'')==='1'?1:0;
            if ($cash&&$section!=='asset_current') throw new ValidationException(['Cash accounts must be current assets.']);
            if ($this->db->value('SELECT id FROM accounting_accounts WHERE code=?',[$code])) {
                throw new ValidationException(['This account code already exists.']);
            }
            $id=$this->db->insert('accounting_accounts',[
                'code'=>$code,'name'=>$name,'section'=>$section,'is_cash'=>$cash,'active'=>1,'created_at'=>now()
            ]);
            Audit::log('create','accounting_accounts',$id,['code','name','section','is_cash']);
            return $id;
        });
    }

    public function createPeriod(array $input): int
    {
        return $this->write('accounting.admin',function()use($input):int {
            $label=Input::text($input,'label',40);
            [$start,$end]=Input::range($input['starts_on']??null,$input['ends_on']??null);
            if ($this->db->value('SELECT id FROM accounting_periods WHERE starts_on<=? AND ends_on>=?',[$end,$start])) {
                throw new ValidationException(['Accounting periods must not overlap.']);
            }
            if ($this->db->value('SELECT id FROM accounting_periods WHERE label=?',[$label])) {
                throw new ValidationException(['This period label already exists.']);
            }
            $id=$this->db->insert('accounting_periods',[
                'label'=>$label,'starts_on'=>$start,'ends_on'=>$end,'status'=>'open',
                'created_by'=>Auth::id(),'created_at'=>now()
            ]);
            Audit::log('create','accounting_periods',$id,['label','starts_on','ends_on']);
            return $id;
        });
    }

    public function closePeriod(int $id,array $input): void
    {
        $this->write('accounting.close',function()use($id,$input):void {
            $period=$this->period($id,true);
            Input::confirm($input,'Confirm the close checklist.');
            $note=Input::text($input,'close_note',4000);
            if ($period['ends_on']>=date('Y-m-d')) throw new ValidationException(['Close only a completed accounting period, after its last calendar day.']);
            if ($this->db->value("SELECT id FROM accounting_periods WHERE ends_on<? AND status='open'",[$period['starts_on']])) {
                throw new ValidationException(['Close earlier accounting periods first.']);
            }
            if ($this->db->value("SELECT id FROM accounting_journals WHERE period_id=? AND status='draft'",[$id])) {
                throw new ValidationException(['Resolve all draft journals in this period first.']);
            }
            if ($this->db->value("SELECT id FROM accounting_budget_versions WHERE period_id=? AND status='draft'",[$id])) {
                throw new ValidationException(['Resolve all draft budget revisions first.']);
            }
            $source=new AccountingSources($this);
            $summary=$source->coverage($period['starts_on'],$period['ends_on']);
            foreach ($summary as $row) {
                if ($row['unposted_count']>0||$row['mismatch_count']>0) {
                    throw new ValidationException(['Unposted or mismatched source documents remain in this period. Review and reconcile them before closing.']);
                }
            }
            if ($this->db->value("SELECT id FROM accounting_reconciliations WHERE as_of>=? AND as_of<=? AND status='draft'",[$period['starts_on'],$period['ends_on']])) {
                throw new ValidationException(['Resolve all draft reconciliation papers for this period first.']);
            }
            // Check each voucher, not just the net of two offsetting errors.
            $bad=$this->db->value(
                "SELECT j.id FROM accounting_journals j LEFT JOIN accounting_journal_lines l ON l.journal_id=j.id
                 WHERE j.period_id=? AND j.status='posted' GROUP BY j.id
                 HAVING COUNT(l.id)<2 OR COALESCE(SUM(l.debit_minor),0)<>COALESCE(SUM(l.credit_minor),0)
                    OR COALESCE(SUM(l.debit_minor),0)=0 LIMIT 1",[$id]
            );
            if ($bad) throw new ValidationException(['A posted voucher fails the individual balance check.']);
            $unbalanced=(int)$this->db->value(
                "SELECT COALESCE(SUM(l.debit_minor-l.credit_minor),0)
                 FROM accounting_journal_lines l JOIN accounting_journals j ON j.id=l.journal_id
                 WHERE j.period_id=? AND j.status='posted'",[$id]
            );
            if ($unbalanced!==0) throw new ValidationException(['The period ledger is not balanced.']);
            $this->db->update('accounting_periods',$id,[
                'status'=>'closed','closed_by'=>Auth::id(),'closed_at'=>now(),'close_note'=>$note
            ]);
            Audit::log('close','accounting_periods',$id,['status','closed_by','close_note']);
        });
    }

    public function journal(int $id): array
    {
        $this->requireReady();
        $row=$this->db->one(
            'SELECT j.*,p.label AS period_label,u.name AS prepared_name,
                v.name AS posted_name,w.name AS voided_name
             FROM accounting_journals j JOIN accounting_periods p ON p.id=j.period_id
             JOIN users u ON u.id=j.prepared_by
             LEFT JOIN users v ON v.id=j.posted_by LEFT JOIN users w ON w.id=j.voided_by
             WHERE j.id=?',[$id]
        );
        if (!$row) {
            http_response_code(404);
            throw new ValidationException(['Journal voucher was not found.']);
        }
        $row['lines']=$this->lines($id);
        $row['reversal']=$this->db->one("SELECT id,number,status FROM accounting_journals WHERE reversal_of=? AND status<>'void' ORDER BY id DESC LIMIT 1",[$id]);
        $row['payable_link']=match($row['kind']){
            'payable_bill'=>$this->db->one('SELECT id AS bill_id FROM accounting_supplier_bills WHERE journal_id=?',[$id]),
            'payable_payment'=>$this->db->one('SELECT bill_id FROM accounting_supplier_payments WHERE journal_id=?',[$id]),
            default=>null,
        };
        return $row;
    }

    public function lines(int $journalId): array
    {
        return $this->db->all(
            'SELECT l.*,a.code,a.name AS account_name,a.section,a.is_cash,a.active,
                d.name AS department_name
             FROM accounting_journal_lines l JOIN accounting_accounts a ON a.id=l.account_id
             LEFT JOIN departments d ON d.id=l.department_id
             WHERE l.journal_id=? ORDER BY l.line_no',[$journalId]
        );
    }

    public function listJournals(string $status,string $from,string $through,int $page): array
    {
        $this->requireReady();
        [$from,$through]=Input::range($from,$through);
        $where="j.journal_date>=? AND j.journal_date<=?";
        $params=[$from,$through];
        if ($status!=='') {
            $where.=" AND j.status=?";
            $params[]=Input::choice($status,['draft','posted','void'],'journal status');
        }
        $count=(int)$this->db->value("SELECT COUNT(*) FROM accounting_journals j WHERE ".$where,$params);
        $page=min(max(1,$page),max(1,(int)ceil($count/25)));
        $rows=$this->db->all(
            "SELECT j.*,u.name AS prepared_name,
             (SELECT COALESCE(SUM(l.debit_minor),0) FROM accounting_journal_lines l WHERE l.journal_id=j.id) AS amount
             FROM accounting_journals j JOIN users u ON u.id=j.prepared_by
             WHERE ".$where." ORDER BY j.journal_date DESC,j.id DESC LIMIT 25 OFFSET ".(($page-1)*25),
            $params
        );
        return compact('rows','count','page');
    }

    public function createManual(array $input): int
    {
        return $this->write('accounting.prepare',function()use($input):int {
            $kind=Input::choice($input['kind']??'manual',['manual','opening'],'journal kind');
            $date=Input::postingDate($input['journal_date']??null);
            $description=Input::text($input,'description',500);
            $reference=Input::text($input,'reference',150,false);
            $evidence=Input::text($input,'evidence',4000);
            $key=Validator::requestKey($input);
            if ($prior=$this->duplicate($key,$kind)) return $prior;

            $lines=$this->parseLines($input['lines']??null);
            if ($kind==='opening') $this->checkOpening($date);
            return $this->insertDraft(
                $kind,$date,$description,$reference,$evidence,$key,$lines,
                $kind==='opening'?['opening_key'=>'opening']: []
            );
        });
    }

    private function parseLines(mixed $raw): array
    {
        if (!is_array($raw)||count($raw)<2||count($raw)>50) {
            throw new ValidationException(['Enter between 2 and 50 journal lines.']);
        }
        $lines=[];
        foreach ($raw as $line) {
            if (!is_array($line)) throw new ValidationException(['Invalid journal line.']);
            $account=$line['account_id']??null;
            $debit=Input::amountOrZero($line['debit']??null);
            $credit=Input::amountOrZero($line['credit']??null);
            $department=Input::optionalId($line['department_id']??null,'Department');
            $memo=Input::text($line,'memo',250,false);
            $cashClass=$line['cash_class']??'';
            if (($account===null||$account==='')&&$debit===0&&$credit===0
                &&$department===null&&$memo===null&&$cashClass==='') continue;
            if (!is_string($cashClass)) throw new ValidationException(['Invalid cash-flow classification.']);
            $lines[]=[
                'account_id'=>Input::id($account,'Ledger account'),
                'department_id'=>$department,'memo'=>$memo,'debit_minor'=>$debit,
                'credit_minor'=>$credit,'cash_class'=>$cashClass===''?null:$cashClass
            ];
        }
        return $lines;
    }

    /** Internal API for the source and reversal services, within write(). */
    public function duplicate(string $key,string $kind): ?int
    {
        $existing=$this->db->one('SELECT id,kind,prepared_by FROM accounting_journals WHERE request_key=?',[$key]);
        if (!$existing) return null;
        if ((int)$existing['prepared_by']!==Auth::id()||$existing['kind']!==$kind) {
            throw new ValidationException(['This journal request token has already been used.']);
        }
        return (int)$existing['id'];
    }

    /** No account names or amounts supplied by a browser are trusted on post. */
    public function validateLines(array $lines,string $kind): int
    {
        if (count($lines)<2||count($lines)>50) throw new ValidationException(['A journal requires 2–50 nonempty lines.']);
        $debits=$credits=$cashNet=0;
        $cashCount=0;
        $transferCount=0;
        $accounts=[];
        foreach ($lines as $line) {
            $account=$this->account((int)$line['account_id']);
            if ((int)$account['active']!==1) throw new ValidationException(['Inactive ledger accounts cannot be posted.']);
            $accounts[(int)$account['id']]=true;
            $debit=(int)$line['debit_minor'];
            $credit=(int)$line['credit_minor'];
            if ($debit<0||$credit<0||$debit>Input::MAX_MINOR||$credit>Input::MAX_MINOR
                || ($debit>0)==($credit>0)) {
                throw new ValidationException(['Each line must contain exactly one positive debit or credit.']);
            }
            if (!empty($line['department_id'])&&!$this->db->value('SELECT id FROM departments WHERE id=?',[(int)$line['department_id']])) {
                throw new ValidationException(['A selected department does not exist.']);
            }
            if ($kind==='opening'&&Input::isPerformance($account['section'])) {
                throw new ValidationException(['Opening balances must use balance-sheet accounts only.']);
            }
            $class=$line['cash_class']??null;
            if ((int)$account['is_cash']===1) {
                $cashCount++;
                $cashNet+=$debit-$credit;
                if ($kind==='opening') {
                    if ($class!=='opening') throw new ValidationException(['Opening cash lines require the Opening classification.']);
                } else {
                    Input::choice($class,['operating','investing','financing','transfer'],'cash-flow classification');
                }
                if ($class==='transfer') $transferCount++;
            } elseif ($class!==null&&$class!=='') {
                throw new ValidationException(['Only cash and cash-equivalent accounts can have a cash-flow classification.']);
            }
            $debits+=$debit;
            $credits+=$credit;
        }
        if (count($accounts)<2) throw new ValidationException(['Use at least two different ledger accounts.']);
        if ($debits<=0||$debits!==$credits) {
            throw new ValidationException(['Total debits must equal total credits, and the journal must be nonzero.']);
        }
        if ($transferCount>0&&($transferCount!==count($lines)||$cashCount!==count($lines)||$cashNet!==0)) {
            throw new ValidationException(['A cash transfer must contain cash accounts only, with zero net cash movement.']);
        }
        if ($kind!=='opening'&&$cashCount===count($lines)&&$transferCount!==$cashCount) {
            throw new ValidationException(['Cash-only journals must be classified as internal cash transfers.']);
        }
        // Reconcile direct cash-flow classes to the actual cash-line totals.
        return $debits;
    }

    public function checkOpening(string $date,?int $existingId=null): void
    {
        $first=$this->db->value('SELECT MIN(starts_on) FROM accounting_periods');
        if (!$first||$date!==$first) {
            throw new ValidationException(['The opening balance date must be the first day of the earliest configured period.']);
        }
        if ($this->db->value("SELECT id FROM accounting_journals WHERE opening_key='opening' AND id<>?",[$existingId??0])) {
            throw new ValidationException(['An opening balance voucher already exists.']);
        }
        if ($this->db->value("SELECT id FROM accounting_journals WHERE status='posted' AND id<>?",[$existingId??0])) {
            throw new ValidationException(['Opening balances must be posted before other journals.']);
        }
    }

    /** Called only inside the serialized finance transaction. */
    public function insertDraft(
        string $kind,string $date,string $description,?string $reference,string $evidence,
        string $requestKey,array $lines,array $link=[]
    ): int {
        $period=$this->periodFor($date);
        $this->validateLines($lines,$kind);
        // Only these internally constructed fields may extend the header.
        $allowed=array_intersect_key($link,array_flip([
            'source_key','invoice_id','payment_id','expense_id','reversal_of','reversal_key','opening_key'
        ]));
        $id=$this->db->insert('accounting_journals',[
            'number'=>'JV-'.str_replace('-','',$date).'-'.strtoupper(bin2hex(random_bytes(8))),
            'period_id'=>(int)$period['id'],'journal_date'=>$date,'kind'=>$kind,'status'=>'draft',
            'description'=>$description,'reference'=>$reference,'evidence'=>$evidence,
            'request_key'=>$requestKey,'prepared_by'=>Auth::id(),'prepared_at'=>now(),...$allowed
        ]);
        foreach (array_values($lines) as $i=>$line) {
            $this->db->insert('accounting_journal_lines',[
                'journal_id'=>$id,'line_no'=>$i+1,'account_id'=>(int)$line['account_id'],
                'department_id'=>$line['department_id']??null,'memo'=>$line['memo']??null,
                'debit_minor'=>(int)$line['debit_minor'],'credit_minor'=>(int)$line['credit_minor'],
                'cash_class'=>$line['cash_class']??null
            ]);
        }
        Audit::log('prepare','accounting_journals',$id,['journal_date','kind','lines','evidence']);
        return $id;
    }

    public function post(int $id,array $input): void
    {
        $this->write('accounting.post',function()use($id,$input):void {
            $journal=$this->journal($id);
            if ($journal['status']!=='draft') throw new ValidationException(['Only a draft journal can be posted.']);
            if ((int)$journal['prepared_by']===Auth::id()) {
                throw new ValidationException(['A different authorized person must review and post this voucher.']);
            }
            Input::confirm($input,'Confirm the journal and supporting evidence before posting.');
            $review=Input::text($input,'review_note',4000);
            $date=Input::postingDate($journal['journal_date']);
            $period=$this->period((int)$journal['period_id'],true);
            if ($date<$period['starts_on']||$date>$period['ends_on']) {
                throw new ValidationException(['Journal date does not belong to its accounting period.']);
            }
            if ($journal['kind']==='opening') {
                $this->checkOpening($date,$id);
            } elseif ($this->db->value("SELECT id FROM accounting_journals WHERE opening_key='opening' AND status='draft'")) {
                throw new ValidationException(['Post or void the opening balance voucher first.']);
            }
            $this->validateLines($journal['lines'],$journal['kind']);
            if ($journal['kind']==='source') {
                (new AccountingSources($this))->verifyBeforePost($journal);
            }
            if ($journal['kind']==='reversal') $this->verifyReversal($journal);
            if (in_array($journal['kind'],['payable_bill','payable_payment'],true)) {
                (new AccountingPayables($this))->verifyBeforePost($journal);
            }
            $this->db->update('accounting_journals',$id,[
                'status'=>'posted','posted_by'=>Auth::id(),'posted_at'=>now(),'review_note'=>$review
            ]);
            Audit::log('post','accounting_journals',$id,['status','posted_by','review_note']);
        });
    }

    public function void(int $id,array $input): void
    {
        $this->write('accounting.prepare',function()use($id,$input):void {
            $journal=$this->journal($id);
            if ($journal['status']!=='draft') throw new ValidationException(['Posted journals cannot be voided or deleted.']);
            if ((int)$journal['prepared_by']!==Auth::id()&&!Auth::can('accounting.post')) {
                throw new ValidationException(['Only the preparer or a finance reviewer may void this draft.']);
            }
            $note=Input::text($input,'review_note',4000);
            Input::confirm($input,'Confirm that this unposted draft should be voided.');
            $this->period((int)$journal['period_id'],true);
            // Source/reversal metadata remains, but another reviewed draft can
            // now be created for that source or reversal.
            $this->db->update('accounting_journals',$id,[
                'status'=>'void','voided_by'=>Auth::id(),'voided_at'=>now(),'review_note'=>$note,
                'source_key'=>null,'opening_key'=>null,'reversal_key'=>null
            ]);
            if ($journal['kind']==='payable_bill') {
                (new AccountingPayables($this))->releaseVoidedBill($id);
            }
            Audit::log('void','accounting_journals',$id,['status','review_note']);
        });
    }

    public function reverse(int $id,array $input): int
    {
        return $this->write('accounting.prepare',function()use($id,$input):int {
            $original=$this->journal($id);
            if ($original['status']!=='posted'||$original['kind']!=='manual') {
                throw new ValidationException(['Only a posted manual adjustment can be reversed here. Source corrections require a coordinated subledger review.']);
            }
            $date=Input::postingDate($input['journal_date']??null);
            if ($date<$original['journal_date']) throw new ValidationException(['A reversal cannot precede the original posting.']);
            $reason=Input::text($input,'evidence',4000);
            $key=Validator::requestKey($input);
            if ($prior=$this->duplicate($key,'reversal')) return $prior;
            if ($this->db->value("SELECT id FROM accounting_journals WHERE reversal_key=?",['journal:'.$id])) {
                throw new ValidationException(['This voucher already has a reversal draft or posting.']);
            }
            $lines=$this->reversalLines($original['lines']);
            return $this->insertDraft('reversal',$date,'Reversal of '.$original['number'],$original['number'],$reason,$key,$lines,[
                'reversal_of'=>$id,'reversal_key'=>'journal:'.$id
            ]);
        });
    }

    private function reversalLines(array $lines): array
    {
        return array_map(static fn($line)=>[
            'account_id'=>(int)$line['account_id'],'department_id'=>$line['department_id'],
            'memo'=>$line['memo'],'debit_minor'=>(int)$line['credit_minor'],
            'credit_minor'=>(int)$line['debit_minor'],'cash_class'=>$line['cash_class']
        ],$lines);
    }

    private function verifyReversal(array $journal): void
    {
        $original=$this->journal((int)$journal['reversal_of']);
        if ($original['status']!=='posted'||$original['kind']!=='manual'
            ||$journal['journal_date']<$original['journal_date']) {
            throw new ValidationException(['The original voucher is not eligible for reversal.']);
        }
        $normal=static fn($line)=>[
            (int)$line['account_id'],(int)($line['department_id']??0),(int)$line['debit_minor'],
            (int)$line['credit_minor'],$line['cash_class']
        ];
        if (array_map($normal,$journal['lines'])!==array_map($normal,$this->reversalLines($original['lines']))) {
            throw new ValidationException(['Reversal lines do not exactly offset the original voucher.']);
        }
    }

    public function balance(int $accountId,string $through): int
    {
        $this->requireReady();
        Input::date($through);
        $this->account($accountId);
        return (int)$this->db->value(
            "SELECT COALESCE(SUM(l.debit_minor-l.credit_minor),0)
             FROM accounting_journal_lines l JOIN accounting_journals j ON j.id=l.journal_id
             WHERE l.account_id=? AND j.status='posted' AND j.journal_date<=?",
            [$accountId,$through]
        );
    }
}
