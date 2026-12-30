<?php
declare(strict_types=1);

use App\Support\{Database,AccountingMigrator,AccountingInput as Input,Security};
use App\Services\{HospitalService,AccountingLedger,AccountingSources,AccountingPayables,AccountingControls};

/**
 * Explicit, one-time fictional finance scenario. Never run automatically.
 * New source records only; use the actual operational and accounting services
 * so invoices, settlements, ledgers, audit events and budgets remain consistent.
 */
final class DemoFinance2030
{
    private const PREFIX = 'demo.finance2030.';
    private const EVIDENCE = 'FICTIONAL 2030 TRAINING SCENARIO. Simulated evidence only; not an actual transaction or human review.';
    private const ROLES = ['cashier','manager','accountant','finance_controller'];

    public static function assertLocal(): void
    {
        if (PHP_SAPI !== 'cli' || !in_array(env('APP_ENV'), ['local','testing'], true) || env('DEMO_MODE') !== 'true') {
            throw new RuntimeException('Requires CLI, APP_ENV=local (or isolated testing), and DEMO_MODE=true.');
        }
        if (env('DB_DRIVER','mysql') === 'mysql' && !in_array(env('DB_HOST','127.0.0.1'), ['127.0.0.1','localhost','::1'], true)) {
            throw new RuntimeException('Synthetic finance entries are restricted to a local database.');
        }
        if (env('DB_DRIVER','mysql') !== 'mysql' && env('APP_ENV') !== 'testing') {
            throw new RuntimeException('Use local MySQL/MariaDB; SQLite is supported only by isolated tests.');
        }
    }

    public static function check(): array
    {
        self::assertLocal();
        $db=Database::get();
        if ((int)$db->value('SELECT COUNT(*) FROM patients WHERE is_demo IS NULL OR is_demo<>1') !== 0) {
            throw new RuntimeException('Non-training patients exist. No synthetic finance entries may be added.');
        }
        $patients=$db->all("SELECT id FROM patients WHERE is_demo=1 AND mrn LIKE 'DEMO-%' ORDER BY id LIMIT 64");
        if (!$patients) throw new RuntimeException('No original synthetic DEMO patients found. Install a separate demo workspace first.');
        $actors=$db->all("SELECT email,active FROM users WHERE email LIKE 'demo.finance2030.%@example.test'");
        if ($actors) {
            $expected=array_map(static fn($r)=>self::PREFIX.$r.'@example.test',self::ROLES);
            $actual=array_column($actors,'email');
            sort($expected);sort($actual);
            if ($actual!==$expected || array_sum(array_column($actors,'active'))!==0) {
                throw new RuntimeException('The training batch marker is incomplete or active. Inspect the demo workspace before proceeding.');
            }
            return ['patients'=>$patients,'seeded'=>true];
        }
        return ['patients'=>$patients,'seeded'=>false];
    }

    public static function run(): array
    {
        self::assertLocal();
        if (self::check()['seeded']) return ['already_seeded'=>true];
        if (!AccountingMigrator::ready()) throw new RuntimeException('Explicitly activate the accounting schema before seeding.');
        $db=Database::get();
        $previousSession=$_SESSION??[];
        try {
            return $db->transaction(function() use($db): array {
                // Serialize against other ledger writers. All DML is one transaction.
                $db->one('SELECT id FROM accounting_settings WHERE id=1'.$db->lock());
                // Serialize against patient creation before checking the training gate.
                $db->one('SELECT version FROM schema_migrations WHERE version=?'.$db->lock(),['001_initial']);
                $check=self::check();
                if($check['seeded'])return ['already_seeded'=>true];
                $patients=array_map('intval',array_column($check['patients'],'id'));
                $actors=[];
                foreach(self::ROLES as $role) {
                    $actors[$role]=$db->insert('users',[
                        'name'=>'2030 synthetic '.str_replace('_',' ',$role),
                        'email'=>self::PREFIX.$role.'@example.test',
                        'password_hash'=>password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT),
                        'role'=>$role,'active'=>1,'must_change_password'=>1,'created_at'=>now(),'updated_at'=>now(),
                    ]);
                }
                $actor=static function(string $role)use($actors):void {
                    $_SESSION['user_id']=$actors[$role];$_SESSION['auth_version']=1;
                };
                $token=static fn(array $input=[]):array=>['_request_key'=>Security::requestKey(),...$input];
                $review=['confirm'=>'1','review_note'=>self::EVIDENCE];
                $ledger=new AccountingLedger();$sources=new AccountingSources($ledger);
                $payables=new AccountingPayables($ledger);$controls=new AccountingControls($ledger);
                $hospital=new HospitalService();
                $account=static fn(string $code):string=>(string)$ledger->accountCode($code)['id'];
                $post=static function(int $id)use($actor,$ledger,$review):void {
                    $actor('finance_controller');$ledger->post($id,$review);$actor('accountant');
                };

                // Six real calendar months, oldest first; no future or closed-period posting.
                $today=date('Y-m-d');$current=new DateTimeImmutable('first day of this month');
                $months=[];$skipped=[];
                $actor('finance_controller');
                for($offset=5;$offset>=0;$offset--){
                    $month=$current->modify('-'.$offset.' months');
                    $start=$month->format('Y-m-01');$end=$month->format('Y-m-t');
                    $day=min($month->modify('+11 days')->format('Y-m-d'),$today);
                    $period=$db->one('SELECT id,status FROM accounting_periods WHERE starts_on<=? AND ends_on>=?',[$day,$day]);
                    if(!$period){
                        if($db->value('SELECT id FROM accounting_periods WHERE starts_on<=? AND ends_on>=?',[$end,$start])){
                            $skipped[]=$month->format('Y-m').' (partial overlapping period)';continue;
                        }
                        $id=$ledger->createPeriod(['label'=>'Training 2030 '.$month->format('Y-m'),'starts_on'=>$start,'ends_on'=>$end]);
                        $period=['id'=>$id,'status'=>'open'];
                    }
                    if($period['status']!=='open'){$skipped[]=$month->format('Y-m').' (closed period)';continue;}
                    $months[]=['day'=>$day,'label'=>$month->format('Ym'),'period_id'=>(int)$period['id']];
                }
                if(!$months)throw new RuntimeException('No available open accounting periods. No training data was added.');

                // Separate, explicitly named catalog and supplier; no existing prices changed.
                $actor('manager');$catalog=[];
                foreach([
                    ['Consultation','350.00','4010'],
                    ['Ward accommodation','1250.00','4020'],
                    ['Laboratory service','550.00','4030'],
                    ['Imaging service','900.00','4040'],
                    ['Pharmacy service','850.00','4050'],
                    ['Specialist service','1500.00','4060'],
                ]as[$name,$price,$code]){
                    $id=$hospital->save('services',$token(['name'=>'[2030 TRAINING] '.$name,'price'=>$price,'status'=>'active']));
                    $catalog[]=['id'=>$id,'code'=>$code];
                }
                $supplier=$hospital->save('suppliers',$token(['name'=>'[2030 TRAINING] Fictional supplier','address'=>'Synthetic accounting scenario; not a real supplier.','status'=>'active']));
                $counts=['months'=>count($months),'invoices'=>0,'payments'=>0,'expenses'=>0,'supplier_bills'=>0,'supplier_payments'=>0,'budgets'=>0,'journals'=>0,'skipped_months'=>$skipped];

                // A synthetic capital contribution is a financing movement, never service income.
                $actor('accountant');
                $post($ledger->createManual($token([
                    'kind'=>'manual','journal_date'=>$months[0]['day'],'description'=>'[2030 TRAINING] Fictional capital contribution',
                    'reference'=>'DEMO2030-CAPITAL','evidence'=>self::EVIDENCE,
                    'lines'=>[
                        ['account_id'=>$account('1010'),'debit'=>'50000.00','cash_class'=>'financing'],
                        ['account_id'=>$account('3000'),'credit'=>'50000.00'],
                    ],
                ])));
                $counts['journals']++;
                foreach($months as $i=>$month) {
                    $day=$month['day'];$tag='DEMO2030-'.$month['label'];
                    // Four paid, two partial, two unpaid in every included month.
                    for($n=0;$n<8;$n++){
                        $service=$catalog[($n+$i)%count($catalog)];
                        $actor('cashier');
                        $invoice=$hospital->save('invoices',$token([
                            'patient_id'=>(string)$patients[($i*8+$n)%count($patients)],
                            'items'=>[['service_id'=>(string)$service['id'],'quantity'=>(string)(1+($i+$n)%3)]],
                            'discount'=>'0',
                        ]));
                        // Only this newly created, explicitly fictional source is backdated.
                        // The ledger and audit creation/review timestamps remain actual timestamps.
                        $db->update('invoices',$invoice,['number'=>$tag.'-I'.($n+1),'created_at'=>$day.' 09:00:00']);
                        $total=(int)$db->value('SELECT total_minor FROM invoices WHERE id=?',[$invoice]);
                        $actor('accountant');
                        $post($sources->prepare('invoice',$invoice,$token(['confirm'=>'1','evidence'=>self::EVIDENCE,'treatment'=>'earned','revenue_code'=>$service['code']])));
                        $counts['invoices']++;$counts['journals']++;
                        if($n<6){
                            $paid=$n<4?$total:intdiv($total,2);
                            $actor('cashier');
                            $payment=$hospital->save('payments',$token([
                                'invoice_id'=>(string)$invoice,'amount'=>Input::minorText($paid),
                                'method'=>['cash','bank_transfer','mobile_money'][$n%3],
                                'reference'=>$tag.'-R'.($n+1),
                            ]));
                            $db->update('payments',$payment,['receipt_number'=>$tag.'-R'.($n+1),'created_at'=>$day.' 10:00:00']);
                            $actor('accountant');
                            $post($sources->prepare('payment',$payment,$token(['confirm'=>'1','evidence'=>self::EVIDENCE])));
                            $counts['payments']++;$counts['journals']++;
                        }
                    }
                    foreach([
                        ['salary','5100',2200+130*$i,'bank'],
                        ['utilities','5210',650+85*$i,'cash'],
                        ['maintenance','5230',500+40*$i,'accrued'],
                    ]as[$category,$code,$amount,$settlement]){
                        $actor('manager');
                        $expense=$hospital->save('expenses',$token([
                            'category'=>$category,'description'=>'[2030 TRAINING] '.$category,
                            'amount'=>(string)$amount,'spent_on'=>$day,'reference'=>$tag.'-'.$category,
                        ]));
                        $actor('accountant');
                        $input=['confirm'=>'1','evidence'=>self::EVIDENCE,'expense_account_id'=>$account($code),'settlement'=>$settlement];
                        if($settlement!=='accrued')$input['cash_class']='operating';
                        $post($sources->prepare('expense',$expense,$token($input)));
                        $counts['expenses']++;$counts['journals']++;
                    }
                    // Supplier liability and independent settlement; no fake GL balance updates.
                    $amount=1800+200*$i;
                    $actor('accountant');
                    $bill=$payables->prepareBill($token([
                        'supplier_id'=>(string)$supplier,'document_number'=>$tag.'-BILL',
                        'journal_date'=>$day,'due_date'=>(new DateTimeImmutable($day))->modify('+30 days')->format('Y-m-d'),
                        'description'=>'[2030 TRAINING] Fictional clinical supplies','evidence'=>self::EVIDENCE,'confirm'=>'1',
                        'allocations'=>[['account_id'=>$account('5010'),'amount'=>(string)$amount]],
                    ]));
                    $post((int)$payables->bill($bill)['journal_id']);
                    $counts['supplier_bills']++;$counts['journals']++;
                    if($i%3!==0){
                        $payment=$payables->preparePayment($bill,$token([
                            'journal_date'=>$day,'amount'=>(string)($i%2?$amount:intdiv($amount,2)),
                            'reference'=>$tag.'-BILL-PAY','evidence'=>self::EVIDENCE,
                            'cash_account_id'=>$account('1010'),'cash_class'=>'operating','confirm'=>'1',
                        ]));
                        $post($payment);$counts['supplier_payments']++;$counts['journals']++;
                    }
                    // Respect existing budgets: never revise or overwrite any existing version.
                    foreach(['4010'=>'5000','5100'=>'3000','5210'=>'1000']as$code=>$amount){
                        $accountId=$account((string)$code);
                        if($db->value('SELECT id FROM accounting_budget_versions WHERE period_id=? AND account_id=?',[$month['period_id'],$accountId]))continue;
                        $actor('accountant');
                        $budget=$controls->prepareBudget($token(['period_id'=>(string)$month['period_id'],'account_id'=>$accountId,'amount'=>$amount,'note'=>self::EVIDENCE]));
                        $actor('finance_controller');$controls->reviewBudget($budget,true,['confirm'=>'1']);
                        $counts['budgets']++;
                    }
                }
                // Simulated actors never become usable login accounts. Their audit identities
                // remain as provenance; no existing user credentials or permissions changed.
                foreach($actors as$id)$db->update('users',$id,['active'=>0,'updated_at'=>now()]);
                return $counts;
            });
        } finally { $_SESSION=$previousSession; }
    }
}
