<?php
declare(strict_types=1);
namespace App\Services;
use App\Support\{Auth,AccountingInput as Input,Validator,ValidationException};

/** Operational finance queues and trends, always derived from real ledger records. */
final class AccountingWorkbench {
    public function __construct(private AccountingLedger $ledger){}
    public function inbox(array $input): array {
        $this->ledger->requireReady();$db=$this->ledger->database();
        $type=Input::choice($input['type']??'all',['all','journal','budget','reconciliation'],'queue');
        $scope=Input::choice($input['scope']??(Auth::can('accounting.post')?'others':'mine'),['all','mine','others'],'ownership');
        $q=Validator::text($input,'q',100,false)??'';
        $union="SELECT j.id,'journal' AS queue,j.number AS reference,j.description,j.journal_date AS work_date,j.prepared_at,j.prepared_by,
                  COALESCE((SELECT SUM(debit_minor) FROM accounting_journal_lines WHERE journal_id=j.id),0) AS amount
                FROM accounting_journals j WHERE j.status='draft'
                UNION ALL SELECT b.id,'budget',a.code,b.note,p.ends_on,b.prepared_at,b.prepared_by,b.amount_minor
                FROM accounting_budget_versions b JOIN accounting_accounts a ON a.id=b.account_id JOIN accounting_periods p ON p.id=b.period_id WHERE b.status='draft'
                UNION ALL SELECT r.id,'reconciliation',a.code,r.statement_reference,r.as_of,r.prepared_at,r.prepared_by,r.book_minor
                FROM accounting_reconciliations r JOIN accounting_accounts a ON a.id=r.account_id WHERE r.status='draft'";
        $counts=['journal'=>0,'budget'=>0,'reconciliation'=>0];
        foreach($db->all('SELECT queue,COUNT(*) AS n FROM ('.$union.') work GROUP BY queue')as$row)$counts[$row['queue']]=(int)$row['n'];
        $where=['1=1'];$params=[];
        if($type!=='all'){$where[]='w.queue=?';$params[]=$type;}
        if($scope!=='all'){$where[]='w.prepared_by'.($scope==='mine'?'=':'<>').'?';$params[]=Auth::id();}
        if($q!==''){$where[]="(w.reference LIKE ? ESCAPE '!' OR w.description LIKE ? ESCAPE '!')";$like='%'.str_replace(['!','%','_'],['!!','!%','!_'],$q).'%';$params[]=$like;$params[]=$like;}
        $sql=' FROM ('.$union.') w JOIN users u ON u.id=w.prepared_by WHERE '.implode(' AND ',$where);
        $count=(int)$db->value('SELECT COUNT(*)'.$sql,$params);$page=min(Input::page($input['page']??null),max(1,(int)ceil($count/25)));
        $rows=$db->all('SELECT w.*,u.name AS prepared_name'.$sql.' ORDER BY w.prepared_at,w.queue,w.id LIMIT 25 OFFSET '.(($page-1)*25),$params);
        foreach($rows as&$row){
            $row['url']=match($row['queue']){'journal'=>'/accounting/journals/'.$row['id'],'budget'=>'/accounting/budgets#budget-'.$row['id'],default=>'/accounting/reconciliations/'.$row['id']};
            $row['age']=max(0,(int)(new \DateTimeImmutable(substr($row['prepared_at'],0,10)))->diff(new \DateTimeImmutable(date('Y-m-d')))->format('%r%a'));
        }unset($row);
        return compact('rows','counts','count','page','type','scope','q');
    }
    public function trends(string $end): array {
        $this->ledger->requireReady();Input::date($end);
        $first=(new \DateTimeImmutable(substr($end,0,7).'-01'))->modify('-5 months');
        $months=[];
        for($i=0;$i<6;$i++)$months[$first->modify('+'.$i.' months')->format('Y-m')]=['income'=>0,'expense'=>0,'cash'=>0,'count'=>0];
        $db=$this->ledger->database();
        foreach($db->all("SELECT SUBSTR(j.journal_date,1,7) AS month_key,a.section,a.is_cash,SUM(l.debit_minor-l.credit_minor) AS net FROM accounting_journals j JOIN accounting_journal_lines l ON l.journal_id=j.id JOIN accounting_accounts a ON a.id=l.account_id WHERE j.status='posted' AND j.journal_date BETWEEN ? AND ? GROUP BY SUBSTR(j.journal_date,1,7),a.section,a.is_cash",[$first->format('Y-m-d'),$end])as$row){
            $key=$row['month_key'];$n=(int)$row['net'];
            if(Input::isIncome($row['section']))$months[$key]['income']-=$n;
            if(Input::isExpense($row['section']))$months[$key]['expense']+=$n;
            if((int)$row['is_cash'])$months[$key]['cash']+=$n;
        }
        foreach($db->all("SELECT SUBSTR(journal_date,1,7) AS month_key,COUNT(*) AS n FROM accounting_journals WHERE status='posted' AND journal_date BETWEEN ? AND ? GROUP BY SUBSTR(journal_date,1,7)",[$first->format('Y-m-d'),$end])as$row)$months[$row['month_key']]['count']=(int)$row['n'];
        return $months;
    }
}
