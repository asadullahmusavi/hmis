<?php
declare(strict_types=1);
namespace App\Services;
use App\Support\{Auth,Audit,Database,FinanceMigration,Validator,ValidationException};
final class FinanceLedger {
    private Database $db;
    public function __construct(){ $this->db=Database::get(); if(\App\Support\AccountingMigrator::ready()) throw new ValidationException(['Reviewed accounting is active. Legacy ledger access is disabled.']); if(!FinanceMigration::ready()) throw new ValidationException(['Finance schema is not installed. Run the approved finance upgrade script.']); }
    // All journal and period mutations serialize on the migration row.
    // This also prevents posting during a period close.
    private function lock():void{
        $this->db->one('SELECT version FROM schema_migrations WHERE version=?'.$this->db->lock(),[FinanceMigration::VERSION]);
    }
    private function openPeriod(string $date):void{
        Validator::date($date);
        if($this->db->value('SELECT closed_at FROM finance_periods WHERE period_key=?',[substr($date,0,7)]))throw new ValidationException(['Accounting period is closed.']);
    }
    public function accounts():array{return $this->db->all('SELECT * FROM finance_accounts ORDER BY code');}
    private function account(string $code):array{
        $a=$this->db->one('SELECT * FROM finance_accounts WHERE code=? AND active=1',[$code]);
        if(!$a)throw new ValidationException(['Select an active ledger account.']);
        return $a;
    }
    private function validateLines(array $lines,bool $manual):array{
        if(count($lines)<2||count($lines)>100)throw new ValidationException(['A journal needs 2–100 lines.']);
        $out=[];$dr=0;$cr=0;
        foreach($lines as $line){
            if(!is_array($line))throw new ValidationException(['Invalid journal line.']);
            $a=$this->account(Validator::text($line,'account',20));
            if($manual&&(int)$a['control_account'])throw new ValidationException(['Control accounts require a source transaction.']);
            $d=$line['debit_minor']??null;$c=$line['credit_minor']??null;
            if(!is_int($d)||!is_int($c)||min($d,$c)<0||max($d,$c)>99999999999||($d>0)==($c>0))throw new ValidationException(['Each line must have exactly one positive debit or credit.']);
            $dr+=$d;$cr+=$c;
            $out[]=['account_id'=>(int)$a['id'],'description'=>Validator::text($line,'description',500,false)??'','debit_minor'=>$d,'credit_minor'=>$c];
        }
        if($dr!==$cr)throw new ValidationException(['Journal debits and credits must balance.']);
        return $out;
    }
    private function insert(string $date,string $memo,string $type,?int $source,string $key,array $lines,string $flow,bool $posted,?int $reversal=null):int{
        $this->openPeriod($date);
        $existing=$this->db->one('SELECT id,created_by,source_type FROM finance_journals WHERE source_key=?',[$key]);
        if($existing){if($type==='manual'&&(int)$existing['created_by']!==Auth::id())throw new ValidationException(['Invalid journal request.']);return (int)$existing['id'];}
        $rows=$this->validateLines($lines,$type==='manual');
        if(!in_array($flow,['operating','investing','financing','unclassified','transfer'],true))throw new ValidationException(['Invalid cash flow classification.']);
        $id=$this->db->insert('finance_journals',['reference'=>'JV-'.strtoupper(bin2hex(random_bytes(8))),'journal_date'=>$date,'memo'=>$memo,'source_type'=>$type,'source_id'=>$source,'source_key'=>$key,'status'=>$posted?'posted':'draft','created_by'=>Auth::id(),'created_at'=>now(),'posted_by'=>$posted?Auth::id():null,'posted_at'=>$posted?now():null,'reversal_of'=>$reversal,'cash_flow'=>$flow]);
        foreach($rows as $row)$this->db->insert('finance_lines',['journal_id'=>$id]+$row);
        Audit::log($posted?'post':'draft','finance_journals',$id);
        return $id;
    }
    public function draft(array $input):int{
        Auth::require('finance.prepare');
        $key=Validator::requestKey($input);$date=Validator::date($input['journal_date']??null);
        $memo=Validator::text($input,'memo',500);
        $raw=$input['lines']??[];if(!is_array($raw))throw new ValidationException(['Invalid lines.']);
        $lines=[];
        foreach($raw as $line){if(!is_array($line))throw new ValidationException(['Invalid line.']);
            if(($line['account']??'')===''&&($line['debit']??'')===''&&($line['credit']??'')==='')continue;
            $lines[]=['account'=>$line['account']??'','description'=>$line['description']??'','debit_minor'=>Validator::minor(($line['debit']??'')===''?'0':$line['debit']),'credit_minor'=>Validator::minor(($line['credit']??'')===''?'0':$line['credit'])];
        }
        return $this->db->transaction(function()use($key,$date,$memo,$lines,$input){$this->lock();return $this->insert($date,$memo,'manual',null,'manual:'.$key,$lines,(string)($input['cash_flow']??'unclassified'),false);});
    }
    public function post(int $id):void{
        Auth::require('finance.post');
        $this->db->transaction(function()use($id){
            $this->lock();$j=$this->db->one('SELECT * FROM finance_journals WHERE id=?'.$this->db->lock(),[$id]);
            if(!$j||$j['status']!=='draft')throw new ValidationException(['Only a draft journal can be posted.']);
            if((int)$j['created_by']===Auth::id())throw new ValidationException(['A different authorized user must approve the journal.']);
            $this->openPeriod($j['journal_date']);
            $lines=$this->db->all('SELECT a.code AS account,l.description,l.debit_minor,l.credit_minor FROM finance_lines l JOIN finance_accounts a ON a.id=l.account_id WHERE l.journal_id=?',[$id]);
            foreach($lines as &$l){$l['debit_minor']=(int)$l['debit_minor'];$l['credit_minor']=(int)$l['credit_minor'];}unset($l);
            $this->validateLines($lines,true);
            $this->db->update('finance_journals',$id,['status'=>'posted','posted_by'=>Auth::id(),'posted_at'=>now()]);
            Audit::log('post','finance_journals',$id);
        });
    }
    public function reverse(int $id,array $input):int{
        Auth::require('finance.post');
        $date=Validator::date($input['journal_date']??null);$reason=Validator::text($input,'memo',400);
        return $this->db->transaction(function()use($id,$date,$reason){
            $this->lock();$j=$this->db->one('SELECT * FROM finance_journals WHERE id=?'.$this->db->lock(),[$id]);
            if(!$j||$j['status']!=='posted'||$j['source_type']!=='manual')throw new ValidationException(['Only posted manual journals can be reversed here. Source corrections need a linked workflow.']);
            if($date<$j['journal_date'])throw new ValidationException(['Reversal cannot precede original journal.']);
            $lines=$this->db->all('SELECT a.code AS account,l.description,l.credit_minor AS debit_minor,l.debit_minor AS credit_minor FROM finance_lines l JOIN finance_accounts a ON a.id=l.account_id WHERE l.journal_id=?',[$id]);
            foreach($lines as &$l){$l['debit_minor']=(int)$l['debit_minor'];$l['credit_minor']=(int)$l['credit_minor'];}unset($l);
            return $this->insert($date,'Reversal: '.$reason,'reversal',$id,'reversal:'.$id,$lines,$j['cash_flow'],true,$id);
        });
    }
    public function source(string $type,int $id):int{
        // Called only by trusted server-side billing integration or authorized import.
        return $this->db->transaction(function()use($type,$id){
            $this->lock();
            $key=$type.':'.$id;
            $existing=$this->db->value('SELECT id FROM finance_journals WHERE source_key=?',[$key]);
            if($existing)return (int)$existing;
            $table=match($type){'invoice'=>'invoices','payment'=>'payments','expense'=>'expenses',default=>throw new ValidationException(['Unsupported source.'])};
            $r=$this->db->one('SELECT * FROM '.$table.' WHERE id=?',[$id]);if(!$r)throw new ValidationException(['Source record missing.']);
            $line=fn($account,$d,$c)=>['account'=>$account,'description'=>$type.' #'.$id,'debit_minor'=>$d,'credit_minor'=>$c];
            $flow='operating';
            if($type==='invoice'){
                $gross=(int)$r['subtotal_minor'];$discount=(int)$r['discount_minor'];$net=(int)$r['total_minor'];
                if($r['status']==='void'||$gross<0||$net<0||$discount<0||$gross-$discount!==$net)throw new ValidationException(['Invoice requires accounting review.']);
                if($gross===0)throw new ValidationException(['Zero-value invoice: no accounting entry required. Review separately.']);
                $lines=[];if($net>0)$lines[]=$line('1100',$net,0);if($discount>0)$lines[]=$line('4900',$discount,0);$lines[]=$line('4000',0,$gross);
            }elseif($type==='payment'){
                if(!$this->db->value("SELECT id FROM finance_journals WHERE source_key=? AND status='posted'",['invoice:'.$r['invoice_id']]))throw new ValidationException(['Post the related invoice first.']);
                $amount=(int)$r['amount_minor'];$cash=match($r['method']){'cash'=>'1000','bank_transfer'=>'1010','mobile_money'=>'1020',default=>throw new ValidationException(['Unknown payment method.'])};
                $lines=[$line($cash,$amount,0),$line('1100',0,$amount)];
            }else{
                // Legacy expense register has no payment method or settlement
                // evidence. Recognize an accrual, never invent cash movement.
                $amount=(int)$r['amount_minor'];$lines=[$line('5000',$amount,0),$line('2100',0,$amount)];
            }
            return $this->insert($type==='expense'?$r['spent_on']:substr($r['created_at'],0,10),ucfirst($type).' #'.$id,$type,$id,$key,$lines,$flow,true);
        });
    }
    public function import(string $type,int $id):int{
        Auth::require('finance.post');return $this->source($type,$id);
    }
    public function close(string $period):void{
        Auth::require('finance.post');
        if(!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/',$period)||$period>=date('Y-m'))throw new ValidationException(['Close a completed calendar month.']);
        $this->db->transaction(function()use($period){
            $this->lock();$start=$period.'-01';$end=date('Y-m-d',strtotime($start.' +1 month'));
            if($this->db->value("SELECT COUNT(*) FROM finance_journals WHERE status='draft' AND journal_date>=? AND journal_date<?",[$start,$end]))throw new ValidationException(['Resolve draft journals first.']);
            foreach(['invoice'=>'invoices','payment'=>'payments','expense'=>'expenses'] as $type=>$table){
                $date=$type==='expense'?'spent_on':'created_at';
                if($this->db->value("SELECT COUNT(*) FROM $table s WHERE s.$date>=? AND s.$date<? AND NOT EXISTS (SELECT 1 FROM finance_journals j WHERE j.source_type=? AND j.source_id=s.id AND j.status='posted')",[$start,$end,$type]))throw new ValidationException(['Unposted source records remain.']);
            }
            if($this->db->value('SELECT id FROM finance_periods WHERE period_key=?',[$period]))throw new ValidationException(['Period already closed.']);
            $id=$this->db->insert('finance_periods',['period_key'=>$period,'closed_by'=>Auth::id(),'closed_at'=>now()]);Audit::log('close','finance_periods',$id);
        });
    }
    public function budget(array $input):void{
        Auth::require('finance.prepare');$period=(string)($input['period']??'');$date=Validator::date($period.'-01');$amount=Validator::minor($input['amount']??'');$a=$this->account(Validator::text($input,'account',20));
        if(!in_array($a['kind'],['income','expense'],true))throw new ValidationException(['Budget income or expense accounts only.']);
        $this->db->transaction(function()use($period,$date,$amount,$a){$this->lock();$this->openPeriod($date);
            if($this->db->value('SELECT id FROM finance_budgets WHERE period_key=? AND account_id=?',[$period,$a['id']]))throw new ValidationException(['Budget already exists.']);$id=$this->db->insert('finance_budgets',['period_key'=>$period,'account_id'=>$a['id'],'amount_minor'=>$amount,'created_by'=>Auth::id(),'created_at'=>now()]);Audit::log('create','finance_budgets',$id);});
    }
}
