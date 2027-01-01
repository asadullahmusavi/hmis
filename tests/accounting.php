<?php
declare(strict_types=1);

/** Isolated accounting suite. Never connects to the configured hospital database. */
if(PHP_SAPI!=='cli') exit;
ob_start(); // Keep HTTP status assertions valid while printing CLI test results.
$mysql=getenv('HMIS_FINANCE_TEST_MYSQL')==='1';
$file=null;
putenv('APP_ENV=testing');putenv('DEMO_MODE=false');putenv('APP_KEY='.base64_encode(random_bytes(32)));
if($mysql) {
    if(getenv('DB_DATABASE')!=='hmis_accounting_test'||getenv('DB_HOST')!=='127.0.0.1'||getenv('DB_USERNAME')!=='hmis_test')
        throw new RuntimeException('Refusing non-isolated MariaDB test connection.');
    putenv('DB_DRIVER=mysql');
} else {
    $file=sys_get_temp_dir().'/hmis-finance-'.bin2hex(random_bytes(12)).'.sqlite';
    putenv('DB_DRIVER=sqlite');putenv('DB_DATABASE='.$file);
}
require dirname(__DIR__).'/app/bootstrap.php';
use App\Support\{Database,Migrator,AccountingMigrator,AccountingInput as Input,AccountingCsv,Security,ValidationException};
use App\Services\{AccountingLedger,AccountingSources,AccountingControls,AccountingPayables,AccountingReports};
session_start();$_SERVER['REMOTE_ADDR']='127.0.0.1';
$passed=0;$failed=0;
function same(mixed $a,mixed $b):void {if($a!==$b)throw new RuntimeException('Expected '.var_export($b,true).', got '.var_export($a,true));}
function check(bool $ok,string $message='Assertion failed'):void {if(!$ok)throw new RuntimeException($message);}
function rejects(callable $fn,string $message=''):void {
    try {$fn();}catch(ValidationException $e){
        http_response_code(200);
        if($message!==''&&!str_contains(strtolower($e->getMessage()),strtolower($message)))throw new RuntimeException('Unexpected error: '.$e->getMessage());
        return;
    }
    throw new RuntimeException('Invalid action was accepted.');
}
function test(string $name,callable $fn):void {
    global $passed,$failed;
    try {$fn();$passed++;echo "PASS $name\n";}catch(Throwable $e){$failed++;echo "FAIL $name: ".$e->getMessage()."\n";}
}
function actor(string $role):void {global $users;$_SESSION['user_id']=$users[$role];$_SESSION['auth_version']=1;}
function token(array $input=[]):array {return ['_request_key'=>Security::requestKey(),...$input];}
function review():array {return ['confirm'=>'1','review_note'=>'Independently reviewed synthetic evidence'];}
function post(int $id):void {global $ledger;actor('finance_controller');$ledger->post($id,review());actor('accountant');}
function account(string $code):int {global $ledger;return (int)$ledger->accountCode($code)['id'];}
function line(string $code,string $debit='',string $credit='',string $class='',?int $dept=null):array {
    return ['account_id'=>(string)account($code),'debit'=>$debit,'credit'=>$credit,'cash_class'=>$class,'department_id'=>$dept===null?'':(string)$dept,'memo'=>''];
}
function manual(string $date,array $lines,string $kind='manual'):array {
    return token(['kind'=>$kind,'journal_date'=>$date,'description'=>'Synthetic voucher','reference'=>'TEST','evidence'=>'Synthetic support','lines'=>$lines]);
}
function metric(array $paper,string $label):mixed {
    foreach($paper['metrics'] as $m)if($m['label']===$label)return $m['value'];
    throw new RuntimeException('Missing metric '.$label);
}
try {
    $db=Database::get();
    if($mysql&&(int)$db->value('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')!==0)
        throw new RuntimeException('Test database must be empty. No tables will be deleted.');
    Migrator::run();
    test('Additive print settings migration works with native database',function(){\App\Support\PrintSettings::migrate();\App\Support\PrintSettings::migrate();same(\App\Support\PrintSettings::profile()['revision'],1);});
    $users=[];
    foreach(['admin','accountant','finance_controller','financial_auditor','doctor','cashier','manager']as$role){
        $users[$role]=$db->insert('users',['name'=>'Synthetic '.$role,'email'=>$role.'@example.test',
        'password_hash'=>password_hash(bin2hex(random_bytes(24)),PASSWORD_DEFAULT),'role'=>$role,'active'=>1,
        'must_change_password'=>0,'created_at'=>now(),'updated_at'=>now()]);
    }
    actor('admin');$stamp=['created_at'=>now(),'updated_at'=>now(),'created_by'=>$users['admin']];
    $patient=$db->insert('patients',['mrn'=>'FIN-TEST','name'=>'Synthetic patient','sex'=>'female','province'=>'Kabul','preferred_language'=>'English','consent_status'=>'not_recorded',...$stamp]);
    $dept=$db->insert('departments',['code'=>'FIN-OPD','name'=>'Synthetic OPD','status'=>'active',...$stamp]);
    $supplier=$db->insert('suppliers',['name'=>'Synthetic supplier','status'=>'active',...$stamp]);
    $start=date('Y-m-01',strtotime('first day of last month'));$end=date('Y-m-t',strtotime($start));
    $next=date('Y-m-01');$today=date('Y-m-d');$docDay=date('Y-m-d',strtotime($start.' +2 days'));$receiptDay=date('Y-m-d',strtotime($start.' +3 days'));
    $invoice=$db->insert('invoices',['number'=>'FIN-I-01','patient_id'=>$patient,'subtotal_minor'=>10000,'discount_minor'=>0,'total_minor'=>10000,'paid_minor'=>4000,'status'=>'partial','request_key'=>Security::requestKey(),...$stamp,'created_at'=>$docDay.' 09:00:00']);
    $deferred=$db->insert('invoices',['number'=>'FIN-I-02','patient_id'=>$patient,'subtotal_minor'=>2000,'discount_minor'=>0,'total_minor'=>2000,'paid_minor'=>0,'status'=>'unpaid','request_key'=>Security::requestKey(),...$stamp,'created_at'=>$docDay.' 10:00:00']);
    $payment=$db->insert('payments',['receipt_number'=>'FIN-R-01','invoice_id'=>$invoice,'amount_minor'=>4000,'method'=>'cash','reference'=>'TEST','request_key'=>Security::requestKey(),...$stamp,'created_at'=>$receiptDay.' 09:00:00']);
    $expense=$db->insert('expenses',['category'=>'other','description'=>'Synthetic expense','amount_minor'=>1000,'spent_on'=>$receiptDay,'reference'=>'TEST',...$stamp]);
    test('Finance activation is explicit',fn()=>same(AccountingMigrator::ready(),false));
    AccountingMigrator::run();$ledger=new AccountingLedger();$sources=new AccountingSources($ledger);$controls=new AccountingControls($ledger);$ap=new AccountingPayables($ledger);$reports=new AccountingReports($ledger);
    test('Migration is additive and repeatable; no transactions imported',function()use($db,$invoice){
        AccountingMigrator::run();check(AccountingMigrator::ready());
        same((int)$db->value('SELECT COUNT(*) FROM accounting_accounts'),count(require ROOT.'/config/accounting_accounts.php'));
        same((int)$db->value('SELECT COUNT(*) FROM accounting_journals'),0);
        same((int)$db->value('SELECT COUNT(*) FROM users'),7);
        same((int)$db->value('SELECT paid_minor FROM invoices WHERE id=?',[$invoice]),4000);
    });
    test('Exact monetary values',function(){same(Input::amount('1234.56'),123456);same(Input::amount('-0.01',true),-1);same(Input::display(-123456),'-1,234.56');same(Input::minorText(1),'0.01');});
    foreach(['1e3','0.001','-1','1,000','NaN','1000000000.00']as$invalid)test('Reject invalid amount '.$invalid,fn()=>rejects(fn()=>Input::amount($invalid)));
    test('Reject invalid IDs and dates',function(){foreach([0,-1,'1.1','1e2',[],null]as$v)rejects(fn()=>Input::id($v,'ID'));rejects(fn()=>Input::date('2026-02-30'));rejects(fn()=>Input::range('2026-02-02','2026-01-01'));});
    test('Clinical and cashier roles cannot read ledger',function()use($ledger){foreach(['doctor','cashier']as$role){actor($role);rejects(fn()=>$ledger->accounts(),'permission');}actor('admin');});
    test('Auditor has read-only access',function()use($ledger,$start){actor('financial_auditor');check(count($ledger->accounts())>70);rejects(fn()=>$ledger->createManual(manual($start,[line('1000','1'),line('4000','','1')])),'permission');actor('admin');});
    $period=$ledger->createPeriod(['label'=>'Previous month','starts_on'=>$start,'ends_on'=>$end]);
    $period2=$ledger->createPeriod(['label'=>'Current month','starts_on'=>$next,'ends_on'=>date('Y-m-t')]);
    test('Period boundaries, nonoverlap, incomplete period rejection',function()use($ledger,$start,$end,$period2){rejects(fn()=>$ledger->createPeriod(['label'=>'Overlap','starts_on'=>$start,'ends_on'=>$end]),'overlap');rejects(fn()=>$ledger->closePeriod($period2,['confirm'=>'1','close_note'=>'Test']),'completed');});
    test('Unique account codes and cash classification',function()use($ledger){rejects(fn()=>$ledger->createAccount(['code'=>'1000','name'=>'Duplicate','section'=>'asset_current']),'already');rejects(fn()=>$ledger->createAccount(['code'=>'9999','name'=>'Bad cash','section'=>'equity','is_cash'=>'1']),'cash');});
    actor('accountant');
    test('Accountant cannot create periods',fn()=>rejects(fn()=>$ledger->createPeriod(['label'=>'Unauthorized','starts_on'=>$start,'ends_on'=>$end]),'permission'));
    test('Balance, line and classification checks',function()use($ledger,$start){
        rejects(fn()=>$ledger->createManual(manual($start,[line('1000','1','','operating'),line('4000','','2')])),'equal');
        rejects(fn()=>$ledger->createManual(manual($start,[line('1000','1'),line('4000','','1')])),'cash');
        rejects(fn()=>$ledger->createManual(manual($start,[line('1000','1','','opening'),line('4000','','1')],'opening')),'balance-sheet');
        rejects(fn()=>$ledger->createManual(manual($start,[line('1000','1','','transfer'),line('4000','','1')])),'transfer');
        rejects(fn()=>$ledger->createManual(manual($start,[line('1000','1','','operating'),line('1010','','1','operating')])),'transfer');
        rejects(fn()=>$ledger->createManual(manual($start,[line('1000','1','1','operating'),line('4000','','1')])),'exactly');
    });
    $openingInput=manual($start,[line('1010','1000','','opening'),line('3000','','1000')],'opening');$opening=$ledger->createManual($openingInput);
    test('Request replay returns draft; draft does not alter balances',function()use($ledger,$openingInput,$opening,$end){same($ledger->createManual($openingInput),$opening);same($ledger->balance(account('1010'),$end),0);same($ledger->journal($opening)['status'],'draft');});
    test('Preparer cannot post',fn()=>rejects(fn()=>$ledger->post($opening,review()),'permission'));
    post($opening);
    test('Opening balances post correctly; posted journals cannot be voided',function()use($ledger,$end,$opening){same($ledger->balance(account('1010'),$end),100000);same($ledger->balance(account('3000'),$end),-100000);rejects(fn()=>$ledger->void($opening,review()),'posted');});
    actor('finance_controller');$own=$ledger->createManual(manual($docDay,[line('1000','5','','operating'),line('4000','','5')]));
    test('Reviewer cannot approve own voucher',fn()=>rejects(fn()=>$ledger->post($own,review()),'different authorized'));
    $ledger->void($own,review());actor('accountant');
    $adjustment=$ledger->createManual(manual($docDay,[line('1000','100','','operating'),line('4000','','100','',$dept)]));post($adjustment);
    test('Receipt must follow posted invoice',fn()=>rejects(fn()=>$sources->prepare('payment',$payment,token(['confirm'=>'1','evidence'=>'Receipt'])),'related invoice'));
    $sourceInput=token(['confirm'=>'1','evidence'=>'Synthetic source support','treatment'=>'earned','revenue_code'=>'4010']);$jInvoice=$sources->prepare('invoice',$invoice,$sourceInput);
    test('Source duplicate control',function()use($sources,$invoice,$sourceInput,$jInvoice){same($sources->prepare('invoice',$invoice,$sourceInput),$jInvoice);rejects(fn()=>$sources->prepare('invoice',$invoice,token(['confirm'=>'1','evidence'=>'Again','treatment'=>'earned','revenue_code'=>'4010'])),'already');});
    post($jInvoice);post($sources->prepare('invoice',$deferred,token(['confirm'=>'1','evidence'=>'Deferred','treatment'=>'deferred'])));
    post($sources->prepare('payment',$payment,token(['confirm'=>'1','evidence'=>'Receipt evidence'])));
    post($sources->prepare('expense',$expense,token(['confirm'=>'1','evidence'=>'Accrual evidence','expense_account_id'=>(string)account('5000'),'settlement'=>'accrued','department_id'=>(string)$dept])));
    test('Income, deferred revenue, cash and receivables remain distinct',function()use($ledger,$end,$sources,$start,$db,$invoice){
        same($ledger->balance(account('1100'),$end),8000);same($ledger->balance(account('4010'),$end),-10000);same($ledger->balance(account('2200'),$end),-2000);same($ledger->balance(account('2010'),$end),-1000);same($ledger->balance(account('1000'),$end),14000);
        same($sources->receivables($end)['ledger_difference'],0);same($sources->receivables($start)['operational_total'],0);same(array_sum(array_column($sources->coverage($start,$end),'unposted_count')),0);same((int)$db->value('SELECT paid_minor FROM invoices WHERE id=?',[$invoice]),4000);
    });
    $billInput=token(['supplier_id'=>(string)$supplier,'document_number'=>'BILL-001','journal_date'=>$docDay,'due_date'=>$receiptDay,'description'=>'Synthetic bill','evidence'=>'Reviewed invoice','confirm'=>'1','allocations'=>[
        ['account_id'=>(string)account('5000'),'amount'=>'50.00','department_id'=>(string)$dept],
        ['account_id'=>(string)account('1520'),'amount'=>'100.00'],
    ]]);
    $bill=$ap->prepareBill($billInput);$billJournal=(int)$ap->bill($bill)['journal_id'];
    $payInput=token(['journal_date'=>$receiptDay,'amount'=>'100','reference'=>'BANK-1','evidence'=>'Synthetic settlement','cash_account_id'=>(string)account('1010'),'cash_class'=>'operating','confirm'=>'1']);
    test('Supplier bill duplicate protection and posted bill requirement',function()use($ap,$bill,$billInput,$payInput){
        same($ap->prepareBill($billInput),$bill);rejects(fn()=>$ap->prepareBill([...$billInput,'_request_key'=>Security::requestKey()]),'already');rejects(fn()=>$ap->preparePayment($bill,$payInput),'post the supplier bill');
    });
    post($billJournal);$p1=$ap->preparePayment($bill,$payInput);$p2=$ap->preparePayment($bill,[...$payInput,'reference'=>'BANK-2','_request_key'=>Security::requestKey()]);post($p1);
    test('Competing settlement drafts recheck balance during posting',function()use($ledger,$p2,$ap,$bill,$end){
        actor('finance_controller');rejects(fn()=>$ledger->post($p2,review()),'reduced');$ledger->void($p2,review());actor('accountant');same($ap->bill($bill)['balance'],5000);same($ap->ageing($end)['difference'],0);
    });
    test('Historical AP and linked general ledger',function()use($ap,$bill,$docDay,$end,$ledger,$billJournal){same($ap->ageing($docDay)['subledger_total'],15000);same($ap->ageing($end)['subledger_total'],5000);same((int)$ledger->journal($billJournal)['payable_link']['bill_id'],$bill);});
    $budgetInput=token(['period_id'=>(string)$period,'account_id'=>(string)account('5000'),'amount'=>'70','note'=>'Synthetic budget']);
    $budget=$controls->prepareBudget($budgetInput);
    test('Budget approval is independent',function()use($controls,$budget){rejects(fn()=>$controls->reviewBudget($budget,true,['confirm'=>'1']),'permission');actor('finance_controller');$controls->reviewBudget($budget,true,['confirm'=>'1']);actor('accountant');});
    $revision=$controls->prepareBudget([...$budgetInput,'amount'=>'80','_request_key'=>Security::requestKey()]);actor('finance_controller');$controls->reviewBudget($revision,true,['confirm'=>'1']);actor('accountant');
    test('Latest approved budget variance',function()use($controls,$period){$row=array_values(array_filter($controls->budgetReport($period)['out'],fn($r)=>$r['code']==='5000'))[0];same($row['budget'],8000);same($row['actual'],6000);same($row['variance'],2000);});
    $reconInput=token(['account_id'=>(string)account('1010'),'as_of'=>$end,'statement'=>'890','statement_reference'=>'STMT-1','note'=>'Synthetic balance','items'=>[
        ['kind'=>'deposit_in_transit','amount'=>'20','reference'=>'DEP-1','description'=>'Deposit'],
        ['kind'=>'outstanding_payment','amount'=>'-10','reference'=>'PAY-1','description'=>'Outstanding payment'],
    ]]);$recon=$controls->prepareReconciliation($reconInput);
    test('Signed bank reconciliation items and independent approval',function()use($controls,$recon){$r=$controls->reconciliation($recon);same($r['adjusted_statement'],90000);same($r['difference'],0);actor('finance_controller');$controls->reviewReconciliation($recon,true,['confirm'=>'1']);actor('accountant');});
    $badRecon=$controls->prepareReconciliation([...$reconInput,'_request_key'=>Security::requestKey(),'statement'=>'891']);
    test('Reject unresolved difference',function()use($controls,$badRecon){actor('finance_controller');rejects(fn()=>$controls->reviewReconciliation($badRecon,true,['confirm'=>'1']),'difference');$controls->reviewReconciliation($badRecon,false,['confirm'=>'1']);actor('accountant');same($controls->reconciliation($badRecon)['status'],'void');});
    $controls->addNote(token(['period_id'=>(string)$period,'topic'=>'Synthetic policy','body'=>'Review recognition and valuation.']));
    test('Accounting equation, trial balance and cash flow reconcile',function()use($reports,$start,$end){same(metric($reports->trialBalance($start,$end),'Difference'),0);same(metric($reports->financialPosition($start,$end),'Equation difference'),0);same(metric($reports->cashFlow($start,$end),'Reconciliation difference'),0);same($reports->dashboard($start,$end)['performance']['profit'],14000);});
    actor('financial_auditor');
    foreach(AccountingReports::catalog()as$key=>$spec){
        test('Report and CSV '.$key,function()use($reports,$key,$start,$end,$period){
            $paper=$reports->make($key,$start,$end,['account_id'=>(string)account('1010'),'period_id'=>(string)$period,'page'=>'1']);same($paper['key'],$key);same($paper['currency'],'AFN');check(count($paper['tables'])>0);
            foreach($paper['tables']as$t)foreach($t['rows']as$r){same(count($r['cells']),count($t['columns']));foreach($t['columns']as$i=>$c)if($c['type']==='money'&&$r['cells'][$i]!==null)check(is_int($r['cells'][$i]));}
            $stream=fopen('php://temp','w+');AccountingCsv::write($stream,$paper);rewind($stream);$csv=stream_get_contents($stream);fclose($stream);check(str_contains($csv,'AFN')&&str_contains($csv,'Unaudited'));
        });
    }
    test('CSV spreadsheet formula protection',function(){foreach(['=1+1',' +123','-2','@SUM(A1)',"\ttext"]as$v)same(AccountingCsv::safeText($v),"'".$v);same(AccountingCsv::safeText('Ordinary text'),'Ordinary text');same(Input::minorText(-1234),'-12.34');});
    actor('accountant');$unfinished=$ledger->createManual(manual($docDay,[line('1000','1','','operating'),line('4000','','1')]));
    test('Approval inbox filters ownership and literal search',function()use($ledger,$unfinished,$docDay,$end){
        $work=new \App\Services\AccountingWorkbench($ledger);
        actor('accountant');same($work->inbox(['scope'=>'mine','type'=>'journal'])['count'],1);
        actor('finance_controller');$inbox=$work->inbox(['scope'=>'others']);same($inbox['count'],1);same((int)$inbox['rows'][0]['id'],$unfinished);
        same($work->inbox(['scope'=>'all','q'=>'%'])['count'],0);
        same($ledger->listJournals('draft',$docDay,$end,1,'Synthetic')['count'],1);
        same($ledger->listJournals('draft',$docDay,$end,1,'%')['count'],0);
        actor('accountant');
    });
    test('Six-month trend includes zeros and reconciles real result',function()use($ledger,$end){
        $trend=(new \App\Services\AccountingWorkbench($ledger))->trends($end);same(count($trend),6);
        $last=$trend[substr($end,0,7)];same($last['income']-$last['expense'],14000);same($last['cash'],104000);
        same(array_values($trend)[0]['count'],0);
    });
    test('Close blocks unresolved drafts and missing closing cash reconciliation',function()use($ledger,$period,$unfinished){
        actor('finance_controller');rejects(fn()=>$ledger->closePeriod($period,['confirm'=>'1','close_note'=>'Reviewed']),'draft journals');
        $ledger->void($unfinished,review());
        rejects(fn()=>$ledger->closePeriod($period,['confirm'=>'1','close_note'=>'Reviewed']),'1000');
        same($ledger->period($period)['status'],'open');actor('accountant');
    });
    test('Later offsetting postings invalidate an approved reconciliation, including same-second events',function()use($ledger,$controls,$period,$docDay,$end){
        $a=$ledger->createManual(manual($docDay,[line('1010','1','','operating'),line('4000','','1')]));post($a);
        $b=$ledger->createManual(manual($docDay,[line('1010','','1','operating'),line('4000','1')]));post($b);
        same($ledger->balance(account('1010'),$end),90000);
        $review=(new \App\Services\AccountingCloseReview($ledger))->inspect($period);
        $bank=array_values(array_filter($review['cash'],fn($r)=>$r['code']==='1010'))[0];same($bank['ok'],false);
    });
    foreach(['1000','1010']as$cashCode){
        $closing=$controls->prepareReconciliation(token(['account_id'=>(string)account($cashCode),'as_of'=>$end,
            'statement'=>Input::minorText($ledger->balance(account($cashCode),$end)),'statement_reference'=>'CLOSE-'.$cashCode,
            'note'=>'Synthetic closing reconciliation','items'=>[]]));
        actor('finance_controller');$controls->reviewReconciliation($closing,true,['confirm'=>'1']);actor('accountant');
    }
    test('Shared close checklist passes and final close locks period',function()use($ledger,$period,$docDay){
        actor('finance_controller');$review=(new \App\Services\AccountingCloseReview($ledger))->inspect($period);same($review['ready'],true);
        $ledger->closePeriod($period,['confirm'=>'1','close_note'=>'Synthetic evidence-based close']);same($ledger->period($period)['status'],'closed');
        actor('accountant');rejects(fn()=>$ledger->createManual(manual($docDay,[line('1000','1','','operating'),line('4000','','1')])),'closed');
    });
    test('Custom-role migration is additive and repeatable on the tested database driver',function()use($db){
        $usersBefore=(int)$db->value('SELECT COUNT(*) FROM users');
        \App\Support\AccessRoles::migrate();\App\Support\AccessRoles::migrate();
        same(\App\Support\AccessRoles::ready(),true);same((int)$db->value('SELECT COUNT(*) FROM users'),$usersBefore);
    });
    test('Catalog Trash preserves live dependencies and original IDs on the native database driver',function()use($db,$stamp,$mysql){
        actor('admin');
        try{
            \App\Support\TrashMigration::migrate();\App\Support\TrashMigration::migrate();
            $trash=new \App\Services\TrashService();
            $medicine=$db->insert('medicines',['name'=>'Synthetic native trash','strength'=>'test','dosage_form'=>'other','unit'=>'unit','status'=>'active','reorder_level'=>1,...$stamp]);
            $idType=$mysql?'BIGINT UNSIGNED':'INTEGER';
            $db->raw("CREATE TABLE trash_native_ref (medicine_id $idType NOT NULL, FOREIGN KEY(medicine_id) REFERENCES medicines(id) ON DELETE CASCADE)".($mysql?' ENGINE=InnoDB':''));
            $db->execute('INSERT INTO trash_native_ref (medicine_id) VALUES (?)',[$medicine]);
            $input=['_version'=>'1','confirm'=>'1','reason'=>'Native synthetic trash'];
            rejects(fn()=>$trash->move('medicines',$medicine,$input),'referenced');
            same((int)$db->value('SELECT COUNT(*) FROM trash_native_ref WHERE medicine_id=?',[$medicine]),1);
            $db->raw('DROP TABLE trash_native_ref');
            $entry=$trash->move('medicines',$medicine,$input);
            same((int)$db->value('SELECT COUNT(*) FROM medicines WHERE id=?',[$medicine]),0);
            same($trash->restore($entry,['confirm'=>'1','reason'=>'Native restore'])['id'],$medicine);
            same((int)$db->value('SELECT record_version FROM medicines WHERE id=?',[$medicine]),2);
            same($trash->listing('restored','medicines',(string)$medicine,1)['rows'][0]['reason'],'Native synthetic trash');
        }finally{actor('accountant');}
    });
    test('Patient registry lifecycle is safe on the native database driver',function()use($db,$stamp){
        actor('admin');
        try{
            \App\Support\PatientRegistryMigration::migrate();\App\Support\PatientRegistryMigration::migrate();
            $registry=new \App\Services\PatientRegistry();$trash=new \App\Services\TrashService();
            $identity=['name'=>'Synthetic registry native','sex'=>'female','date_of_birth'=>'1990-01-01','birth_date_estimated'=>'exact','father_name'=>'Synthetic family','province'=>'Kabul','preferred_language'=>'Dari','consent_status'=>'not_recorded',...$stamp];
            $id=$db->insert('patients',['mrn'=>'NATIVE-PAT-REG',...$identity]);
            $input=['_version'=>'1','confirm'=>'1','reason'=>'Synthetic native archive'];
            same($registry->change($id,'archive',$input),$id);
            same(\App\Services\PatientRegistry::state($id)['state'],'archived');
            rejects(fn()=>$trash->move('patients',$id,array_replace($input,['_version'=>'2'])),'archived');
            same($registry->change($id,'reactivate',array_replace($input,['_version'=>'2'])),$id);
            $entry=$trash->move('patients',$id,array_replace($input,['_version'=>'3']));
            same((int)$db->value('SELECT COUNT(*) FROM patients WHERE id=?',[$id]),0);
            same($trash->restore($entry,['confirm'=>'1','reason'=>'Synthetic native restore'])['id'],$id);
            same($db->value('SELECT mrn FROM patients WHERE id=?',[$id]),'NATIVE-PAT-REG');
            same((int)$db->value('SELECT record_version FROM patients WHERE id=?',[$id]),4);
        }finally{actor('accountant');}
    });
    $reverse=$ledger->reverse($adjustment,token(['journal_date'=>$next,'evidence'=>'Subsequent-period reversal']));post($reverse);
    test('Reversal retains original and offsets in new period',function()use($ledger,$adjustment,$reverse,$end,$today,$reports,$start){same($ledger->journal($adjustment)['status'],'posted');same((int)$ledger->journal($reverse)['reversal_of'],$adjustment);same($ledger->balance(account('4000'),$end),-10000);same($ledger->balance(account('4000'),$today),0);same(metric($reports->trialBalance($start,$today),'Difference'),0);});
    test('All posted vouchers balance',fn()=>same((int)$db->value("SELECT COUNT(*) FROM (SELECT j.id FROM accounting_journals j JOIN accounting_journal_lines l ON l.journal_id=j.id WHERE j.status='posted' GROUP BY j.id HAVING SUM(l.debit_minor)<>SUM(l.credit_minor)) invalid"),0));
    test('Local assistant aggregates actual dates and appointment statuses on the native database',function()use($db,$patient,$dept,$users,$stamp){
        actor('admin');
        try{
            $day=date('Y-m-d');
            $db->insert('appointments',['patient_id'=>$patient,'doctor_id'=>$users['doctor'],'department_id'=>$dept,
                'starts_at'=>$day.' 09:00:00','ends_at'=>$day.' 09:30:00','duration_minutes'=>30,'status'=>'arrived',...$stamp]);
            $report=(new \App\Services\ReportAssistant())->generate('patients and appointments today');
            $metrics=array_column($report['metrics'],'total','key');
            same($metrics['patients'],(int)$db->value('SELECT COUNT(*) FROM patients WHERE created_at>=? AND created_at<?',[$day,date('Y-m-d',strtotime('+1 day'))]));
            same($metrics['appointments'],1);
            same(array_column($report['appointment_statuses'],'total','key')['arrived'],1);
            same(count($report['days']),1);
            actor('cashier');
            rejects(fn()=>(new \App\Services\ReportAssistant())->generate('patients and appointments today'),'permission');
        }finally{actor('accountant');}
    });
}catch(Throwable $e){$failed++;echo "FAIL finance workflow: ".$e->getMessage()."\n".$e->getTraceAsString()."\n";}
finally {if($file!==null)@unlink($file);}
echo "Finance domain: $passed passed; $failed failed (".($mysql?'MariaDB':'SQLite').").\n";
exit($failed?1:0);
