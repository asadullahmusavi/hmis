<?php
declare(strict_types=1);
namespace App\Services;

use App\Support\{Auth,Audit,Database,PatientRecoveryMigration,ValidationException};

/** Clinical records inherit their patient's deletion marker. No physical
 * cascade, identity reassignment, stock adjustment, or accounting reversal. */
final class PatientRecovery {
    public const TRASH_MODULE='patients_linked';
    private const CLINICAL=['appointments','encounters','vitals','notes','allergies','admissions','labs','radiology','prescriptions','surgeries','maternity','referrals'];
    private const TABLES=['appointments'=>'Appointments','encounters'=>'Patient visits','vitals'=>'Vital signs','notes'=>'Care notes','allergies'=>'Allergies','admissions'=>'Admissions','lab_orders'=>'Laboratory orders','radiology_orders'=>'Imaging orders','prescriptions'=>'Prescriptions','surgeries'=>'Surgeries','maternity'=>'Maternity visits','referrals'=>'Referrals','invoices'=>'Invoices (retained)'];
    public static function ready():bool{return PatientRecoveryMigration::ready();}
    public static function available():bool{return (Auth::user()['role']??'')==='admin'&&self::ready();}
    public static function requireAdmin():void {
        if((Auth::user()['role']??'')!=='admin'){
            Audit::log('access_denied','authorization',null,['patient_recovery']);
            http_response_code(403);throw new ValidationException(['Only an administrator can delete or recover linked patient records.']);
        }
        if(!self::ready())throw new ValidationException(['Patient recovery is not installed. Run the CLI upgrade first.']);
    }
    public static function clinical(string $module):bool{return in_array($module,self::CLINICAL,true);}
    public static function deleted(int $id):bool {
        return $id>0&&self::ready()&&(int)Database::get()->value('SELECT is_deleted FROM patients WHERE id=?',[$id])===1;
    }
    /** Predicate uses only programmer-supplied identifiers. */
    public static function scope(string $column='patient_id'):string {
        if(!preg_match('/^(?:[a-z_]+\.)?[a-z_]+$/D',$column))throw new \InvalidArgumentException('Invalid patient scope.');
        return self::ready()?$column.' NOT IN (SELECT id FROM patients WHERE is_deleted=1)':'1=1';
    }
    public static function moduleScope(string $key):string {
        return $key==='patients'?self::scope('id'):(self::clinical($key)?self::scope():'1=1');
    }
    public static function assertVisible(string $key,array $row):void {
        $id=$key==='patients'?(int)$row['id']:(self::clinical($key)?(int)($row['patient_id']??0):0);
        if(self::deleted($id)){
            http_response_code(404);throw new ValidationException(['Record not found in the active register.']);
        }
    }
    public static function counts(int $id):array {
        self::requireAdmin();$db=Database::get();$counts=[];
        foreach(self::TABLES as $table=>$label)$counts[$label]=(int)$db->value('SELECT COUNT(*) FROM '.$table.' WHERE patient_id=?',[$id]);
        $counts['Payments (retained)']=(int)$db->value('SELECT COUNT(*) FROM payments WHERE invoice_id IN (SELECT id FROM invoices WHERE patient_id=?)',[$id]);
        $counts['Dispensing history (retained)']=(int)$db->value('SELECT COUNT(*) FROM dispensations WHERE prescription_id IN (SELECT id FROM prescriptions WHERE patient_id=?)',[$id]);
        return $counts;
    }
}
