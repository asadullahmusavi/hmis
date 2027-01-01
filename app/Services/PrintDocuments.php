<?php
declare(strict_types=1);
namespace App\Services;

use App\Support\{Auth,Database,PrintSettings,AccountingInput as Amount,ValidationException};

/**
 * Explicit source projections. No arbitrary table/field selectors, no
 * raw HTML, no decrypted identifiers, no invented signature or diagnosis.
 * Accounting papers reuse the existing report service's typed cells.
 */
final class PrintDocuments
{
    public const RECORDS=[
        'invoice'=>['invoices','invoices'],'receipt'=>['payments','payments'],
        'prescription'=>['prescriptions','prescriptions'],'lab'=>['labs','lab_orders'],
        'imaging'=>['radiology','radiology_orders'],'admission'=>['admissions','admissions'],
        'patient'=>['patients','patients'],'vitals'=>['vitals','vitals'],'encounter'=>['encounters','encounters'],
    ];
    private static function amount(mixed $minor):string{return Amount::display((int)$minor).' AFN';}
    private static function text(mixed $value):string{return $value===null||$value===''?'Not recorded':(string)$value;}
    private static function state(mixed $value):string{return ucwords(str_replace('_',' ',self::text($value)));}
    private static function base(string $kind,string $title,string $reference,string $status):array
    {
        return compact('kind','title','reference','status')+['meta'=>[],'sections'=>[],'totals'=>[],'notes'=>[],'signatures'=>[]];
    }
    public static function table(string $title,array $headers,array $rows,array $numeric=[]):array
    {
        return compact('title','headers','rows','numeric');
    }
    private static function paragraph(string $title,mixed $text):array{return ['title'=>$title,'text'=>self::text($text)];}
    private static function userName(mixed $id):string
    {
        return self::text($id?Database::get()->value('SELECT name FROM users WHERE id=?',[$id]):null);
    }
    private static function patient(mixed $id):array
    {
        $p=$id?Database::get()->one('SELECT name,mrn,date_of_birth,sex,birth_date_estimated,is_demo FROM patients WHERE id=?',[$id]):null;
        if(!$p)return ['Patient'=>'Not recorded'];
        return ['Patient'=>$p['name'],'Medical record number'=>$p['mrn'],'Sex'=>self::state($p['sex']),
            'Date of birth'=>self::text($p['date_of_birth']).($p['date_of_birth']&&$p['birth_date_estimated']==='estimated'?' (estimated)':'')]
            +((int)$p['is_demo']?['Record classification'=>'Synthetic training record']:[]);
    }
    public static function record(string $kind,int $id):array
    {
        if(!isset(self::RECORDS[$kind])){http_response_code(404);throw new ValidationException(['Unknown printable record.']);}
        [$module,$table]=self::RECORDS[$kind];$permission=$module.'.view';Auth::require($permission);
        $db=Database::get();
        return $db->transaction(function()use($db,$kind,$id,$module,$table,$permission):array{
            $row=(new HospitalService())->get($module,$id);
            $doc=self::base($kind,PrintSettings::TYPES[$kind],'#'.$id,self::state($row['status']??'Recorded'));
            $doc['meta']=['Recorded at'=>$row['created_at'],'Source version'=>(string)$row['record_version']];
            $patientId=$kind==='patient'?$id:($row['patient_id']??null);
            if($patientId){
                $patient=self::patient($patientId);
                if($kind==='invoice')$patient=array_intersect_key($patient,array_flip(['Patient','Medical record number','Record classification']));
                $doc['meta']=$patient+$doc['meta'];
            }
            if(isset($doc['meta']['Record classification']))$doc['notes'][]='Synthetic training record; not for real clinical or financial use.';
            switch($kind){
                case 'invoice':
                    $doc['reference']=$row['number'];$items=$db->all('SELECT description,quantity,unit_price_minor,total_minor FROM invoice_items WHERE invoice_id=? ORDER BY id',[$id]);
                    $doc['sections'][]=self::table('Itemized services',['Service / description','Quantity','Unit price','Line total'],array_map(static fn($r)=>[$r['description'],$r['quantity'],self::amount($r['unit_price_minor']),self::amount($r['total_minor'])],$items),[1,2,3]);
                    $doc['totals']=['Subtotal'=>self::amount($row['subtotal_minor']),'Discount'=>self::amount($row['discount_minor']),'Invoice total'=>self::amount($row['total_minor']),'Recorded payments'=>self::amount($row['paid_minor']),'Outstanding balance'=>self::amount((int)$row['total_minor']-(int)$row['paid_minor'])];
                    $doc['notes'][]='Operational invoice, not an accounting voucher. Payment status reflects the source record at preview time.';
                    if($row['status']==='void')$doc['notes'][]='VOID — not a request for payment.';
                    $doc['signatures']=['Issued by'=>self::userName($row['created_by']),'Received by'=>''];break;
                case 'receipt':
                    $doc['reference']=$row['receipt_number'];$invoice=$db->one('SELECT number,patient_id,status FROM invoices WHERE id=?',[$row['invoice_id']]);
                    // A receipt references the billed patient; no unrelated invoice balance or clinical data.
                    $doc['meta']=['Invoice'=>$invoice['number']??'Not recorded','Received at'=>$row['created_at'],'Method'=>self::state($row['method']),'Payment reference'=>self::text($row['reference']),'Received by'=>self::userName($row['created_by']),'Source version'=>(string)$row['record_version']];
                    if($invoice){
                        if(Auth::can('patients.view')){
                            $p=self::patient($invoice['patient_id']);$doc['meta']=['Patient'=>$p['Patient'],'Medical record number'=>$p['Medical record number']??'Not recorded']+$doc['meta'];
                            if(isset($p['Record classification']))$doc['notes'][]='Synthetic training record.';
                        }
                        if($invoice['status']==='void')$doc['notes'][]='Linked invoice is marked void. Review the original records.';
                    }
                    $doc['totals']=['Amount received'=>self::amount($row['amount_minor'])];
                    $doc['notes'][]='Copy of recorded receipt; not a new payment or proof of bank settlement.';
                    $doc['signatures']=['Received by'=>self::userName($row['created_by'])];break;
                case 'prescription':
                    $medicine=$db->one('SELECT name,strength,dosage_form,unit FROM medicines WHERE id=?',[$row['medicine_id']]);
                    $doc['meta']+=['Prescriber'=>self::userName($row['prescriber_id']),'Encounter'=>'#'.$row['encounter_id']];
                    $doc['sections'][]=self::table('Prescribed medicine',['Medicine','Strength','Form / unit','Quantity'],[[$medicine['name']??'Not recorded',$medicine['strength']??'Not recorded',implode(' / ',array_filter([$medicine['dosage_form']??null,$medicine['unit']??null])),$row['quantity']]],[3]);
                    $doc['sections'][]=self::paragraph('Prescriber’s recorded instructions',$row['instructions']);
                    $doc['notes'][]='Instructions are reproduced from the stored prescription. No dose, frequency, duration or substitution is generated.';
                    if($row['status']!=='prescribed')$doc['notes'][]='Recorded status: '.self::state($row['status']).'. This copy does not authorize repeat dispensing.';
                    $doc['signatures']=['Recorded prescriber'=>self::userName($row['prescriber_id']),'Dispensing review'=>''];break;
                case 'lab':case 'imaging':
                    $isLab=$kind==='lab';$doc['title']=$isLab?'Laboratory report':'Imaging report';
                    $doc['meta']+=['Requested '.($isLab?'test':'study')=>$row[$isLab?'test_name':'study'],
                        $isLab?'Specimen':'Modality'=>$row[$isLab?'specimen':'modality'],'Priority'=>self::state($row['priority']),
                        'Result entered by'=>self::userName($row['resulted_by']),'Released by'=>self::userName($row['released_by']),'Released at'=>self::text($row['released_at'])];
                    if($row['status']==='released'){
                        $doc['sections'][]=self::paragraph('Released findings',$row['result_text']);
                        if($isLab)$doc['meta']+=['Units'=>self::text($row['units']),'Entered reference range'=>self::text($row['reference_range']),'Recorded flag'=>self::state($row['result_flag'])];
                    } else {
                        $doc['title']='Diagnostic order / unreleased report';
                        $doc['notes'][]='NOT RELEASED — preliminary result text is omitted from this print copy. Use the authorized source review workflow.';
                    }
                    $doc['signatures']=['Recorded reviewer'=>self::userName($row['released_by'])];break;
                case 'admission':
                    $doc['title']=$row['status']==='discharged'?'Discharge summary':'Admission record';
                    $doc['meta']+=['Attending clinician'=>self::userName($row['doctor_id']),'Admitted at'=>$row['admitted_at'],'Discharged at'=>self::text($row['discharged_at'])];
                    $doc['sections'][]=self::paragraph('Reason for admission',$row['reason']);
                    if($row['status']==='discharged')$doc['sections'][]=self::paragraph('Recorded discharge summary',$row['discharge_summary']);
                    else $doc['notes'][]='Not a discharge certificate. The source admission is not recorded as discharged.';
                    $doc['signatures']=['Attending clinician'=>self::userName($row['doctor_id'])];break;
                case 'patient':
                    $doc['status']='Identity record';
                    $doc['meta']+=['Preferred language'=>$row['preferred_language'],'Consent status'=>self::state($row['consent_status'])];
                    $doc['notes'][]='Minimum patient identification copy; does not disclose national ID, contact details, diagnosis or clinical history.';break;
                case 'vitals':
                    $doc['meta']+=['Measured at'=>$row['recorded_at'],'Recorded by'=>self::userName($row['created_by'])];
                    $labels=['temperature_c'=>'Temperature (°C)','pulse_bpm'=>'Pulse (bpm)','respirations'=>'Respirations (/min)','systolic'=>'Systolic (mmHg)','diastolic'=>'Diastolic (mmHg)','spo2'=>'SpO₂ (%)','weight_kg'=>'Weight (kg)','height_cm'=>'Height (cm)'];
                    $entries=[];foreach($labels as $key=>$label)$entries[]=[$label,self::text($row[$key])];
                    $doc['sections'][]=self::table('Recorded observations',['Observation','Value'],$entries,[1]);
                    if($row['notes'])$doc['sections'][]=self::paragraph('Measurement notes',$row['notes']);
                    $doc['notes'][]='Values are recorded observations, not automatically interpreted as normal or abnormal.';break;
                case 'encounter':
                    $doc['meta']+=['Clinician'=>self::userName($row['clinician_id']),'Encounter type'=>self::state($row['kind']),'Signed at'=>self::text($row['signed_at']),'Signed by'=>self::userName($row['signed_by'])];
                    if(!empty($row['visit_started_at']))$doc['meta']['Visit date and time']=$row['visit_started_at'];
                    if(!empty($row['follow_up_date']))$doc['meta']['Follow-up date']=$row['follow_up_date'];
                    foreach(['chief_complaint'=>'Chief complaint','diagnosis'=>'Documented diagnosis','clinical_notes'=>'Clinical notes'] as $k=>$label)$doc['sections'][]=self::paragraph($label,$row[$k]);
                    if($row['status']!=='signed')$doc['notes'][]='UNSIGNED — not a finalized clinical encounter.';
                    $doc['signatures']=['Recorded clinician'=>self::userName($row['clinician_id'])];break;
            }
            $back='/modules/'.$module.'/'.$id;
            $permissions=[$permission];
            if($kind==='receipt'&&isset($doc['meta']['Patient']))$permissions[]='patients.view';
            $scope=['version'=>(string)$row['record_version']];
            $guard=[$table,$id,$row['record_version']];
            return compact('doc','permissions','back','id','scope','guard');
        });
    }

    public static function operational(array $rows,string $start,string $end):array
    {
        $d=self::base('report','Hospital summary report',$start.' — '.$end,'Management information');
        $d['meta']=['Reporting period'=>$start.' through '.$end,'Basis'=>'Recorded operational registers; Kabul dates'];
        $d['sections'][]=self::table('Recorded totals',['Metric','Value'],array_map(static fn($r)=>[$r['Metric'],$r['Value']],$rows),[1]);
        $d['notes'][]='Operational summaries are not audited financial statements. Collections use payment dates; invoices use issue dates.';
        $d['signatures']=['Prepared for review'=>Auth::user()['name'],'Independent reviewer'=>''];return $d;
    }
    public static function accounting(array $paper):array
    {
        $d=self::base('finance-report',$paper['title'],$paper['key'],'Unaudited management working paper');
        $d['meta']=['Reporting period'=>$paper['start'].' through '.$paper['end'],'Report generated at'=>$paper['generated_at'],'Basis'=>'Posted ledger unless explicitly described as operational','Currency'=>'AFN'];
        if(isset($paper['pagination']))$d['meta']['Scope']='Report page '.$paper['pagination']['page'].' of '.$paper['pagination']['pages'].' · '.$paper['pagination']['count'].' records across all pages';
        if($paper['description'])$d['sections'][]=self::paragraph('Report basis',$paper['description']);
        foreach($paper['metrics'] as $m)$d['totals'][$m['label']]=$m['type']==='money'?self::amount($m['value']):self::text($m['value']);
        foreach($paper['tables'] as $table){
            $headers=array_column($table['columns'],'label');$numeric=[];$rows=[];
            foreach($table['columns'] as $i=>$column)if($column['type']==='money')$numeric[]=$i;
            foreach($table['rows'] as $r){
                $cells=[];foreach($table['columns'] as $i=>$column){$v=$r['cells'][$i]??null;$cells[]=$v===null?'—':($column['type']==='money'?Amount::display((int)$v):(string)$v);}
                $rows[]=$cells;
            }
            $d['sections'][]=self::table($table['name'],$headers,$rows,$numeric);
        }
        $d['notes']=$paper['notes'];$d['notes'][]='No audit opinion or statutory compliance is implied.';
        if(isset($paper['pagination']))$d['notes'][]='Only the displayed report page is included. Open the other pages or use the existing authorized CSV export for the wider report.';
        $d['signatures']=['Prepared for review'=>Auth::user()['name'],'Independent reviewer'=>''];return $d;
    }
    public static function legacy(array $report,string $title,string $start,string $end,string $type):array
    {
        $d=self::base('finance-report',$title,$type,'Unaudited management information');
        $d['meta']=['Reporting period'=>$start.' through '.$end,'Currency'=>'AFN','Basis'=>'Legacy finance ledger'];
        $d['sections'][]=self::table('Report figures',$report['headers'],$report['rows']);
        $d['totals']=$report['totals'];$d['notes']=$report['notes'];$d['notes'][]='Ledger reports exclude unposted sources.';
        $d['signatures']=['Prepared for review'=>Auth::user()['name'],'Independent reviewer'=>''];return $d;
    }
    public static function journal(array $j,bool $legacy=false,array $lines=[]):array
    {
        $d=self::base('journal','Journal voucher',(string)($legacy?$j['reference']:$j['number']),self::state($j['status']));
        $d['meta']=['Posting date'=>$j['journal_date'],'Prepared by'=>$legacy?self::userName($j['created_by']):$j['prepared_name'],'Posted by'=>$legacy?self::userName($j['posted_by']):self::text($j['posted_name']),'Description'=>$legacy?$j['memo']:$j['description'],'Currency'=>'AFN'];
        if(!$legacy){$lines=$j['lines'];$d['meta']+=['Accounting period'=>$j['period_label'],'Reference'=>self::text($j['reference'])];}
        $rows=[];$dr=$cr=0;
        foreach($lines as $line){$dr+=(int)$line['debit_minor'];$cr+=(int)$line['credit_minor'];$rows[]=[$line['code'].' · '.($legacy?$line['name']:$line['account_name']),$legacy?self::text($line['description']):self::text($line['memo']),self::amount($line['debit_minor']),self::amount($line['credit_minor'])];}
        $d['sections'][]=self::table('Journal lines',['Account','Description','Debit','Credit'],$rows,[2,3]);
        $d['totals']=['Total debits'=>self::amount($dr),'Total credits'=>self::amount($cr),'Difference'=>self::amount($dr-$cr)];
        if(!$legacy){$d['sections'][]=self::paragraph('Accounting rationale and evidence',$j['evidence']);if($j['review_note'])$d['sections'][]=self::paragraph('Review note',$j['review_note']);}
        $d['notes'][]='Voucher status is reproduced from the source. Only posted vouchers affect the ledger.';
        $d['signatures']=['Prepared by'=>$d['meta']['Prepared by'],'Recorded reviewer'=>$d['meta']['Posted by']];return $d;
    }
    public static function supplier(array $bill):array
    {
        $d=self::base('supplier','Supplier bill working paper','AP-'.$bill['id'],self::state($bill['status']));
        $d['meta']=['Supplier'=>$bill['supplier_name'],'Invoice reference'=>$bill['document_number'],'Bill date'=>$bill['bill_date'],'Due date'=>$bill['due_date'],'Voucher'=>$bill['voucher_number'],'Description'=>$bill['description']];
        $d['sections'][]=self::table('Bill allocations',['Account','Department','Debit','Credit'],array_map(static fn($l)=>[$l['code'].' · '.$l['account_name'].' '.($l['memo']??''),$l['department_name']??'Unallocated',self::amount($l['debit_minor']),self::amount($l['credit_minor'])],$bill['lines']),[2,3]);
        $d['sections'][]=self::table('Allocated payment vouchers',['Reference','Date','Voucher','Amount','Status'],array_map(static fn($p)=>[$p['external_reference'],$p['journal_date'],$p['number'],self::amount($p['amount_minor']),self::state($p['status'])],$bill['payments']),[3]);
        $d['totals']=['Bill amount'=>self::amount($bill['amount']),'Posted payments'=>self::amount($bill['paid']),'Outstanding liability'=>$bill['status']==='posted'?self::amount($bill['balance']):'Not posted'];
        $d['notes'][]='Internal supplier subledger working paper; only posted vouchers affect balances.';return $d;
    }
    public static function reconciliation(array $r):array
    {
        $d=self::base('reconciliation','Cash and bank reconciliation','REC-'.$r['id'],self::state($r['status']));
        $d['meta']=['Account'=>$r['code'].' · '.$r['account_name'],'Statement reference'=>$r['statement_reference'],'As of'=>$r['as_of'],'Prepared by'=>$r['prepared_name'],'Reviewed by'=>self::text($r['approved_name'])];
        $rows=[['External statement balance',$r['statement_reference'],self::amount($r['statement_minor'])]];
        foreach($r['items'] as $i)$rows[]=[self::state($i['kind']),$i['reference'].' · '.$i['description'],self::amount($i['amount_minor'])];
        $d['sections'][]=self::table('Bank-side reconciling items',['Item','Reference / explanation','AFN'],$rows,[2]);
        $d['totals']=['Adjusted statement balance'=>self::amount($r['adjusted_statement']),'Book balance at preparation'=>self::amount($r['book_minor']),'Unreconciled difference'=>self::amount($r['difference']),'Current book balance'=>self::amount($r['current_book'])];
        $d['sections'][]=self::paragraph('Evidence',$r['note']);
        if($r['changed_since_preparation'])$d['notes'][]='Book balance changed since preparation. Review a fresh reconciliation.';
        $d['notes'][]='Reconciliation paper only; does not itself post a bank adjustment.';
        $d['signatures']=['Prepared by'=>$r['prepared_name'],'Recorded reviewer'=>self::text($r['approved_name'])];return $d;
    }

    public static function sample(string $kind):array
    {
        if(!isset(PrintSettings::TYPES[$kind])){http_response_code(404);throw new ValidationException(['Unknown print sample.']);}
        $d=self::base($kind,PrintSettings::TYPES[$kind],'SAMPLE-001','Sample only');
        $d['sample']=true;$d['meta']=['Example reference'=>'DEMO-001','Document date'=>'2026-01-01','Identity'=>'Fictional training example'];
        switch($kind){
            case 'invoice':$d['sections'][]=self::table('Sample invoice lines',['Service','Qty','Price','Total'],[['Example consultation',1,'500.00 AFN','500.00 AFN'],['Example service',2,'100.00 AFN','200.00 AFN']],[1,2,3]);$d['totals']=['Subtotal'=>'700.00 AFN','Discount'=>'0.00 AFN','Invoice total'=>'700.00 AFN','Paid'=>'200.00 AFN','Outstanding'=>'500.00 AFN'];break;
            case 'receipt':$d['meta']+=['Linked invoice'=>'SAMPLE-INVOICE','Payment method'=>'Sample'];$d['totals']=['Amount received'=>'200.00 AFN'];break;
            case 'prescription':$d['sections'][]=self::table('Sample prescription',['Medicine','Strength','Form','Qty'],[['Example medicine (not a real prescription)','Not specified','Not specified','—']]);$d['sections'][]=self::paragraph('Instructions','Example layout only. Actual instructions will be reproduced from a stored prescription.');break;
            case 'lab':case 'imaging':$d['sections'][]=self::paragraph('Requested test / study','Example diagnostic request');$d['sections'][]=self::paragraph('Recorded findings','Sample result placeholder; no clinical conclusion.');$d['meta']+=['Release status'=>'Example only'];break;
            case 'admission':$d['sections'][]=self::paragraph('Admission reason','Example admission information.');$d['sections'][]=self::paragraph('Discharge summary','Example summary placeholder.');break;
            case 'patient':$d['meta']+=['MRN'=>'DEMO-MRN','Date of birth'=>'Not recorded'];break;
            case 'vitals':$d['sections'][]=self::table('Sample observations',['Observation','Value'],[['Pulse','—'],['Blood pressure','—'],['Temperature','—']]);break;
            case 'encounter':$d['sections'][]=self::paragraph('Clinical notes','Example note placeholder.');break;
            case 'journal':$d['sections'][]=self::table('Example voucher',['Account','Debit AFN','Credit AFN'],[['Example cash','100.00','0.00'],['Example equity','0.00','100.00']],[1,2]);$d['totals']=['Difference'=>'0.00 AFN'];break;
            case 'supplier':$d['sections'][]=self::table('Example allocations',['Account','Amount'],[['Example expense','250.00 AFN']],[1]);$d['totals']=['Example total'=>'250.00 AFN'];break;
            case 'reconciliation':$d['totals']=['Example statement'=>'100.00 AFN','Example book balance'=>'100.00 AFN','Difference'=>'0.00 AFN'];break;
            case 'employee-profile':$d['meta']+=['Employee'=>'Fictional employee','Employee code'=>'HR-DEMO-001','Job title'=>'Nurse'];break;
            case 'employee-attendance':$d['sections'][]=self::table('Example shift',['Date','Status','Worked minutes'],[['2026-01-01','Present','480']]);break;
            case 'employee-contract':$d['meta']+=['Employee'=>'Fictional employee','Type'=>'Fixed term'];$d['totals']=['Monthly salary'=>'28000.00 AFN'];$d['sections'][]=self::paragraph('Example terms','Fictional training terms; not an agreement.');break;
            case 'employee-attendance-register':$d['sections'][]=self::table('Example attendance register',['Employee','Date','Status','Minutes'],[['Fictional employee','2026-01-01','Present','480']]);break;
            case 'employee-payroll-register':$d['sections'][]=self::table('Example payroll register',['Employee','Net AFN','Status'],[['Fictional employee','28000.00','Draft']]);break;
            case 'employee-payslip':$d['totals']=['Base'=>'28000.00 AFN','Allowance'=>'500.00 AFN','Deduction'=>'0.00 AFN','Net'=>'28500.00 AFN'];break;
            case 'audit':$d['sections'][]=self::table('Example audit entries',['Date','Actor','Action','Document'],[['2026-01-01 10:00','Fictional actor','Print requested','Sample invoice']]);break;
            default:$d['sections'][]=self::table('Example report figures',['Measure','Value'],[['Example records','12'],['Example amount','500.00 AFN']],[1]);
        }
        $d['notes'][]='Illustrative paper only. No hospital transaction, patient record, certification or signature is represented.';
        $d['signatures']=['Example preparer'=>'','Example reviewer'=>''];return $d;
    }
}
