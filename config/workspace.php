<?php
declare(strict_types=1);

/**
 * Presentation-only workflow metadata. Authorization stays in Auth and
 * HospitalService. This configuration never grants a permission.
 */
return [
    'modules' => [
        'patients' => [
            'description' => 'Register patients and find their linked care history.',
        ],
        'appointments' => [
            'description' => 'Schedule visits, check in patients and review the daily queue.',
            'statuses' => ['scheduled','arrived','completed','cancelled'],
        ],
        'encounters' => [
            'description' => 'Record patient consultations, diagnoses, treatment plans and follow-up visits.',
            'statuses' => ['open','signed'],
        ],
        'vitals' => [
            'description' => 'Record measurements and review the patient’s measurement history.',
        ],
        'notes' => [
            'description' => 'Record traceable care notes and addenda.',
        ],
        'allergies' => [
            'description' => 'Review and maintain recorded allergies and reactions.',
        ],
        'admissions' => [
            'description' => 'Review admissions, bed transfers and discharge records.',
            'statuses' => ['active','discharged'],
        ],
        'labs' => [
            'description' => 'Track specimens, preliminary results and independent release.',
            'statuses' => ['ordered','collected','resulted','released'],
        ],
        'radiology' => [
            'description' => 'Track imaging requests, reports and independent release.',
            'statuses' => ['ordered','collected','resulted','released'],
        ],
        'prescriptions' => [
            'description' => 'Review clinician-entered prescriptions and dispensing records.',
            'statuses' => ['prescribed','dispensed','cancelled'],
        ],
        'medicines' => [
            'description' => 'Maintain the medicine catalog and reorder information.',
        ],
        'stock' => [
            'description' => 'Review batch receipts, stock availability and expiry dates.',
        ],
        'invoices' => [
            'description' => 'Issue itemized invoices and review outstanding balances.',
            'statuses' => ['unpaid','partial','paid','void'],
        ],
        'payments' => [
            'description' => 'Record and review payments and traceable receipts.',
        ],
        'services' => [
            'description' => 'Maintain the service catalog and AFN prices.',
        ],
        'expenses' => [
            'description' => 'Record operating expenses and review spending.',
        ],
        'surgeries' => [
            'description' => 'Manage theatre schedules and documented procedure status.',
            'statuses' => ['scheduled','completed','cancelled'],
        ],
        'maternity' => [
            'description' => 'Review and document maternity visits in the register.',
        ],
        'blood' => [
            'description' => 'Track inventory units, screening records and expiry.',
        ],
        'referrals' => [
            'description' => 'Record referrals and review follow-up status.',
        ],
        'staff' => [
            'description' => 'Maintain staff directory and department assignments.',
        ],
        'departments' => [
            'description' => 'Maintain the hospital’s department directory.',
        ],
        'wards' => [
            'description' => 'Review ward locations and their department assignments.',
        ],
        'beds' => [
            'description' => 'Maintain the physical bed directory and operational status.',
        ],
        'suppliers' => [
            'description' => 'Maintain supplier records and contact information.',
        ],
        'purchases' => [
            'description' => 'Review purchase orders, approval and full receipt.',
            'statuses' => ['draft','approved','received'],
        ],
        'assets' => [
            'description' => 'Maintain equipment records and service schedules.',
        ],
    ],

    // Each role sees only tasks whose source module it may read.
    // Status counts represent the named queue, not a clinical urgency score.
    'roles' => [
        'admin' => [
            'title'=>'Administration workspace',
            'description'=>'Review hospital operations, pending work and system access.',
            'tasks'=>[
                ['module'=>'appointments','label'=>'Today’s appointments','today'=>true],
                ['module'=>'admissions','label'=>'Active admissions','status'=>'active'],
                ['module'=>'labs','label'=>'Results awaiting release','status'=>'resulted'],
                ['module'=>'invoices','label'=>'Unpaid invoices','status'=>'unpaid'],
                ['module'=>'purchases','label'=>'Purchase orders to approve','status'=>'draft'],
                ['module'=>'assets','label'=>'Equipment directory'],
            ],
        ],
        'reception' => [
            'title'=>'Reception workspace',
            'description'=>'Register patients, organize visits and review admissions.',
            'tasks'=>[
                ['module'=>'appointments','label'=>'Scheduled today','status'=>'scheduled','today'=>true],
                ['module'=>'appointments','label'=>'Arrived today','status'=>'arrived','today'=>true],
                ['module'=>'patients','label'=>'Registered patients'],
                ['module'=>'admissions','label'=>'Active admissions','status'=>'active'],
            ],
        ],
        'doctor' => [
            'title'=>'Clinician workspace',
            'description'=>'Review the visit queue and continue documented clinical workflows.',
            'tasks'=>[
                ['module'=>'appointments','label'=>'Arrived today','status'=>'arrived','today'=>true],
                ['module'=>'encounters','label'=>'Open encounters','status'=>'open'],
                ['module'=>'admissions','label'=>'Active admissions','status'=>'active'],
                ['module'=>'labs','label'=>'Released laboratory orders','status'=>'released'],
                ['module'=>'radiology','label'=>'Released imaging orders','status'=>'released'],
                ['module'=>'prescriptions','label'=>'Prescription records'],
            ],
        ],
        'nurse' => [
            'title'=>'Nursing workspace',
            'description'=>'Find active admissions and review recorded observations and notes.',
            'tasks'=>[
                ['module'=>'admissions','label'=>'Active admissions','status'=>'active'],
                ['module'=>'appointments','label'=>'Arrived today','status'=>'arrived','today'=>true],
                ['module'=>'vitals','label'=>'Vital sign records'],
                ['module'=>'notes','label'=>'Care notes & addenda'],
                ['module'=>'allergies','label'=>'Allergies & alerts'],
                ['module'=>'maternity','label'=>'Maternity visits'],
            ],
        ],
        'lab' => [
            'title'=>'Laboratory workspace',
            'description'=>'Open the specimen and result queues; release requires independent review.',
            'tasks'=>[
                ['module'=>'labs','label'=>'Orders to collect','status'=>'ordered'],
                ['module'=>'labs','label'=>'Collected specimens','status'=>'collected'],
                ['module'=>'labs','label'=>'Results awaiting release','status'=>'resulted'],
                ['module'=>'labs','label'=>'Released laboratory orders','status'=>'released'],
            ],
        ],
        'radiology' => [
            'title'=>'Radiology workspace',
            'description'=>'Review requested imaging, completed studies and report verification.',
            'tasks'=>[
                ['module'=>'radiology','label'=>'Requested studies','status'=>'ordered'],
                ['module'=>'radiology','label'=>'Performed studies','status'=>'collected'],
                ['module'=>'radiology','label'=>'Results awaiting release','status'=>'resulted'],
                ['module'=>'radiology','label'=>'Released imaging orders','status'=>'released'],
            ],
        ],
        'pharmacist' => [
            'title'=>'Pharmacy workspace',
            'description'=>'Review dispensing requests and maintain traceable medicine stock.',
            'tasks'=>[
                ['module'=>'prescriptions','label'=>'Prescriptions to dispense','status'=>'prescribed'],
                ['module'=>'medicines','label'=>'Medicine catalog'],
                ['module'=>'stock','label'=>'Pharmacy stock'],
                ['module'=>'purchases','label'=>'Approved purchase orders','status'=>'approved'],
            ],
        ],
        'cashier' => [
            'title'=>'Cashier workspace',
            'description'=>'Review balances, issue invoices and record receipts.',
            'tasks'=>[
                ['module'=>'invoices','label'=>'Unpaid invoices','status'=>'unpaid'],
                ['module'=>'invoices','label'=>'Partially paid invoices','status'=>'partial'],
                ['module'=>'invoices','label'=>'Paid invoices','status'=>'paid'],
                ['module'=>'payments','label'=>'Payment records'],
            ],
        ],
        'manager' => [
            'title'=>'Operations workspace',
            'description'=>'Review capacity, equipment, purchases and operational registers.',
            'tasks'=>[
                ['module'=>'beds','label'=>'Bed directory'],
                ['module'=>'wards','label'=>'Wards'],
                ['module'=>'purchases','label'=>'Purchase orders to approve','status'=>'draft'],
                ['module'=>'assets','label'=>'Equipment directory'],
                ['module'=>'staff','label'=>'Staff directory'],
                ['module'=>'expenses','label'=>'Operating expenses'],
            ],
        ],
        'accountant' => ['title'=>'Accounting workspace','description'=>'Prepare ledger vouchers and financial working papers.','tasks'=>[]],
        'finance_controller' => ['title'=>'Finance control workspace','description'=>'Review postings, accounting periods and controls.','tasks'=>[]],
        'financial_auditor' => ['title'=>'Financial review workspace','description'=>'Review accounting records without changing the ledger.','tasks'=>[]],
        'blood_bank' => [
            'title'=>'Blood inventory workspace',
            'description'=>'Review inventory records. Availability does not establish transfusion compatibility.',
            'tasks'=>[
                ['module'=>'blood','label'=>'Blood inventory'],
                ['module'=>'blood','label'=>'Available units','status'=>'available'],
                ['module'=>'blood','label'=>'Quarantined units','status'=>'quarantined'],
            ],
        ],
    ],
];
