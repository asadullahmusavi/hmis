<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Services\{FinanceLedger,FinanceReports,FinanceAnalysis};
use App\Support\{Auth,Audit,Database,FinanceMigration,Validator,ValidationException,View};
final class FinanceController {
    private const REPORTS=['trial'=>'Trial balance','profit'=>'Income and expenditure statement','position'=>'Statement of financial position','cash'=>'Cash movement statement','ledger'=>'General ledger activity','budget'=>'Budget variance','receivables'=>'Patient receivables schedule']+FinanceAnalysis::REPORTS;
    public function handle(string $method,string $path):void{
        Auth::require('finance.view');
        if(!FinanceMigration::ready()){View::render('finance/setup',['title'=>'Finance setup','active'=>'finance']);return;}
        $db=Database::get();$ledger=new FinanceLedger();$reports=new FinanceReports();
        if($method==='POST'){
            try{
                switch($path){
                    case '/finance/draft':$id=$ledger->draft($_POST);redirect('/finance/journal/'.$id);
                    case '/finance/post':$ledger->post($this->id());break;
                    case '/finance/reverse':$id=$ledger->reverse($this->id(),$_POST);redirect('/finance/journal/'.$id);
                    case '/finance/import':$ledger->import(Validator::text($_POST,'source_type',30),$this->id());break;
                    case '/finance/close':$ledger->close(Validator::text($_POST,'period',7));break;
                    case '/finance/budget':$ledger->budget($_POST);break;
                    default:throw new ValidationException(['Unknown finance action.']);
                }
                $_SESSION['flash']='Accounting transaction recorded.';
            }catch(ValidationException $e){if(http_response_code()===403)throw $e;$_SESSION['errors']=$e->errors;}
            redirect('/finance');
        }
        if($method!=='GET')throw new ValidationException(['Method not allowed.']);
        $start=is_string($_GET['start']??null)?$_GET['start']:date('Y-m-01');
        $end=is_string($_GET['end']??null)?$_GET['end']:date('Y-m-d');
        if(preg_match('#^/finance/journal/(\d+)$#',$path,$m)){
            $journal=$db->one('SELECT * FROM finance_journals WHERE id=?',[(int)$m[1]]);if(!$journal){http_response_code(404);throw new ValidationException(['Journal not found.']);}
            $lines=$db->all('SELECT l.*,a.code,a.name FROM finance_lines l JOIN finance_accounts a ON a.id=l.account_id WHERE journal_id=? ORDER BY l.id',[$journal['id']]);
            Audit::log('view','finance_journals',(int)$journal['id']);
            if(($_GET['print']??'')==='1'){
                \App\Support\PrintCenter::show(\App\Services\PrintDocuments::journal($journal,true,$lines),['finance.view'],$path,(int)$journal['id'],['finance'=>true]);return;
            }
            View::render('finance/journal',compact('journal','lines')+['title'=>'Journal voucher','active'=>'finance']);return;
        }
        if($path==='/finance/report'){
            $type=is_string($_GET['type']??null)?$_GET['type']:'trial';
            if(!isset(self::REPORTS[$type]))throw new ValidationException(['Unknown report.']);
            $report=$reports->report($type,$start,$end);Audit::log('report','finance');
            if(($_GET['export']??'')==='csv'){
                header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="finance-'.$type.'.csv"');
                $out=fopen('php://output','w');fputcsv($out,$report['headers'],',','"','');
                foreach($report['rows'] as $row)fputcsv($out,array_map(static fn($v)=>preg_match('/^[=\-+@\t\r]/',(string)$v)?"'".$v:$v,$row),',','"','');
                foreach($report['totals'] as $label=>$v)fputcsv($out,[$label,$v],',','"','');fclose($out);return;
            }
            if(($_GET['print']??'')==='1'){
                \App\Support\PrintCenter::show(\App\Services\PrintDocuments::legacy($report,self::REPORTS[$type],$start,$end,$type),['finance.view'],
                    '/finance/report?'.http_build_query(compact('type','start','end')),null,['finance'=>true,'report'=>$type,'start'=>$start,'end'=>$end]);return;
            }
            View::render('finance/report',compact('report','type','start','end')+['reportTitle'=>self::REPORTS[$type],'reportTypes'=>self::REPORTS,'title'=>self::REPORTS[$type],'active'=>'finance']);return;
        }
        if($path!=='/finance'){http_response_code(404);throw new ValidationException(['Unknown finance page.']);}
        $accounts=$ledger->accounts();$journals=$db->all('SELECT * FROM finance_journals ORDER BY id DESC LIMIT 100');$periods=$db->all('SELECT * FROM finance_periods ORDER BY period_key DESC LIMIT 24');$unposted=$reports->unposted();$reportTypes=self::REPORTS;$summary=$reports->report('analysis',$start,$end);
        View::render('finance/index',compact('accounts','journals','periods','unposted','reportTypes','start','end','summary')+['title'=>'Finance & accounting','active'=>'finance']);
    }
    private function id():int{$id=$_POST['id']??null;if(!is_string($id)||!ctype_digit($id)||(int)$id<1)throw new ValidationException(['Invalid record ID.']);return (int)$id;}
}
