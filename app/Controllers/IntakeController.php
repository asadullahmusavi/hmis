<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Services\{HospitalService,PatientIntake};
use App\Support\{Auth,Audit,Validator,ValidationException};

/** Authenticated, CSRF-checked POST lookups; identifiers stay out of URL query strings. */
final class IntakeController
{
    public function dispatch(string $path): void {
        $service=new PatientIntake();
        if($path==='/intake/duplicates'){
            $result=$service->duplicates($_POST);
            Audit::log('duplicate_lookup','patients',null,['name','phone']);
        }elseif($path==='/intake/admission-context'){
            $result=$service->admissionContext(PatientIntake::optionalId($_POST['patient_id']??null),PatientIntake::optionalId($_POST['bed_id']??null));
            Audit::log('admission_lookup','admissions',null,['patient_id','bed_id']);
        }elseif($path==='/intake/reference'){
            Auth::require('admissions.write');
            $field=$_POST['field']??'';
            if(!in_array($field,['patient_id','bed_id','doctor_id'],true))throw new ValidationException(['Unknown admission reference.']);
            $search=Validator::text($_POST,'q',100,false)??'';
            $result=(new HospitalService())->options('admissions',$field,$search);
            Audit::log('lookup','admissions',null,[$field]);
        }else throw new ValidationException(['Unknown intake request.']);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($result,JSON_THROW_ON_ERROR);
    }
}
