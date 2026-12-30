<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\{Auth,Audit,Database,AccountingInput as Input,Validator,ValidationException};

/**
 * A supplier subledger derived from posted AP journal lines.
 *
 * No cached bill amount, paid amount or balance is maintained. Every vendor
 * document and payment has a real journal FK; a settlement also has a bill FK.
 * Purchase orders and physical receipts remain separate operational events.
 */
final class AccountingPayables
{
    private Database $db;

    public function __construct(private AccountingLedger $ledger)
    {
        $this->db=$ledger->database();
    }

    public static function allocationAllowed(array $account): bool
    {
        if ((int)$account['active']!==1||(int)$account['is_cash']===1) return false;
        // Do not use the patient receivables or valuation allowance codes as
        // supplier-bill debit destinations.
        if (in_array($account['code'],['1100','1110','1120','1130','1220','1590','1690'],true)) return false;
        return str_starts_with($account['section'],'asset_')||Input::isExpense($account['section']);
    }

    public function suppliers(): array
    {
        $this->ledger->requireReady();
        return $this->db->all('SELECT id,name,status FROM suppliers ORDER BY name,id');
    }

    private function allocationLines(mixed $raw): array
    {
        if (!is_array($raw)||!$raw||count($raw)>49) {
            throw new ValidationException(['Enter between one and 49 supplier-bill allocations.']);
        }
        $lines=[];
        foreach ($raw as $line) {
            if (!is_array($line)) throw new ValidationException(['Invalid supplier-bill allocation.']);
            $accountId=$line['account_id']??'';
            $amount=$line['amount']??'';
            $dept=Input::optionalId($line['department_id']??null,'Department');
            $memo=Input::text($line,'memo',250,false);
            if (($accountId===''||$accountId===null)&&($amount===''||$amount===null)&&$dept===null&&$memo===null) continue;
            $account=$this->ledger->account(Input::id($accountId,'Allocation account'));
            if (!self::allocationAllowed($account)) {
                throw new ValidationException(['Choose an eligible active expense, inventory or non-current asset account.']);
            }
            $minor=Input::amount($amount);
            if ($minor<=0) throw new ValidationException(['Every supplier-bill allocation must be positive.']);
            $lines[]=[
                'account_id'=>(int)$account['id'],'department_id'=>$dept,'memo'=>$memo,
                'debit_minor'=>$minor,'credit_minor'=>0,'cash_class'=>null
            ];
        }
        if (!$lines) throw new ValidationException(['Enter at least one supplier-bill allocation.']);
        return $lines;
    }

    public function prepareBill(array $input): int
    {
        return $this->ledger->write('accounting.prepare',function()use($input):int {
            $key=Validator::requestKey($input);
            if ($prior=$this->ledger->duplicate($key,'payable_bill')) {
                $bill=$this->db->value('SELECT id FROM accounting_supplier_bills WHERE journal_id=?',[$prior]);
                if (!$bill) throw new ValidationException(['The prior supplier-bill draft is missing.']);
                return (int)$bill;
            }
            $supplierId=Input::id($input['supplier_id']??null,'Supplier');
            $supplier=$this->db->one('SELECT id,name,status FROM suppliers WHERE id=?',[$supplierId]);
            if (!$supplier||$supplier['status']!=='active') throw new ValidationException(['Choose an active supplier.']);
            $number=Input::text($input,'document_number',150);
            $date=Input::postingDate($input['journal_date']??null);
            $due=Input::date($input['due_date']??null);
            if ($due<$date) throw new ValidationException(['The due date cannot precede the bill date.']);
            $description=Input::text($input,'description',500);
            $evidence=Input::text($input,'evidence',4000);
            Input::confirm($input,'Confirm the supplier invoice and that the underlying goods or services have been reviewed.');
            // This is a duplicate-control key, not a synthetic invoice number.
            $referenceKey=hash('sha256',$supplierId.'|'.strtolower(trim($number)));
            if ($this->db->value('SELECT id FROM accounting_supplier_bills WHERE reference_key=?',[$referenceKey])) {
                throw new ValidationException(['A non-void supplier bill already uses this supplier reference.']);
            }
            $lines=$this->allocationLines($input['allocations']??null);
            $total=array_sum(array_column($lines,'debit_minor'));
            if ($total>Input::MAX_MINOR) throw new ValidationException(['Supplier bill total exceeds the supported amount.']);
            $lines[]=[
                'account_id'=>(int)$this->ledger->accountCode('2000')['id'],
                'department_id'=>null,'memo'=>'Supplier payable control',
                'debit_minor'=>0,'credit_minor'=>$total,'cash_class'=>null
            ];
            $journalId=$this->ledger->insertDraft('payable_bill',$date,$description,$number,$evidence,$key,$lines);
            $billId=$this->db->insert('accounting_supplier_bills',[
                'supplier_id'=>$supplierId,'journal_id'=>$journalId,'document_number'=>$number,
                'due_date'=>$due,'reference_key'=>$referenceKey
            ]);
            Audit::log('prepare','accounting_supplier_bills',$billId,['supplier_id','journal_id','document_number','due_date']);
            return $billId;
        });
    }

    private function amountForJournal(int $journalId,bool $payment=false): int
    {
        $column=$payment?'debit_minor':'credit_minor';
        return (int)$this->db->value(
            'SELECT COALESCE(SUM(l.'.$column.'),0) FROM accounting_journal_lines l
             JOIN accounting_accounts a ON a.id=l.account_id
             WHERE l.journal_id=? AND a.code=?',[$journalId,'2000']
        );
    }

    private function settled(int $billId,string $asOf,?int $excludeJournal=null): int
    {
        return (int)$this->db->value(
            "SELECT COALESCE(SUM(l.debit_minor),0)
             FROM accounting_supplier_payments p JOIN accounting_journals j ON j.id=p.journal_id
             JOIN accounting_journal_lines l ON l.journal_id=j.id JOIN accounting_accounts a ON a.id=l.account_id
             WHERE p.bill_id=? AND j.status='posted' AND j.journal_date<=? AND j.id<>? AND a.code='2000'",
            [$billId,$asOf,$excludeJournal??0]
        );
    }

    private function totalSettled(int $billId,?int $excludeJournal=null): int
    {
        // Posting validation includes all posted settlements, even when
        // the new voucher is dated earlier than a later posted payment.
        return $this->settled($billId,'2199-12-31',$excludeJournal);
    }

    private function header(int $billId): array
    {
        $bill=$this->db->one(
            'SELECT b.*,s.name AS supplier_name,j.number AS voucher_number,
             j.journal_date AS bill_date,j.status,j.description,j.prepared_at,
             j.prepared_by,j.posted_by
             FROM accounting_supplier_bills b JOIN suppliers s ON s.id=b.supplier_id
             JOIN accounting_journals j ON j.id=b.journal_id WHERE b.id=?',[$billId]
        );
        if (!$bill) {
            http_response_code(404);
            throw new ValidationException(['Supplier bill was not found.']);
        }
        return $bill;
    }

    public function preparePayment(int $billId,array $input): int
    {
        return $this->ledger->write('accounting.prepare',function()use($billId,$input):int {
            $key=Validator::requestKey($input);
            if ($prior=$this->ledger->duplicate($key,'payable_payment')) {
                $link=$this->db->one('SELECT bill_id FROM accounting_supplier_payments WHERE journal_id=?',[$prior]);
                if (!$link||(int)$link['bill_id']!==$billId) throw new ValidationException(['Request token belongs to another supplier bill.']);
                return $prior;
            }
            $bill=$this->header($billId);
            if ($bill['status']!=='posted') throw new ValidationException(['Post the supplier bill before preparing its payment.']);
            $date=Input::postingDate($input['journal_date']??null);
            if ($date<$bill['bill_date']) throw new ValidationException(['The payment cannot precede the supplier bill.']);
            $amount=Input::amount($input['amount']??null);
            $reference=Input::text($input,'reference',150);
            $evidence=Input::text($input,'evidence',4000);
            Input::confirm($input,'Confirm the payment evidence and supplier allocation.');
            $cash=$this->ledger->account(Input::id($input['cash_account_id']??null,'Cash account'));
            if ((int)$cash['is_cash']!==1||(int)$cash['active']!==1) throw new ValidationException(['Choose an active cash or bank account.']);
            $class=Input::choice($input['cash_class']??null,['operating','investing','financing'],'cash-flow classification');
            $outstanding=$this->amountForJournal((int)$bill['journal_id'])-$this->totalSettled($billId);
            if ($amount<=0||$amount>$outstanding) throw new ValidationException(['The payment must be positive and cannot exceed the posted bill balance.']);
            $lines=[
                ['account_id'=>(int)$this->ledger->accountCode('2000')['id'],'debit_minor'=>$amount,'credit_minor'=>0,
                    'memo'=>'Allocated supplier settlement','cash_class'=>null,'department_id'=>null],
                ['account_id'=>(int)$cash['id'],'debit_minor'=>0,'credit_minor'=>$amount,
                    'memo'=>'External payment','cash_class'=>$class,'department_id'=>null]
            ];
            $journalId=$this->ledger->insertDraft(
                'payable_payment',$date,'Supplier payment · '.$bill['document_number'],$reference,$evidence,$key,$lines
            );
            $paymentId=$this->db->insert('accounting_supplier_payments',[
                'bill_id'=>$billId,'journal_id'=>$journalId,'external_reference'=>$reference
            ]);
            Audit::log('prepare','accounting_supplier_payments',$paymentId,['bill_id','journal_id','external_reference']);
            return $journalId;
        });
    }

    /** Called under the same serialized ledger transaction as final posting. */
    public function verifyBeforePost(array $journal): void
    {
        $id=(int)$journal['id'];
        $lines=$journal['lines'];
        if ($journal['kind']==='payable_bill') {
            $bill=$this->db->one('SELECT b.*,s.status AS supplier_status FROM accounting_supplier_bills b JOIN suppliers s ON s.id=b.supplier_id WHERE b.journal_id=?',[$id]);
            if (!$bill||!$bill['reference_key']||$bill['due_date']<$journal['journal_date']) {
                throw new ValidationException(['Supplier-bill link or due date is invalid.']);
            }
            if ($bill['supplier_status']!=='active') throw new ValidationException(['Review the inactive supplier before posting.']);
            $creditCount=0;
            foreach ($lines as $line) {
                if ((int)$line['credit_minor']>0) {
                    $creditCount++;
                    if ($line['code']!=='2000') throw new ValidationException(['A supplier bill must credit the supplier control account.']);
                } elseif (!self::allocationAllowed([
                    'code'=>$line['code'],'section'=>$line['section'],'is_cash'=>$line['is_cash'],'active'=>$line['active']
                ])) {
                    throw new ValidationException(['Supplier-bill allocation has an invalid account.']);
                }
            }
            if ($creditCount!==1) throw new ValidationException(['A supplier bill requires one payable control credit.']);
            return;
        }

        $payment=$this->db->one('SELECT * FROM accounting_supplier_payments WHERE journal_id=?',[$id]);
        if (!$payment||count($lines)!==2) throw new ValidationException(['Supplier-payment link is invalid.']);
        $bill=$this->header((int)$payment['bill_id']);
        if ($bill['status']!=='posted'||$journal['journal_date']<$bill['bill_date']) {
            throw new ValidationException(['The allocated supplier bill must already be posted.']);
        }
        [$debit,$credit]=$lines;
        $amount=(int)$debit['debit_minor'];
        if ($debit['code']!=='2000'||(int)$credit['is_cash']!==1
            ||(int)$credit['credit_minor']!==$amount||$amount<=0
            ||!in_array($credit['cash_class'],['operating','investing','financing'],true)) {
            throw new ValidationException(['Supplier-payment account mapping is invalid.']);
        }
        $outstanding=$this->amountForJournal((int)$bill['journal_id'])-$this->totalSettled((int)$bill['id'],$id);
        if ($amount>$outstanding) {
            throw new ValidationException(['Another posted payment has reduced the supplier balance. Void this draft and review the remaining amount.']);
        }
    }

    /** A void draft retains its bill ID and reference, but releases deduplication. */
    public function releaseVoidedBill(int $journalId): void
    {
        $this->db->execute('UPDATE accounting_supplier_bills SET reference_key=NULL WHERE journal_id=?',[$journalId]);
    }

    public function bill(int $id): array
    {
        $this->ledger->requireReady();
        $bill=$this->header($id);
        $amount=$this->amountForJournal((int)$bill['journal_id']);
        $paid=$this->totalSettled($id);
        $payments=$this->db->all(
            'SELECT p.id,p.journal_id,p.external_reference,j.number,j.journal_date,j.status,
                (SELECT COALESCE(SUM(l.debit_minor),0) FROM accounting_journal_lines l JOIN accounting_accounts a ON a.id=l.account_id
                 WHERE l.journal_id=j.id AND a.code=?) AS amount_minor
             FROM accounting_supplier_payments p JOIN accounting_journals j ON j.id=p.journal_id
             WHERE p.bill_id=? ORDER BY j.journal_date,j.id',['2000',$id]
        );
        return $bill+[
            'amount'=>$amount,'paid'=>$paid,'balance'=>$amount-$paid,'payments'=>$payments,
            'lines'=>$this->ledger->lines((int)$bill['journal_id'])
        ];
    }

    public function list(string $start,string $end,string $status,int $page): array
    {
        $this->ledger->requireReady();
        [$start,$end]=Input::range($start,$end);
        $params=[$start,$end];
        $where=' FROM accounting_supplier_bills b JOIN suppliers s ON s.id=b.supplier_id JOIN accounting_journals j ON j.id=b.journal_id WHERE j.journal_date>=? AND j.journal_date<=?';
        if ($status!=='') {
            $where.=' AND j.status=?';
            $params[]=Input::choice($status,['draft','posted','void'],'bill status');
        }
        $count=(int)$this->db->value('SELECT COUNT(*)'.$where,$params);
        $page=min(max(1,$page),max(1,(int)ceil($count/25)));
        $rows=$this->db->all('SELECT b.id,b.document_number,b.due_date,b.journal_id,s.name AS supplier_name,j.journal_date,j.status'.$where.
            ' ORDER BY j.journal_date DESC,j.id DESC LIMIT 25 OFFSET '.(($page-1)*25),$params);
        foreach ($rows as &$row) {
            $row['amount']=$this->amountForJournal((int)$row['journal_id']);
            $row['paid']=$this->totalSettled((int)$row['id']);
            $row['balance']=$row['amount']-$row['paid'];
        }
        unset($row);
        return compact('rows','count','page');
    }

    public function ageing(string $asOf): array
    {
        $this->ledger->requireReady();
        $asOf=Input::date($asOf);
        $rows=$this->db->all(
            "SELECT b.id,b.journal_id,b.document_number,b.due_date,s.name AS supplier_name,j.journal_date AS bill_date
             FROM accounting_supplier_bills b JOIN suppliers s ON s.id=b.supplier_id
             JOIN accounting_journals j ON j.id=b.journal_id
             WHERE j.status='posted' AND j.journal_date<=? ORDER BY b.due_date,b.id",[$asOf]
        );
        $buckets=['Not due'=>0,'1–30 days overdue'=>0,'31–60 days overdue'=>0,'61–90 days overdue'=>0,'Over 90 days overdue'=>0];
        $details=[];$total=0;
        foreach ($rows as $row) {
            $amount=$this->amountForJournal((int)$row['journal_id']);
            $paid=$this->settled((int)$row['id'],$asOf);
            $balance=$amount-$paid;
            if ($balance===0) continue;
            $days=$row['due_date']>=$asOf?0:(int)(new \DateTimeImmutable($row['due_date']))->diff(new \DateTimeImmutable($asOf))->format('%a');
            $bucket=match(true){$days===0=>'Not due',$days<=30=>'1–30 days overdue',$days<=60=>'31–60 days overdue',$days<=90=>'61–90 days overdue',default=>'Over 90 days overdue'};
            $buckets[$bucket]+=$balance;
            $total+=$balance;
            $details[]=$row+compact('amount','paid','balance','bucket');
        }
        $gl=-$this->ledger->balance((int)$this->ledger->accountCode('2000')['id'],$asOf);
        return ['as_of'=>$asOf,'buckets'=>$buckets,'details'=>$details,'subledger_total'=>$total,
            'ledger_total'=>$gl,'difference'=>$gl-$total];
    }
}
