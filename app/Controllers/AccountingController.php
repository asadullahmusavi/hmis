<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Services\{AccountingLedger,AccountingSources,AccountingControls,AccountingReports,AccountingPayables,AccountingCloseReview,AccountingWorkbench};
use App\Support\{Auth,Audit,AccountingCsv,AccountingInput as Input,AccountingMigrator,ValidationException,View};

/** Explicit finance routes; existing HMIS works before the optional migration. */
final class AccountingController
{
    private AccountingLedger $ledger;
    private AccountingSources $sources;
    private AccountingControls $controls;
    private AccountingReports $reports;
    private AccountingPayables $payables;

    public function __construct()
    {
        $this->ledger=new AccountingLedger();
        $this->sources=new AccountingSources($this->ledger);
        $this->controls=new AccountingControls($this->ledger);
        $this->reports=new AccountingReports($this->ledger);
        $this->payables=new AccountingPayables($this->ledger);
    }

    public function dispatch(string $method,string $path): void
    {
        Auth::require('accounting.view');
        if(!AccountingMigrator::ready()) {
            if($method!=='GET'||$path!=='/accounting') throw new ValidationException(['Finance schema has not been installed.']);
            $this->render('setup','Finance setup');
            return;
        }
        if($method==='GET') {$this->get($path);return;}
        if($method==='POST') {$this->post($path);return;}
        http_response_code(405);
        throw new ValidationException(['Method not allowed.']);
    }

    private function render(string $page,string $title,array $data=[]): void
    {
        View::render('accounting/page',$data+['financePage'=>$page,'title'=>$title,'active'=>'accounting']);
    }

    private function value(string $key,string $default=''): string
    {
        $v=$_GET[$key]??$default;
        if(!is_string($v))throw new ValidationException(['Invalid report filter.']);
        return $v;
    }

    private function dates(bool $all=false): array
    {
        return Input::range($this->value('start',$all?'1900-01-01':date('Y-m-01')),$this->value('end',date('Y-m-d')));
    }

    /** Serialize financial reads against posting so totals do not change mid-report. */
    private function read(callable $fn): mixed
    {
        $db=$this->ledger->database();
        return $db->transaction(function()use($db,$fn) {
            $db->one('SELECT id FROM accounting_settings WHERE id=1'.$db->lock());
            return $fn();
        });
    }

    private function departments(): array
    {
        return $this->ledger->database()->all('SELECT id,name FROM departments ORDER BY name,id');
    }

    private function get(string $path): void
    {
        switch($path) {
            case '/accounting':
                [$start,$end]=$this->dates();
                if($end>date('Y-m-d'))throw new ValidationException(['Select a reporting date not in the future.']);
                $bundle=$this->read(fn()=>['summary'=>$this->reports->dashboard($start,$end),'trend'=>(new AccountingWorkbench($this->ledger))->trends($end)]);
                $summary=$bundle['summary'];$trend=$bundle['trend'];
                $this->render('dashboard','Finance command center',compact('summary','trend','start','end'));
                return;
            case '/accounting/review':
                $queue=$this->read(fn()=>(new AccountingWorkbench($this->ledger))->inbox($_GET));
                $this->render('review','Approval inbox',$queue);return;
            case '/accounting/close':
                $periods=$this->ledger->periods();
                $selected=Input::optionalId($_GET['period_id']??($periods[0]['id']??null),'Period');
                $review=$selected?$this->read(fn()=>(new AccountingCloseReview($this->ledger))->inspect($selected)):null;
                $this->render('close','Period close readiness',compact('periods','selected','review'));return;
            case '/accounting/accounts':
                $accounts=$this->ledger->accounts();
                $this->render('accounts','Chart of accounts',compact('accounts'));
                return;
            case '/accounting/periods':
                $periods=$this->ledger->periods();
                $this->render('periods','Accounting periods',compact('periods'));
                return;
            case '/accounting/journals':
                [$start,$end]=$this->dates(true);$status=$this->value('status');
                $q=Input::text($_GET,'q',100,false)??'';
                $result=$this->ledger->listJournals($status,$start,$end,Input::page($_GET['page']??null),$q);
                $this->render('journals','Journal vouchers',$result+compact('start','end','status','q'));
                return;
            case '/accounting/journals/create':
                Auth::require('accounting.prepare');
                $accounts=$this->ledger->accounts(true);$departments=$this->departments();$periods=$this->ledger->periods();
                $this->render('journal-form','Prepare journal voucher',compact('accounts','departments','periods'));
                return;
            case '/accounting/sources':
                [$start,$end]=$this->dates(true);
                $type=Input::choice($this->value('type','invoice'),['invoice','payment','expense'],'source type');
                $status=$this->value('status','unposted');
                $coverage=$this->sources->coverage($start,$end);
                $result=$this->sources->list($type,$start,$end,$status,Input::page($_GET['page']??null));
                $this->render('sources','Source document posting',$result+compact('type','status','start','end','coverage'));
                return;
            case '/accounting/payables':
                [$start,$end]=$this->dates(true);$status=$this->value('status');
                $result=$this->read(fn()=>$this->payables->list($start,$end,$status,Input::page($_GET['page']??null)));
                $this->render('payables','Supplier payables',$result+compact('start','end','status'));
                return;
            case '/accounting/payables/create':
                Auth::require('accounting.prepare');
                $suppliers=$this->payables->suppliers();
                $accounts=array_values(array_filter($this->ledger->accounts(true),[AccountingPayables::class,'allocationAllowed']));
                $departments=$this->departments();
                $this->render('payable-form','Prepare supplier bill',compact('suppliers','accounts','departments'));
                return;
            case '/accounting/reports':
                $catalog=AccountingReports::catalog();
                [$start,$end]=$this->dates();
                $this->render('reports','Financial reports and working papers',compact('catalog','start','end'));
                return;
            case '/accounting/budgets':
                $budgets=$this->controls->budgets();$accounts=$this->ledger->accounts(true);$periods=$this->ledger->periods();
                $this->render('budgets','Budget control',compact('budgets','accounts','periods'));
                return;
            case '/accounting/reconciliations':
                $reconciliations=$this->controls->reconciliations();
                $this->render('reconciliations','Cash and bank reconciliation',compact('reconciliations'));
                return;
            case '/accounting/reconciliations/create':
                Auth::require('accounting.prepare');
                $accounts=array_values(array_filter($this->ledger->accounts(true),static fn($a)=>(int)$a['is_cash']===1));
                $this->render('reconciliation-form','Prepare reconciliation',compact('accounts'));
                return;
            case '/accounting/notes':
                $notes=$this->controls->notes();$periods=$this->ledger->periods();
                $this->render('notes','Accounting papers and disclosures',compact('notes','periods'));
                return;
        }
        if(preg_match('#^/accounting/journals/(\d+)$#',$path,$m)) {
            $journal=$this->ledger->journal(Input::id($m[1]));
            Audit::log('view','accounting_journals',(int)$journal['id']);
            if($this->value('print')==='1'){
                \App\Support\PrintCenter::show(\App\Services\PrintDocuments::journal($journal),['accounting.view'],$path,(int)$journal['id'],['finance'=>true]);return;
            }
            $this->render('journal','Journal voucher',compact('journal'));
            return;
        }
        if(preg_match('#^/accounting/sources/(invoice|payment|expense)/(\d+)$#',$path,$m)) {
            $source=$this->sources->document($m[1],Input::id($m[2]));
            $accounts=$this->ledger->accounts(true);$departments=$this->departments();$items=[];$invoice=null;
            if($source['type']==='invoice') {
                $items=$this->ledger->database()->all('SELECT description,quantity,unit_price_minor,total_minor FROM invoice_items WHERE invoice_id=? ORDER BY id',[$source['id']]);
            }
            if($source['type']==='payment') {
                $invoice=$this->ledger->database()->one('SELECT id,number,total_minor FROM invoices WHERE id=?',[$source['invoice_id']]);
            }
            Audit::log('view_source','accounting_'.$source['type'],(int)$source['id']);
            $this->render('source','Review source document',compact('source','accounts','departments','items','invoice'));
            return;
        }
        if(preg_match('#^/accounting/payables/(\d+)$#',$path,$m)) {
            $bill=$this->read(fn()=>$this->payables->bill(Input::id($m[1])));
            $cashAccounts=array_values(array_filter($this->ledger->accounts(true),static fn($account)=>(int)$account['is_cash']===1));
            Audit::log('view','accounting_supplier_bills',(int)$bill['id']);
            if($this->value('print')==='1'){
                \App\Support\PrintCenter::show(\App\Services\PrintDocuments::supplier($bill),['accounting.view'],$path,(int)$bill['id'],['finance'=>true]);return;
            }
            $this->render('payable','Supplier bill working paper',compact('bill','cashAccounts'));
            return;
        }
        if(preg_match('#^/accounting/reports/([a-z-]+)$#',$path,$m)) {$this->report($m[1]);return;}
        if(preg_match('#^/accounting/reconciliations/(\d+)$#',$path,$m)) {
            $reconciliation=$this->read(fn()=>$this->controls->reconciliation(Input::id($m[1])));
            Audit::log('view','accounting_reconciliations',(int)$reconciliation['id']);
            if($this->value('print')==='1'){
                \App\Support\PrintCenter::show(\App\Services\PrintDocuments::reconciliation($reconciliation),['accounting.view'],$path,(int)$reconciliation['id'],['finance'=>true]);return;
            }
            $this->render('reconciliation','Reconciliation working paper',compact('reconciliation'));
            return;
        }
        http_response_code(404);
        throw new ValidationException(['Finance page not found.']);
    }

    private function report(string $key): void
    {
        $catalog=AccountingReports::catalog();
        if(!isset($catalog[$key])) {http_response_code(404);throw new ValidationException(['Unknown finance report.']);}
        [$start,$end]=$this->dates();
        $accounts=$this->ledger->accounts();$periods=$this->ledger->periods();
        $filters=[
            'account_id'=>$this->value('account_id',(string)($accounts[0]['id']??'')),
            'period_id'=>$this->value('period_id',(string)($periods[0]['id']??'')),
            'page'=>$this->value('page','1')
        ];
        $paper=null;
        if($key!=='budget'||$filters['period_id']!=='') $paper=$this->read(fn()=>$this->reports->make($key,$start,$end,$filters));
        $export=$this->value('export');
        if($export!=='') {
            Auth::require('accounting.export');
            if($export!=='csv'||!$paper)throw new ValidationException(['Choose a valid report before exporting.']);
            Audit::log('export','accounting_reports',null,[$key]);
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="hmis-'.$key.'.csv"');
            $out=fopen('php://output','w');AccountingCsv::write($out,$paper);fclose($out);
            return;
        }
        if($this->value('print')==='1'&&$paper){
            \App\Support\PrintCenter::show(\App\Services\PrintDocuments::accounting($paper),['accounting.view'],
                '/accounting/reports/'.$key.'?'.http_build_query(compact('start','end')+$filters),null,
                ['finance'=>true,'report'=>$key,'start'=>$paper['start'],'end'=>$paper['end'],'page'=>(string)($paper['pagination']['page']??1)]+$filters);return;
        }
        Audit::log('report','accounting_reports',null,[$key]);
        $this->render('report',$catalog[$key]['title'],compact('paper','key','catalog','accounts','periods','filters','start','end'));
    }

    private function post(string $path): void
    {
        $return='/accounting';
        $fn=null;
        switch($path) {
            case '/accounting/accounts':
                $return=$path;$fn=function(){ $this->ledger->createAccount($_POST);return ['/accounting/accounts','Ledger account created.']; };break;
            case '/accounting/periods':
                $return=$path;$fn=function(){ $this->ledger->createPeriod($_POST);return ['/accounting/periods','Accounting period created.']; };break;
            case '/accounting/journals':
                $return='/accounting/journals/create';$fn=function(){ $id=$this->ledger->createManual($_POST);return ['/accounting/journals/'.$id,'Draft prepared for independent review.']; };break;
            case '/accounting/payables':
                $return='/accounting/payables/create';$fn=function(){ $id=$this->payables->prepareBill($_POST);return ['/accounting/payables/'.$id,'Supplier bill draft prepared. Review its journal before posting.']; };break;
            case '/accounting/budgets':
                $return=$path;$fn=function(){ $this->controls->prepareBudget($_POST);return ['/accounting/budgets','Budget revision prepared.']; };break;
            case '/accounting/reconciliations':
                $return='/accounting/reconciliations/create';$fn=function(){ $id=$this->controls->prepareReconciliation($_POST);return ['/accounting/reconciliations/'.$id,'Reconciliation paper prepared.']; };break;
            case '/accounting/notes':
                $return=$path;$fn=function(){ $this->controls->addNote($_POST);return ['/accounting/notes','Working paper appended.']; };break;
        }
        if(preg_match('#^/accounting/periods/(\d+)/close$#',$path,$m)) {
            $id=Input::id($m[1]);$return='/accounting/periods';
            $fn=function()use($id,$return){$this->ledger->closePeriod($id,$_POST);return [$return,'Accounting period closed.'];};
        } elseif(preg_match('#^/accounting/journals/(\d+)/(post|void|reverse)$#',$path,$m)) {
            $id=Input::id($m[1]);$verb=$m[2];$return='/accounting/journals/'.$id;
            $fn=function()use($id,$verb,$return){
                if($verb==='post') {$this->ledger->post($id,$_POST);return [$return,'Voucher posted to the general ledger.'];}
                if($verb==='void') {$this->ledger->void($id,$_POST);return [$return,'Unposted draft voided. Its audit record remains.'];}
                $new=$this->ledger->reverse($id,$_POST);return ['/accounting/journals/'.$new,'Reversal draft prepared.'];
            };
        } elseif(preg_match('#^/accounting/sources/(invoice|payment|expense)/(\d+)/prepare$#',$path,$m)) {
            $type=$m[1];$id=Input::id($m[2]);$return='/accounting/sources/'.$type.'/'.$id;
            $fn=function()use($type,$id){$journal=$this->sources->prepare($type,$id,$_POST);return ['/accounting/journals/'.$journal,'Source voucher prepared.'];};
        } elseif(preg_match('#^/accounting/payables/(\d+)/payment$#',$path,$m)) {
            $id=Input::id($m[1]);$return='/accounting/payables/'.$id;
            $fn=function()use($id){$journal=$this->payables->preparePayment($id,$_POST);return ['/accounting/journals/'.$journal,'Supplier payment draft prepared for independent review.'];};
        } elseif(preg_match('#^/accounting/budgets/(\d+)/(approve|void)$#',$path,$m)) {
            $id=Input::id($m[1]);$approve=$m[2]==='approve';$return='/accounting/budgets';
            $fn=function()use($id,$approve,$return){$this->controls->reviewBudget($id,$approve,$_POST);return [$return,$approve?'Budget approved.':'Budget draft voided.'];};
        } elseif(preg_match('#^/accounting/reconciliations/(\d+)/(approve|void)$#',$path,$m)) {
            $id=Input::id($m[1]);$approve=$m[2]==='approve';$return='/accounting/reconciliations/'.$id;
            $fn=function()use($id,$approve,$return){$this->controls->reviewReconciliation($id,$approve,$_POST);return [$return,$approve?'Reconciliation approved.':'Reconciliation draft voided.'];};
        }
        if(!$fn){http_response_code(404);throw new ValidationException(['Finance action not found.']);}
        try {
            [$destination,$message]=$fn();
            $_SESSION['flash']=$message;redirect($destination);
        } catch(ValidationException $error) {
            if(in_array(http_response_code(),[403,404],true))throw $error;
            $_SESSION['errors']=$error->errors;
            $old=$_POST;unset($old['_csrf']);
            if(strlen(serialize($old))<=100000)$_SESSION['old']=$old;
            redirect($return);
        }
    }
}
