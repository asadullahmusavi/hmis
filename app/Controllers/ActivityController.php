<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Services\ActivityLog;
use App\Support\{Audit,AccountingCsv,View,ValidationException};
final class ActivityController {
    public function index(): void {
        $export=$_GET['export']??'';
        if(!is_string($export)||!in_array($export,['','csv'],true))throw new ValidationException(['Unknown activity export format.']);
        $data=(new ActivityLog())->search($_GET,$export==='csv');
        if($export==='csv'){
            Audit::log('export_activity','audit_logs');
            header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="hmis-activity.csv"');
            $out=fopen('php://output','w');fputcsv($out,['ID','Kabul time','Actor','Action','Entity','Record','Changed fields / access details','IP'],',','"','');
            foreach($data['rows']as$r)fputcsv($out,array_map([AccountingCsv::class,'safeText'],[(string)$r['id'],$r['created_at'],$r['actor_name']??'System / unauthenticated',$r['action'],$r['entity'],(string)($r['entity_id']??''),ActivityLog::details($r['field_names']),$r['ip_address']]),',','"','');
            fclose($out);return;
        }
        View::render('access/activity',$data+['title'=>'Activity & audit log','active'=>'audit']);
    }
}
