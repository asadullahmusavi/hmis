<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\{Auth,Audit,Database,AccountingInput as Input,Validator,ValidationException};

/**
 * Bridge between the existing hospital registers and the independent ledger.
 * No invoice, payment or expense is changed by posting. Accounting recognition
 * requires evidence and a second reviewer. The source ID is a real foreign key.
 */
final class AccountingSources
{
    private Database $db;

    public function __construct(private AccountingLedger $ledger)
    {
        $this->db=$ledger->database();
    }

    private const TYPES=[
        'invoice'=>['table'=>'invoices','foreign'=>'invoice_id','date'=>'created_at','amount'=>'total_minor','label'=>'Invoices'],
        'payment'=>['table'=>'payments','foreign'=>'payment_id','date'=>'created_at','amount'=>'amount_minor','label'=>'Patient receipts'],
        'expense'=>['table'=>'expenses','foreign'=>'expense_id','date'=>'spent_on','amount'=>'amount_minor','label'=>'Expense vouchers'],
    ];

    private function spec(string $type): array
    {
        if (!isset(self::TYPES[$type])) throw new ValidationException(['Unknown source document type.']);
        return self::TYPES[$type];
    }

    public static function labels(): array
    {
        return array_map(static fn($spec)=>$spec['label'],self::TYPES);
    }

    private function sourceCondition(string $type,string $alias='s'): string
    {
        return $alias.'.'.$this->spec($type)['amount'].'>0'.
            ($type==='invoice'?" AND ".$alias.".status<>'void'":'');
    }

    private function dateCondition(array $spec,string $start,string $end): array
    {
        if ($spec['date']==='created_at') {
            return ['s.created_at>=? AND s.created_at<?',[$start,date('Y-m-d',strtotime($end.' +1 day'))]];
        }
        return ['s.spent_on>=? AND s.spent_on<=?',[$start,$end]];
    }

    private function join(array $spec): string
    {
        return " LEFT JOIN accounting_journals j ON j.".$spec['foreign']."=s.id AND j.status<>'void'";
    }

    public function coverage(string $start,string $end): array
    {
        $this->ledger->requireReady();
        [$start,$end]=Input::range($start,$end);
        $out=[];
        foreach (self::TYPES as $type=>$spec) {
            [$date,$params]=$this->dateCondition($spec,$start,$end);
            $amount='s.'.$spec['amount'];
            $row=$this->db->one(
                "SELECT COUNT(*) AS document_count,
                    COALESCE(SUM($amount),0) AS source_minor,
                    SUM(CASE WHEN j.status='posted' THEN 1 ELSE 0 END) AS posted_count,
                    COALESCE(SUM(CASE WHEN j.status='posted' THEN $amount ELSE 0 END),0) AS posted_minor,
                    SUM(CASE WHEN j.status='draft' THEN 1 ELSE 0 END) AS draft_count
                 FROM ".$spec['table']." s".$this->join($spec).
                " WHERE ".$this->sourceCondition($type)." AND ".$date,$params
            );
            $mismatches=(int)$this->db->value(
                "SELECT COUNT(*) FROM ".$spec['table']." s".$this->join($spec).
                " WHERE ".$this->sourceCondition($type)." AND ".$date.
                " AND j.status='posted' AND
                (SELECT COALESCE(SUM(l.debit_minor),0) FROM accounting_journal_lines l WHERE l.journal_id=j.id)<>".$amount,
                $params
            );
            $row=array_map(static fn($value)=>(int)$value,$row??[]);
            $out[$type]=[
                'label'=>$spec['label'],...$row,
                'unposted_count'=>$row['document_count']-$row['posted_count'],
                'unposted_minor'=>$row['source_minor']-$row['posted_minor'],
                'mismatch_count'=>$mismatches,
            ];
        }
        return $out;
    }

    public function list(string $type,string $start,string $end,string $status,int $page): array
    {
        $this->ledger->requireReady();
        $spec=$this->spec($type);
        [$start,$end]=Input::range($start,$end);
        [$date,$params]=$this->dateCondition($spec,$start,$end);
        $from=" FROM ".$spec['table']." s".$this->join($spec).
            " WHERE ".$this->sourceCondition($type)." AND ".$date;
        if ($status==='unposted') $from.=" AND (j.status IS NULL OR j.status='draft')";
        elseif ($status==='posted') $from.=" AND j.status='posted'";
        elseif ($status!=='') throw new ValidationException(['Unknown source posting filter.']);
        $count=(int)$this->db->value("SELECT COUNT(*)".$from,$params);
        $page=min(max(1,$page),max(1,(int)ceil($count/25)));
        $label=match($type){'invoice'=>'s.number','payment'=>'s.receipt_number',default=>'s.description'};
        $rows=$this->db->all(
            "SELECT s.id,".$label." AS label,s.".$spec['date']." AS source_date,
             s.".$spec['amount']." AS amount_minor,j.id AS journal_id,j.number AS journal_number,j.status AS journal_status".
            $from." ORDER BY s.".$spec['date']." DESC,s.id DESC LIMIT 25 OFFSET ".(($page-1)*25),
            $params
        );
        return compact('rows','count','page');
    }

    public function document(string $type,int $id): array
    {
        $this->ledger->requireReady();
        $spec=$this->spec($type);
        $source=$this->db->one('SELECT s.* FROM '.$spec['table'].' s WHERE s.id=? AND '.$this->sourceCondition($type),[$id]);
        if (!$source) throw new ValidationException(['Source document is missing, void or has no monetary value.']);
        $source['type']=$type;
        $source['source_date']=substr($source[$spec['date']],0,10);
        $source['source_amount']=(int)$source[$spec['amount']];
        $source['source_label']=match($type){'invoice'=>$source['number'],'payment'=>$source['receipt_number'],default=>'EXP-'.$id};
        $source['journal']=$this->db->one(
            "SELECT id,number,status FROM accounting_journals WHERE ".$spec['foreign']."=? AND status<>'void'",[$id]
        );
        return $source;
    }

    public function prepare(string $type,int $id,array $input): int
    {
        return $this->ledger->write('accounting.prepare',function()use($type,$id,$input):int {
            $spec=$this->spec($type);
            $source=$this->document($type,$id);
            Input::confirm($input,'Confirm the source document and accounting treatment.');
            $evidence=Input::text($input,'evidence',4000);
            $key=Validator::requestKey($input);
            if ($prior=$this->ledger->duplicate($key,'source')) {
                $existing=$this->ledger->journal($prior);
                if ((int)$existing[$spec['foreign']]!==$id) throw new ValidationException(['The request token belongs to another source.']);
                return $prior;
            }
            if ($source['journal']) throw new ValidationException(['This source already has a draft or posted voucher.']);
            $date=Input::postingDate($source['source_date']);
            $lines=$this->makeLines($source,$input);
            $description=match($type){
                'invoice'=>'Patient invoice '.$source['source_label'],
                'payment'=>'Patient receipt '.$source['source_label'],
                default=>'Expense voucher '.$source['source_label']
            };
            return $this->ledger->insertDraft('source',$date,$description,$source['source_label'],$evidence,$key,$lines,[
                'source_key'=>$type.':'.$id,$spec['foreign']=>$id
            ]);
        });
    }

    private function line(string $code,int $debit,int $credit,?string $cashClass=null,?int $department=null,?string $memo=null): array
    {
        return [
            'account_id'=>(int)$this->ledger->accountCode($code)['id'],
            'department_id'=>$department,'memo'=>$memo,
            'debit_minor'=>$debit,'credit_minor'=>$credit,'cash_class'=>$cashClass
        ];
    }

    private function makeLines(array $source,array $input): array
    {
        $amount=$source['source_amount'];
        $type=$source['type'];
        if ($type==='invoice') {
            $treatment=Input::choice($input['treatment']??null,['earned','deferred'],'revenue treatment');
            $revenue='2200';
            if ($treatment==='earned') {
                $revenue=Input::choice($input['revenue_code']??null,['4000','4010','4020','4030','4040','4050','4060','4070'],'service revenue account');
            }
            return [
                $this->line('1100',$amount,0,null,null,'Patient receivables'),
                $this->line($revenue,0,$amount,null,null,$treatment==='earned'?'Reviewed earned revenue':'Deferred until services are delivered')
            ];
        }
        if ($type==='payment') {
            $this->assertInvoicePosted($source);
            $cashCode=match($source['method']){
                'cash'=>'1000','bank_transfer'=>'1010','mobile_money'=>'1020',
                default=>throw new ValidationException(['This payment method has no reviewed cash-account mapping.'])
            };
            return [$this->line($cashCode,$amount,0,'operating'),$this->line('1100',0,$amount)];
        }
        $account=$this->ledger->account(Input::id($input['expense_account_id']??null,'Expense account'));
        if (!Input::isExpense($account['section'])) throw new ValidationException(['Select an expense account.']);
        $settlement=Input::choice($input['settlement']??null,['cash','bank','accrued'],'expense settlement');
        $department=Input::optionalId($input['department_id']??null,'Department');
        $creditCode=match($settlement){'cash'=>'1000','bank'=>'1010',default=>'2010'};
        // Source expense category alone does not establish settlement or recognition.
        $cashClass=$settlement==='accrued'?null:Input::choice($input['cash_class']??null,['operating','investing','financing'],'cash classification');
        return [
            $this->line($account['code'],$amount,0,null,$department),
            $this->line($creditCode,0,$amount,$cashClass,null)
        ];
    }

    private function assertInvoicePosted(array $payment): void
    {
        $invoice=$this->db->one(
            "SELECT j.id,j.journal_date,s.total_minor,s.status
             FROM accounting_journals j JOIN invoices s ON s.id=j.invoice_id
             WHERE j.invoice_id=? AND j.status='posted' AND j.kind='source'",
            [(int)$payment['invoice_id']]
        );
        if (!$invoice||$invoice['status']==='void') {
            throw new ValidationException(['Review and post the related invoice before its receipt.']);
        }
        if ($payment['source_date']<$invoice['journal_date']) {
            throw new ValidationException(['Receipt date precedes its posted invoice. Review the source records.']);
        }
        $already=(int)$this->db->value(
            "SELECT COALESCE(SUM(p.amount_minor),0) FROM accounting_journals j
             JOIN payments p ON p.id=j.payment_id
             WHERE p.invoice_id=? AND j.status='posted' AND p.id<>?",
            [(int)$payment['invoice_id'],(int)$payment['id']]
        );
        if ($already+$payment['source_amount']>(int)$invoice['total_minor']) {
            throw new ValidationException(['Posted receipts would exceed the related invoice amount.']);
        }
    }

    public function verifyBeforePost(array $journal): void
    {
        $type=null;
        $id=0;
        foreach (self::TYPES as $key=>$spec) {
            if (!empty($journal[$spec['foreign']])) {
                if ($type!==null) throw new ValidationException(['Source voucher has conflicting links.']);
                $type=$key;$id=(int)$journal[$spec['foreign']];
            }
        }
        if (!$type||$journal['source_key']!==$type.':'.$id) {
            throw new ValidationException(['Source voucher link is invalid.']);
        }
        $source=$this->document($type,$id);
        if ($source['source_date']!==$journal['journal_date']) {
            throw new ValidationException(['Source date changed. Void the draft and review it again.']);
        }
        if ((int)($source['journal']['id']??0)!==(int)$journal['id']) {
            throw new ValidationException(['This document is linked to another voucher.']);
        }
        $lines=$journal['lines'];
        if (count($lines)!==2) throw new ValidationException(['Source vouchers must have exactly two mapped lines.']);
        [$debit,$credit]=$lines;
        $amount=$source['source_amount'];
        if ((int)$debit['debit_minor']!==$amount||(int)$credit['credit_minor']!==$amount
            ||(int)$debit['credit_minor']!==0||(int)$credit['debit_minor']!==0) {
            throw new ValidationException(['The source amount does not match the draft.']);
        }

        if ($type==='invoice') {
            if ($debit['code']!=='1100'||!in_array($credit['code'],['2200','4000','4010','4020','4030','4040','4050','4060','4070'],true)) {
                throw new ValidationException(['Invoice account mapping is invalid.']);
            }
        } elseif ($type==='payment') {
            $this->assertInvoicePosted($source);
            $expected=match($source['method']){'cash'=>'1000','bank_transfer'=>'1010','mobile_money'=>'1020',default=>''};
            if ($debit['code']!==$expected||$credit['code']!=='1100'||$debit['cash_class']!=='operating') {
                throw new ValidationException(['Receipt account mapping is invalid.']);
            }
        } elseif (!Input::isExpense($debit['section'])||!in_array($credit['code'],['1000','1010','2010'],true)) {
            throw new ValidationException(['Expense account mapping is invalid.']);
        }
    }

    /**
     * As-of operational receivables. The existing invoice schema has no due
     * date, so these are age-since-issue buckets, not overdue balances.
     * No patient name or medical information is included in the working paper.
     */
    public function receivables(string $asOf): array
    {
        $this->ledger->requireReady();
        $asOf=Input::date($asOf);
        $until=date('Y-m-d',strtotime($asOf.' +1 day'));
        $rows=$this->db->all(
            "SELECT i.id,i.number,i.created_at,i.total_minor,
               COALESCE((SELECT SUM(p.amount_minor) FROM payments p
                 WHERE p.invoice_id=i.id AND p.created_at<?),0) AS received_minor,
               COALESCE((SELECT SUM(p.amount_minor) FROM payments p
                 JOIN accounting_journals j ON j.payment_id=p.id AND j.status='posted'
                 WHERE p.invoice_id=i.id AND j.journal_date<=?),0) AS posted_received_minor,
               CASE WHEN EXISTS(SELECT 1 FROM accounting_journals j
                 WHERE j.invoice_id=i.id AND j.status='posted' AND j.journal_date<=?)
                 THEN i.total_minor ELSE 0 END AS posted_invoice_minor
             FROM invoices i WHERE i.created_at<? AND i.status<>'void' ORDER BY i.created_at,i.id",
            [$until,$asOf,$asOf,$until]
        );
        $buckets=['0–30 days'=>0,'31–60 days'=>0,'61–90 days'=>0,'Over 90 days'=>0];
        $total=$posted=0;
        $details=[];
        foreach ($rows as $row) {
            $balance=(int)$row['total_minor']-(int)$row['received_minor'];
            $postedBalance=(int)$row['posted_invoice_minor']-(int)$row['posted_received_minor'];
            $age=(int)(new \DateTimeImmutable(substr($row['created_at'],0,10)))->diff(new \DateTimeImmutable($asOf))->format('%a');
            $bucket=match(true){$age<=30=>'0–30 days',$age<=60=>'31–60 days',$age<=90=>'61–90 days',default=>'Over 90 days'};
            $buckets[$bucket]+=$balance;
            $total+=$balance;$posted+=$postedBalance;
            if ($balance!==0||$postedBalance!==0) {
                $details[]=['id'=>(int)$row['id'],'number'=>$row['number'],'date'=>substr($row['created_at'],0,10),
                    'age'=>$age,'bucket'=>$bucket,'balance'=>$balance,'posted_balance'=>$postedBalance];
            }
        }
        $account=$this->ledger->accountCode('1100');
        $gl=$this->ledger->balance((int)$account['id'],$asOf);
        return ['as_of'=>$asOf,'buckets'=>$buckets,'details'=>$details,'operational_total'=>$total,
            'linked_posted_total'=>$posted,'ledger_total'=>$gl,'ledger_difference'=>$gl-$total,
            'unlinked_or_adjustments'=>$gl-$posted];
    }
}
