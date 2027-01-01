<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Visual grouping only. Every field remains in the same server-validated form,
 * and the registry remains the source of requiredness and permitted values.
 */
final class FormLayout
{
    public static function groups(string $module,array $fields): array
    {
        $specific = match($module) {
            'patients'=>[
                'Patient identity'=>['name','father_name','sex','date_of_birth','birth_date_estimated','national_id'],
                'Contact information'=>['phone','emergency_contact','province','district','address'],
                'Language and privacy'=>['preferred_language','consent_status'],
            ],
            'appointments'=>[
                'Patient and care team'=>['patient_id','doctor_id','department_id'],
                'Visit schedule'=>['starts_at','duration_minutes','reason'],
            ],
            'admissions'=>[
                'Patient identification'=>['patient_id'],
                'Admission details'=>['doctor_id','reason'],
                'Bed assignment'=>['bed_id'],
            ],
            'vitals'=>[
                'Patient and encounter'=>['patient_id','encounter_id','recorded_at'],
                'Measurements'=>['temperature_c','pulse_bpm','respirations','systolic','diastolic','spo2','weight_kg','height_cm'],
                'Additional notes'=>['notes'],
            ],
            'encounters'=>[
                'Patient and visit'=>['patient_id','kind','visit_started_at'],
                'Reason and diagnosis'=>['chief_complaint','diagnosis'],
                'Treatment and follow-up'=>['clinical_notes','follow_up_date'],
            ],
            'labs'=>[
                'Patient and encounter'=>['patient_id','encounter_id'],
                'Order details'=>['test_name','specimen','priority','clinical_details'],
            ],
            'radiology'=>[
                'Patient and encounter'=>['patient_id','encounter_id'],
                'Order details'=>['study','modality','priority','clinical_details'],
            ],
            'prescriptions'=>[
                'Patient and encounter'=>['patient_id','encounter_id'],
                'Medication record'=>['medicine_id','quantity','instructions'],
            ],
            'stock'=>[
                'Batch information'=>['medicine_id','batch_number','expires_on'],
                'Receipt details'=>['quantity_received','unit_cost','supplier_id'],
            ],
            'payments'=>[
                'Payment details'=>['invoice_id','amount','method','reference'],
            ],
            default=>[],
        };

        $result = [];
        $remaining = $fields;
        foreach ($specific as $group=>$names) {
            foreach ($names as $name) {
                if (!isset($remaining[$name])) continue;
                $result[$group][$name] = $remaining[$name];
                unset($remaining[$name]);
            }
        }

        if ($remaining) {
            // Other modules share a consistent context/details layout. Preserve
            // original field order within groups and never omit new fields.
            $context = array_filter($remaining,fn($f)=>($f['type']??'')==='reference');
            if ($context) {
                $result['Linked records'] = $context;
                $remaining = array_diff_key($remaining,$context);
            }
            $notes = array_filter($remaining,fn($f)=>($f['type']??'')==='textarea');
            $details = array_diff_key($remaining,$notes);
            if ($details) $result['Record details'] = $details;
            if ($notes) $result['Additional notes'] = $notes;
        }
        return $result;
    }
}
