<?php
declare(strict_types=1);
return array (
  'patients' => 
  array (
    'title' => 'Patients',
    'group' => 'Care delivery',
    'icon' => 'patients',
    'table' => 'patients',
    'fields' => 
    array (
      'name' => 
      array (
        'label' => 'Full name',
        'type' => 'text',
        'required' => true,
        'max' => 150,
      ),
      'father_name' => 
      array (
        'label' => 'Father / family name',
        'type' => 'text',
        'required' => false,
        'max' => 150,
      ),
      'sex' => 
      array (
        'label' => 'Sex recorded',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'female',
          1 => 'male',
          2 => 'other',
          3 => 'unknown',
        ),
      ),
      'date_of_birth' => 
      array (
        'label' => 'Date of birth',
        'type' => 'date',
        'required' => false,
        'past' => true,
      ),
      'birth_date_estimated' => 
      array (
        'label' => 'Birth date accuracy',
        'type' => 'select',
        'required' => true,
        'default' => 'unknown',
        'options' => 
        array (
          0 => 'exact',
          1 => 'estimated',
          2 => 'unknown',
        ),
      ),
      'phone' => 
      array (
        'label' => 'Phone number (optional)',
        'type' => 'tel',
        'required' => false,
        'max' => 30,
      ),
      'province' => 
      array (
        'label' => 'Province',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'Badakhshan',
          1 => 'Badghis',
          2 => 'Baghlan',
          3 => 'Balkh',
          4 => 'Bamyan',
          5 => 'Daykundi',
          6 => 'Farah',
          7 => 'Faryab',
          8 => 'Ghazni',
          9 => 'Ghor',
          10 => 'Helmand',
          11 => 'Herat',
          12 => 'Jowzjan',
          13 => 'Kabul',
          14 => 'Kandahar',
          15 => 'Kapisa',
          16 => 'Khost',
          17 => 'Kunar',
          18 => 'Kunduz',
          19 => 'Laghman',
          20 => 'Logar',
          21 => 'Nangarhar',
          22 => 'Nimruz',
          23 => 'Nuristan',
          24 => 'Paktia',
          25 => 'Paktika',
          26 => 'Panjshir',
          27 => 'Parwan',
          28 => 'Samangan',
          29 => 'Sar-e Pol',
          30 => 'Takhar',
          31 => 'Uruzgan',
          32 => 'Wardak',
          33 => 'Zabul',
          34 => 'Not recorded',
        ),
      ),
      'district' => 
      array (
        'label' => 'District / city',
        'type' => 'text',
        'required' => false,
        'max' => 150,
      ),
      'address' => 
      array (
        'label' => 'Address',
        'type' => 'textarea',
        'required' => false,
        'max' => 1000,
      ),
      'national_id' => 
      array (
        'label' => 'Tazkira / identity number (encrypted)',
        'type' => 'secret',
        'required' => false,
        'max' => 100,
      ),
      'emergency_contact' => 
      array (
        'label' => 'Emergency contact (optional)',
        'type' => 'text',
        'required' => false,
        'max' => 200,
      ),
      'preferred_language' => 
      array (
        'label' => 'Preferred language',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'Dari',
          1 => 'Pashto',
          2 => 'English',
          3 => 'Other',
        ),
      ),
      'consent_status' => 
      array (
        'label' => 'Privacy notice / consent status',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'not_recorded',
          1 => 'recorded',
          2 => 'declined',
        ),
      ),
    ),
    'columns' => 
    array (
      0 => 'mrn',
      1 => 'name',
      2 => 'sex',
      3 => 'date_of_birth',
      4 => 'province',
      5 => 'phone',
    ),
    'search' => 
    array (
      0 => 'name',
      1 => 'mrn',
      2 => 'father_name',
      3 => 'phone',
    ),
    'detail' => true,
  ),
  'appointments' => 
  array (
    'title' => 'Appointments',
    'group' => 'Care delivery',
    'icon' => 'calendar',
    'table' => 'appointments',
    'fields' => 
    array (
      'patient_id' => 
      array (
        'label' => 'Patient',
        'type' => 'reference',
        'required' => true,
        'table' => 'patients',
        'display' => 'name',
      ),
      'doctor_id' => 
      array (
        'label' => 'Clinician',
        'type' => 'reference',
        'required' => true,
        'table' => 'users',
        'display' => 'name',
        'filter' => 'doctor',
      ),
      'department_id' => 
      array (
        'label' => 'Department',
        'type' => 'reference',
        'required' => true,
        'table' => 'departments',
        'display' => 'name',
      ),
      'starts_at' => 
      array (
        'label' => 'Start time (Kabul)',
        'type' => 'datetime-local',
        'required' => true,
      ),
      'duration_minutes' => 
      array (
        'label' => 'Duration (minutes)',
        'type' => 'number',
        'required' => true,
        'min' => 5,
        'max' => 240,
        'default' => 20,
      ),
      'reason' => 
      array (
        'label' => 'Visit reason',
        'type' => 'textarea',
        'required' => false,
        'max' => 1000,
      ),
    ),
    'columns' => 
    array (
      0 => 'patient_id',
      1 => 'doctor_id',
      2 => 'department_id',
      3 => 'starts_at',
      4 => 'status',
    ),
    'search' => 
    array (
      0 => 'reason',
    ),
    'workflow' => true,
  ),
  'encounters' => 
  array (
    'title' => 'Clinical encounters',
    'group' => 'Care delivery',
    'icon' => 'heart',
    'table' => 'encounters',
    'fields' => 
    array (
      'patient_id' => 
      array (
        'label' => 'Patient',
        'type' => 'reference',
        'required' => true,
        'table' => 'patients',
        'display' => 'name',
      ),
      'kind' => 
      array (
        'label' => 'Encounter type',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'outpatient',
          1 => 'emergency',
          2 => 'inpatient',
        ),
      ),
      'chief_complaint' => 
      array (
        'label' => 'Presenting complaint',
        'type' => 'textarea',
        'required' => true,
        'max' => 4000,
      ),
      'clinical_notes' => 
      array (
        'label' => 'Clinical assessment / plan',
        'type' => 'textarea',
        'required' => false,
        'max' => 12000,
      ),
      'diagnosis' => 
      array (
        'label' => 'Recorded diagnosis (clinician entered)',
        'type' => 'textarea',
        'required' => false,
        'max' => 2000,
      ),
    ),
    'columns' => 
    array (
      0 => 'patient_id',
      1 => 'kind',
      2 => 'chief_complaint',
      3 => 'status',
      4 => 'created_at',
    ),
    'search' => 
    array (
      0 => 'chief_complaint',
    ),
    'workflow' => true,
  ),
  'vitals' => 
  array (
    'title' => 'Vital signs',
    'group' => 'Care delivery',
    'icon' => 'heart',
    'table' => 'vitals',
    'fields' => 
    array (
      'patient_id' => 
      array (
        'label' => 'Patient',
        'type' => 'reference',
        'required' => true,
        'table' => 'patients',
        'display' => 'name',
      ),
      'encounter_id' => 
      array (
        'label' => 'Encounter',
        'type' => 'reference',
        'required' => false,
        'table' => 'encounters',
        'display' => 'id',
      ),
      'recorded_at' => 
      array (
        'label' => 'Measured at (Kabul)',
        'type' => 'datetime-local',
        'required' => true,
      ),
      'temperature_c' => 
      array (
        'label' => 'Temperature °C',
        'type' => 'decimal',
        'required' => false,
        'min' => 20,
        'max' => 50,
      ),
      'pulse_bpm' => 
      array (
        'label' => 'Pulse / minute',
        'type' => 'number',
        'required' => false,
        'min' => 0,
        'max' => 350,
      ),
      'respirations' => 
      array (
        'label' => 'Respirations / minute',
        'type' => 'number',
        'required' => false,
        'min' => 0,
        'max' => 150,
      ),
      'systolic' => 
      array (
        'label' => 'Systolic mmHg',
        'type' => 'number',
        'required' => false,
        'min' => 0,
        'max' => 350,
      ),
      'diastolic' => 
      array (
        'label' => 'Diastolic mmHg',
        'type' => 'number',
        'required' => false,
        'min' => 0,
        'max' => 250,
      ),
      'spo2' => 
      array (
        'label' => 'SpO₂ %',
        'type' => 'decimal',
        'required' => false,
        'min' => 0,
        'max' => 100,
      ),
      'weight_kg' => 
      array (
        'label' => 'Weight kg',
        'type' => 'decimal',
        'required' => false,
        'min' => 0.1,
        'max' => 700,
      ),
      'height_cm' => 
      array (
        'label' => 'Height cm',
        'type' => 'decimal',
        'required' => false,
        'min' => 10,
        'max' => 280,
      ),
      'notes' => 
      array (
        'label' => 'Measurement notes',
        'type' => 'textarea',
        'required' => false,
        'max' => 2000,
      ),
    ),
    'columns' => 
    array (
      0 => 'patient_id',
      1 => 'recorded_at',
      2 => 'temperature_c',
      3 => 'pulse_bpm',
      4 => 'systolic',
      5 => 'diastolic',
      6 => 'spo2',
    ),
    'append_only' => true,
  ),
  'notes' => 
  array (
    'title' => 'Care notes & addenda',
    'group' => 'Care delivery',
    'icon' => 'file',
    'table' => 'notes',
    'fields' => 
    array (
      'patient_id' => 
      array (
        'label' => 'Patient',
        'type' => 'reference',
        'required' => true,
        'table' => 'patients',
        'display' => 'name',
      ),
      'encounter_id' => 
      array (
        'label' => 'Encounter',
        'type' => 'reference',
        'required' => false,
        'table' => 'encounters',
        'display' => 'id',
      ),
      'note_type' => 
      array (
        'label' => 'Note type',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'nursing',
          1 => 'progress',
          2 => 'addendum',
          3 => 'handover',
        ),
      ),
      'body' => 
      array (
        'label' => 'Note',
        'type' => 'textarea',
        'required' => true,
        'max' => 12000,
      ),
    ),
    'columns' => 
    array (
      0 => 'patient_id',
      1 => 'encounter_id',
      2 => 'note_type',
      3 => 'body',
      4 => 'created_at',
    ),
    'append_only' => true,
  ),
  'allergies' => 
  array (
    'title' => 'Allergies & alerts',
    'group' => 'Care delivery',
    'icon' => 'alert',
    'table' => 'allergies',
    'fields' => 
    array (
      'patient_id' => 
      array (
        'label' => 'Patient',
        'type' => 'reference',
        'required' => true,
        'table' => 'patients',
        'display' => 'name',
      ),
      'substance' => 
      array (
        'label' => 'Substance / agent',
        'type' => 'text',
        'required' => true,
        'max' => 200,
      ),
      'reaction' => 
      array (
        'label' => 'Reported reaction',
        'type' => 'textarea',
        'required' => true,
        'max' => 2000,
      ),
      'status' => 
      array (
        'label' => 'Status',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'reported',
          1 => 'verified',
          2 => 'resolved',
        ),
      ),
      'notes' => 
      array (
        'label' => 'Source / verification note',
        'type' => 'textarea',
        'required' => false,
        'max' => 2000,
      ),
    ),
    'columns' => 
    array (
      0 => 'patient_id',
      1 => 'substance',
      2 => 'reaction',
      3 => 'status',
      4 => 'created_at',
    ),
  ),
  'admissions' => 
  array (
    'title' => 'Admissions & beds',
    'group' => 'Care delivery',
    'icon' => 'bed',
    'table' => 'admissions',
    'fields' => 
    array (
      'patient_id' => 
      array (
        'label' => 'Patient',
        'type' => 'reference',
        'required' => true,
        'table' => 'patients',
        'display' => 'name',
      ),
      'bed_id' => 
      array (
        'label' => 'Available bed',
        'type' => 'reference',
        'required' => true,
        'table' => 'beds',
        'display' => 'label',
        'filter' => 'available_bed',
      ),
      'doctor_id' => 
      array (
        'label' => 'Clinician',
        'type' => 'reference',
        'required' => true,
        'table' => 'users',
        'display' => 'name',
        'filter' => 'doctor',
      ),
      'reason' => 
      array (
        'label' => 'Admission reason',
        'type' => 'textarea',
        'required' => true,
        'max' => 4000,
      ),
    ),
    'columns' => 
    array (
      0 => 'patient_id',
      1 => 'bed_id',
      2 => 'doctor_id',
      3 => 'admitted_at',
      4 => 'status',
    ),
    'workflow' => true,
  ),
  'labs' => 
  array (
    'title' => 'Laboratory',
    'group' => 'Diagnostics',
    'icon' => 'lab',
    'table' => 'lab_orders',
    'fields' => 
    array (
      'patient_id' => 
      array (
        'label' => 'Patient',
        'type' => 'reference',
        'required' => true,
        'table' => 'patients',
        'display' => 'name',
      ),
      'encounter_id' => 
      array (
        'label' => 'Encounter',
        'type' => 'reference',
        'required' => false,
        'table' => 'encounters',
        'display' => 'id',
      ),
      'test_name' => 
      array (
        'label' => 'Requested test',
        'type' => 'text',
        'required' => true,
        'max' => 200,
      ),
      'specimen' => 
      array (
        'label' => 'Specimen',
        'type' => 'text',
        'required' => true,
        'max' => 150,
      ),
      'priority' => 
      array (
        'label' => 'Priority',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'routine',
          1 => 'urgent',
        ),
      ),
      'clinical_details' => 
      array (
        'label' => 'Clinical details',
        'type' => 'textarea',
        'required' => false,
        'max' => 4000,
      ),
    ),
    'columns' => 
    array (
      0 => 'patient_id',
      1 => 'test_name',
      2 => 'specimen',
      3 => 'priority',
      4 => 'status',
      5 => 'created_at',
    ),
    'workflow' => true,
  ),
  'radiology' => 
  array (
    'title' => 'Radiology',
    'group' => 'Diagnostics',
    'icon' => 'scan',
    'table' => 'radiology_orders',
    'fields' => 
    array (
      'patient_id' => 
      array (
        'label' => 'Patient',
        'type' => 'reference',
        'required' => true,
        'table' => 'patients',
        'display' => 'name',
      ),
      'encounter_id' => 
      array (
        'label' => 'Encounter',
        'type' => 'reference',
        'required' => false,
        'table' => 'encounters',
        'display' => 'id',
      ),
      'study' => 
      array (
        'label' => 'Requested study',
        'type' => 'text',
        'required' => true,
        'max' => 200,
      ),
      'modality' => 
      array (
        'label' => 'Modality',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'Ultrasound',
          1 => 'X-ray',
          2 => 'CT',
          3 => 'MRI',
          4 => 'Other',
        ),
      ),
      'priority' => 
      array (
        'label' => 'Priority',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'routine',
          1 => 'urgent',
        ),
      ),
      'clinical_details' => 
      array (
        'label' => 'Clinical details',
        'type' => 'textarea',
        'required' => true,
        'max' => 4000,
      ),
    ),
    'columns' => 
    array (
      0 => 'patient_id',
      1 => 'study',
      2 => 'modality',
      3 => 'priority',
      4 => 'status',
      5 => 'created_at',
    ),
    'workflow' => true,
  ),
  'prescriptions' => 
  array (
    'title' => 'Prescriptions',
    'group' => 'Pharmacy',
    'icon' => 'pill',
    'table' => 'prescriptions',
    'fields' => 
    array (
      'patient_id' => 
      array (
        'label' => 'Patient',
        'type' => 'reference',
        'required' => true,
        'table' => 'patients',
        'display' => 'name',
      ),
      'encounter_id' => 
      array (
        'label' => 'Encounter',
        'type' => 'reference',
        'required' => true,
        'table' => 'encounters',
        'display' => 'id',
      ),
      'medicine_id' => 
      array (
        'label' => 'Medicine',
        'type' => 'reference',
        'required' => true,
        'table' => 'medicines',
        'display' => 'name',
      ),
      'quantity' => 
      array (
        'label' => 'Prescribed units',
        'type' => 'number',
        'required' => true,
        'min' => 1,
        'max' => 100000,
      ),
      'instructions' => 
      array (
        'label' => 'Prescriber instructions (dose, route, frequency, duration)',
        'type' => 'textarea',
        'required' => true,
        'max' => 4000,
      ),
    ),
    'columns' => 
    array (
      0 => 'patient_id',
      1 => 'medicine_id',
      2 => 'quantity',
      3 => 'status',
      4 => 'created_at',
    ),
    'workflow' => true,
  ),
  'medicines' => 
  array (
    'title' => 'Medicine catalog',
    'group' => 'Pharmacy',
    'icon' => 'pill',
    'table' => 'medicines',
    'fields' => 
    array (
      'name' => 
      array (
        'label' => 'Generic / product name',
        'type' => 'text',
        'required' => true,
        'max' => 180,
      ),
      'strength' => 
      array (
        'label' => 'Strength',
        'type' => 'text',
        'required' => true,
        'max' => 100,
      ),
      'dosage_form' => 
      array (
        'label' => 'Dosage form',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'tablet',
          1 => 'capsule',
          2 => 'syrup',
          3 => 'injection',
          4 => 'cream',
          5 => 'drops',
          6 => 'device',
          7 => 'other',
        ),
      ),
      'unit' => 
      array (
        'label' => 'Stock unit',
        'type' => 'text',
        'required' => true,
        'max' => 60,
      ),
      'reorder_level' => 
      array (
        'label' => 'Reorder level',
        'type' => 'number',
        'required' => true,
        'min' => 0,
        'max' => 1000000,
        'default' => 20,
      ),
      'status' => 
      array (
        'label' => 'Catalog status',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'active',
          1 => 'inactive',
        ),
      ),
    ),
    'columns' => 
    array (
      0 => 'name',
      1 => 'strength',
      2 => 'dosage_form',
      3 => 'unit',
      4 => 'reorder_level',
      5 => 'status',
    ),
    'search' => 
    array (
      0 => 'name',
      1 => 'strength',
    ),
  ),
  'stock' => 
  array (
    'title' => 'Pharmacy stock',
    'group' => 'Pharmacy',
    'icon' => 'box',
    'table' => 'medicine_batches',
    'fields' => 
    array (
      'medicine_id' => 
      array (
        'label' => 'Medicine',
        'type' => 'reference',
        'required' => true,
        'table' => 'medicines',
        'display' => 'name',
      ),
      'batch_number' => 
      array (
        'label' => 'Manufacturer batch',
        'type' => 'text',
        'required' => true,
        'max' => 100,
      ),
      'expires_on' => 
      array (
        'label' => 'Expiry date',
        'type' => 'date',
        'required' => true,
      ),
      'quantity_received' => 
      array (
        'label' => 'Units received',
        'type' => 'number',
        'required' => true,
        'min' => 1,
        'max' => 1000000,
      ),
      'unit_cost' => 
      array (
        'label' => 'Cost per unit (AFN)',
        'type' => 'money',
        'required' => true,
        'min' => 0,
      ),
      'supplier_id' => 
      array (
        'label' => 'Supplier',
        'type' => 'reference',
        'required' => false,
        'table' => 'suppliers',
        'display' => 'name',
      ),
    ),
    'columns' => 
    array (
      0 => 'medicine_id',
      1 => 'batch_number',
      2 => 'expires_on',
      3 => 'quantity_available',
      4 => 'unit_cost_minor',
    ),
    'append_only' => true,
  ),
  'invoices' => 
  array (
    'title' => 'Billing & invoices',
    'group' => 'Finance',
    'icon' => 'wallet',
    'table' => 'invoices',
    'fields' => 
    array (
      'patient_id' => 
      array (
        'label' => 'Patient',
        'type' => 'reference',
        'required' => true,
        'table' => 'patients',
        'display' => 'name',
      ),
    ),
    'columns' => 
    array (
      0 => 'number',
      1 => 'patient_id',
      2 => 'total_minor',
      3 => 'paid_minor',
      4 => 'status',
      5 => 'created_at',
    ),
    'special' => 'invoice',
    'workflow' => true,
  ),
  'payments' => 
  array (
    'title' => 'Payments',
    'group' => 'Finance',
    'icon' => 'wallet',
    'table' => 'payments',
    'fields' => 
    array (
      'invoice_id' => 
      array (
        'label' => 'Invoice',
        'type' => 'reference',
        'required' => true,
        'table' => 'invoices',
        'display' => 'number',
      ),
      'amount' => 
      array (
        'label' => 'Amount (AFN)',
        'type' => 'money',
        'required' => true,
        'min' => 0.01,
      ),
      'method' => 
      array (
        'label' => 'Payment method',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'cash',
          1 => 'bank_transfer',
          2 => 'mobile_money',
        ),
      ),
      'reference' => 
      array (
        'label' => 'Receipt / transaction reference',
        'type' => 'text',
        'required' => false,
        'max' => 150,
      ),
    ),
    'columns' => 
    array (
      0 => 'receipt_number',
      1 => 'invoice_id',
      2 => 'amount_minor',
      3 => 'method',
      4 => 'created_at',
    ),
    'append_only' => true,
  ),
  'services' => 
  array (
    'title' => 'Service catalog',
    'group' => 'Finance',
    'icon' => 'file',
    'table' => 'service_catalog',
    'fields' => 
    array (
      'name' => 
      array (
        'label' => 'Service name',
        'type' => 'text',
        'required' => true,
        'max' => 180,
      ),
      'department_id' => 
      array (
        'label' => 'Department',
        'type' => 'reference',
        'required' => false,
        'table' => 'departments',
        'display' => 'name',
      ),
      'price' => 
      array (
        'label' => 'Price (AFN)',
        'type' => 'money',
        'required' => true,
        'min' => 0,
      ),
      'status' => 
      array (
        'label' => 'Status',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'active',
          1 => 'inactive',
        ),
      ),
    ),
    'columns' => 
    array (
      0 => 'name',
      1 => 'department_id',
      2 => 'price_minor',
      3 => 'status',
    ),
    'search' => 
    array (
      0 => 'name',
    ),
  ),
  'expenses' => 
  array (
    'title' => 'Operating expenses',
    'group' => 'Finance',
    'icon' => 'wallet',
    'table' => 'expenses',
    'fields' => 
    array (
      'category' => 
      array (
        'label' => 'Category',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'utilities',
          1 => 'supplies',
          2 => 'rent',
          3 => 'transport',
          4 => 'maintenance',
          5 => 'salary',
          6 => 'other',
        ),
      ),
      'description' => 
      array (
        'label' => 'Description',
        'type' => 'text',
        'required' => true,
        'max' => 400,
      ),
      'amount' => 
      array (
        'label' => 'Amount (AFN)',
        'type' => 'money',
        'required' => true,
        'min' => 0.01,
      ),
      'spent_on' => 
      array (
        'label' => 'Expense date',
        'type' => 'date',
        'required' => true,
      ),
      'reference' => 
      array (
        'label' => 'Voucher reference',
        'type' => 'text',
        'required' => false,
        'max' => 100,
      ),
    ),
    'columns' => 
    array (
      0 => 'category',
      1 => 'description',
      2 => 'amount_minor',
      3 => 'spent_on',
    ),
    'append_only' => true,
  ),
  'surgeries' => 
  array (
    'title' => 'Surgery schedule',
    'group' => 'Specialty services',
    'icon' => 'cross',
    'table' => 'surgeries',
    'fields' => 
    array (
      'patient_id' => 
      array (
        'label' => 'Patient',
        'type' => 'reference',
        'required' => true,
        'table' => 'patients',
        'display' => 'name',
      ),
      'doctor_id' => 
      array (
        'label' => 'Clinician',
        'type' => 'reference',
        'required' => true,
        'table' => 'users',
        'display' => 'name',
        'filter' => 'doctor',
      ),
      'procedure_name' => 
      array (
        'label' => 'Planned procedure',
        'type' => 'text',
        'required' => true,
        'max' => 250,
      ),
      'theatre' => 
      array (
        'label' => 'Operating theatre',
        'type' => 'text',
        'required' => true,
        'max' => 100,
      ),
      'scheduled_at' => 
      array (
        'label' => 'Scheduled at (Kabul)',
        'type' => 'datetime-local',
        'required' => true,
      ),
      'duration_minutes' => 
      array (
        'label' => 'Reserved minutes',
        'type' => 'number',
        'required' => true,
        'min' => 15,
        'max' => 1440,
        'default' => 60,
      ),
      'consent_status' => 
      array (
        'label' => 'Consent documentation',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'not_recorded',
          1 => 'documented',
        ),
      ),
      'checklist_status' => 
      array (
        'label' => 'Safety checklist documentation',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'not_recorded',
          1 => 'documented',
        ),
      ),
      'notes' => 
      array (
        'label' => 'Planning notes',
        'type' => 'textarea',
        'required' => false,
        'max' => 4000,
      ),
    ),
    'columns' => 
    array (
      0 => 'patient_id',
      1 => 'procedure_name',
      2 => 'theatre',
      3 => 'scheduled_at',
      4 => 'status',
    ),
    'workflow' => true,
  ),
  'maternity' => 
  array (
    'title' => 'Maternity visits',
    'group' => 'Specialty services',
    'icon' => 'mother',
    'table' => 'maternity',
    'fields' => 
    array (
      'patient_id' => 
      array (
        'label' => 'Patient',
        'type' => 'reference',
        'required' => true,
        'table' => 'patients',
        'display' => 'name',
      ),
      'visit_date' => 
      array (
        'label' => 'Visit date',
        'type' => 'date',
        'required' => true,
      ),
      'gestational_weeks' => 
      array (
        'label' => 'Gestational age (weeks)',
        'type' => 'number',
        'required' => false,
        'min' => 0,
        'max' => 45,
      ),
      'visit_type' => 
      array (
        'label' => 'Visit type',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'antenatal',
          1 => 'postnatal',
          2 => 'follow_up',
        ),
      ),
      'assessment' => 
      array (
        'label' => 'Clinician assessment',
        'type' => 'textarea',
        'required' => true,
        'max' => 6000,
      ),
      'plan' => 
      array (
        'label' => 'Care / follow-up plan',
        'type' => 'textarea',
        'required' => false,
        'max' => 6000,
      ),
      'next_visit' => 
      array (
        'label' => 'Next visit',
        'type' => 'date',
        'required' => false,
      ),
    ),
    'columns' => 
    array (
      0 => 'patient_id',
      1 => 'visit_date',
      2 => 'visit_type',
      3 => 'gestational_weeks',
    ),
    'append_only' => true,
  ),
  'blood' => 
  array (
    'title' => 'Blood inventory',
    'group' => 'Specialty services',
    'icon' => 'drop',
    'table' => 'blood_units',
    'fields' => 
    array (
      'unit_number' => 
      array (
        'label' => 'Unit / donation identifier',
        'type' => 'text',
        'required' => true,
        'max' => 100,
      ),
      'blood_group' => 
      array (
        'label' => 'Blood group',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'A+',
          1 => 'A-',
          2 => 'B+',
          3 => 'B-',
          4 => 'AB+',
          5 => 'AB-',
          6 => 'O+',
          7 => 'O-',
          8 => 'unconfirmed',
        ),
      ),
      'component' => 
      array (
        'label' => 'Component',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'red_cells',
          1 => 'platelets',
          2 => 'plasma',
          3 => 'whole_blood',
        ),
      ),
      'collected_on' => 
      array (
        'label' => 'Collection date',
        'type' => 'date',
        'required' => true,
      ),
      'expires_at' => 
      array (
        'label' => 'Expiry (Kabul)',
        'type' => 'datetime-local',
        'required' => true,
      ),
      'screening_status' => 
      array (
        'label' => 'Screening documentation',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'not_recorded',
          1 => 'documented',
        ),
      ),
      'status' => 
      array (
        'label' => 'Inventory status',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'quarantined',
          1 => 'available',
          2 => 'discarded',
        ),
      ),
      'notes' => 
      array (
        'label' => 'Inventory / screening notes',
        'type' => 'textarea',
        'required' => false,
        'max' => 4000,
      ),
    ),
    'columns' => 
    array (
      0 => 'unit_number',
      1 => 'blood_group',
      2 => 'component',
      3 => 'expires_at',
      4 => 'status',
    ),
  ),
  'referrals' => 
  array (
    'title' => 'Referrals',
    'group' => 'Specialty services',
    'icon' => 'arrow',
    'table' => 'referrals',
    'fields' => 
    array (
      'patient_id' => 
      array (
        'label' => 'Patient',
        'type' => 'reference',
        'required' => true,
        'table' => 'patients',
        'display' => 'name',
      ),
      'destination' => 
      array (
        'label' => 'Receiving facility / service',
        'type' => 'text',
        'required' => true,
        'max' => 200,
      ),
      'reason' => 
      array (
        'label' => 'Reason for referral',
        'type' => 'textarea',
        'required' => true,
        'max' => 5000,
      ),
      'priority' => 
      array (
        'label' => 'Priority',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'routine',
          1 => 'urgent',
        ),
      ),
      'status' => 
      array (
        'label' => 'Status',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'draft',
          1 => 'sent',
          2 => 'accepted',
          3 => 'completed',
          4 => 'cancelled',
        ),
      ),
    ),
    'columns' => 
    array (
      0 => 'patient_id',
      1 => 'destination',
      2 => 'priority',
      3 => 'status',
      4 => 'created_at',
    ),
  ),
  'staff' => 
  array (
    'title' => 'Staff directory',
    'group' => 'Administration',
    'icon' => 'staff',
    'table' => 'staff',
    'fields' => 
    array (
      'name' => 
      array (
        'label' => 'Full name',
        'type' => 'text',
        'required' => true,
        'max' => 150,
      ),
      'staff_code' => 
      array (
        'label' => 'Employee code',
        'type' => 'text',
        'required' => true,
        'max' => 50,
      ),
      'job_title' => 
      array (
        'label' => 'Job title',
        'type' => 'text',
        'required' => true,
        'max' => 150,
      ),
      'department_id' => 
      array (
        'label' => 'Department',
        'type' => 'reference',
        'required' => false,
        'table' => 'departments',
        'display' => 'name',
      ),
      'phone' => 
      array (
        'label' => 'Work phone (optional)',
        'type' => 'tel',
        'required' => false,
        'max' => 30,
      ),
      'started_on' => 
      array (
        'label' => 'Start date',
        'type' => 'date',
        'required' => false,
      ),
      'status' => 
      array (
        'label' => 'Employment status',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'active',
          1 => 'on_leave',
          2 => 'inactive',
        ),
      ),
    ),
    'columns' => 
    array (
      0 => 'staff_code',
      1 => 'name',
      2 => 'job_title',
      3 => 'department_id',
      4 => 'status',
    ),
    'search' => 
    array (
      0 => 'name',
      1 => 'staff_code',
    ),
  ),
  'departments' => 
  array (
    'title' => 'Departments',
    'group' => 'Administration',
    'icon' => 'grid',
    'table' => 'departments',
    'fields' => 
    array (
      'name' => 
      array (
        'label' => 'Department name',
        'type' => 'text',
        'required' => true,
        'max' => 150,
      ),
      'code' => 
      array (
        'label' => 'Department code',
        'type' => 'text',
        'required' => true,
        'max' => 30,
      ),
      'status' => 
      array (
        'label' => 'Status',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'active',
          1 => 'inactive',
        ),
      ),
    ),
    'columns' => 
    array (
      0 => 'code',
      1 => 'name',
      2 => 'status',
    ),
  ),
  'wards' => 
  array (
    'title' => 'Wards',
    'group' => 'Administration',
    'icon' => 'bed',
    'table' => 'wards',
    'fields' => 
    array (
      'name' => 
      array (
        'label' => 'Ward name',
        'type' => 'text',
        'required' => true,
        'max' => 150,
      ),
      'department_id' => 
      array (
        'label' => 'Department',
        'type' => 'reference',
        'required' => true,
        'table' => 'departments',
        'display' => 'name',
      ),
      'floor' => 
      array (
        'label' => 'Floor / location',
        'type' => 'text',
        'required' => true,
        'max' => 100,
      ),
    ),
    'columns' => 
    array (
      0 => 'name',
      1 => 'department_id',
      2 => 'floor',
    ),
  ),
  'beds' => 
  array (
    'title' => 'Bed directory',
    'group' => 'Administration',
    'icon' => 'bed',
    'table' => 'beds',
    'fields' => 
    array (
      'label' => 
      array (
        'label' => 'Bed label',
        'type' => 'text',
        'required' => true,
        'max' => 50,
      ),
      'ward_id' => 
      array (
        'label' => 'Ward',
        'type' => 'reference',
        'required' => true,
        'table' => 'wards',
        'display' => 'name',
      ),
      'status' => 
      array (
        'label' => 'Operational status',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'available',
          1 => 'out_of_service',
          2 => 'cleaning',
        ),
      ),
    ),
    'columns' => 
    array (
      0 => 'label',
      1 => 'ward_id',
      2 => 'status',
    ),
  ),
  'suppliers' => 
  array (
    'title' => 'Suppliers',
    'group' => 'Administration',
    'icon' => 'box',
    'table' => 'suppliers',
    'fields' => 
    array (
      'name' => 
      array (
        'label' => 'Supplier name',
        'type' => 'text',
        'required' => true,
        'max' => 180,
      ),
      'contact_person' => 
      array (
        'label' => 'Contact person',
        'type' => 'text',
        'required' => false,
        'max' => 150,
      ),
      'phone' => 
      array (
        'label' => 'Phone (optional)',
        'type' => 'tel',
        'required' => false,
        'max' => 30,
      ),
      'address' => 
      array (
        'label' => 'Address',
        'type' => 'textarea',
        'required' => false,
        'max' => 1000,
      ),
      'status' => 
      array (
        'label' => 'Status',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'active',
          1 => 'inactive',
        ),
      ),
    ),
    'columns' => 
    array (
      0 => 'name',
      1 => 'contact_person',
      2 => 'phone',
      3 => 'status',
    ),
    'search' => 
    array (
      0 => 'name',
    ),
  ),
  'purchases' => 
  array (
    'title' => 'Purchase orders',
    'group' => 'Administration',
    'icon' => 'box',
    'table' => 'purchases',
    'fields' => 
    array (
      'supplier_id' => 
      array (
        'label' => 'Supplier',
        'type' => 'reference',
        'required' => true,
        'table' => 'suppliers',
        'display' => 'name',
      ),
      'medicine_id' => 
      array (
        'label' => 'Medicine',
        'type' => 'reference',
        'required' => true,
        'table' => 'medicines',
        'display' => 'name',
      ),
      'quantity' => 
      array (
        'label' => 'Ordered units',
        'type' => 'number',
        'required' => true,
        'min' => 1,
        'max' => 1000000,
      ),
      'unit_cost' => 
      array (
        'label' => 'Unit cost (AFN)',
        'type' => 'money',
        'required' => true,
        'min' => 0,
      ),
      'expected_on' => 
      array (
        'label' => 'Expected delivery',
        'type' => 'date',
        'required' => false,
      ),
      'notes' => 
      array (
        'label' => 'Order notes',
        'type' => 'textarea',
        'required' => false,
        'max' => 2000,
      ),
    ),
    'columns' => 
    array (
      0 => 'supplier_id',
      1 => 'medicine_id',
      2 => 'quantity',
      3 => 'total_minor',
      4 => 'status',
      5 => 'expected_on',
    ),
    'workflow' => true,
  ),
  'assets' => 
  array (
    'title' => 'Equipment & assets',
    'group' => 'Administration',
    'icon' => 'settings',
    'table' => 'assets',
    'fields' => 
    array (
      'asset_tag' => 
      array (
        'label' => 'Asset tag',
        'type' => 'text',
        'required' => true,
        'max' => 80,
      ),
      'name' => 
      array (
        'label' => 'Equipment name',
        'type' => 'text',
        'required' => true,
        'max' => 180,
      ),
      'department_id' => 
      array (
        'label' => 'Department',
        'type' => 'reference',
        'required' => false,
        'table' => 'departments',
        'display' => 'name',
      ),
      'serial_number' => 
      array (
        'label' => 'Serial number',
        'type' => 'text',
        'required' => false,
        'max' => 150,
      ),
      'status' => 
      array (
        'label' => 'Status',
        'type' => 'select',
        'required' => true,
        'options' => 
        array (
          0 => 'operational',
          1 => 'maintenance',
          2 => 'out_of_service',
          3 => 'retired',
        ),
      ),
      'next_service_on' => 
      array (
        'label' => 'Next service date',
        'type' => 'date',
        'required' => false,
      ),
      'notes' => 
      array (
        'label' => 'Maintenance notes',
        'type' => 'textarea',
        'required' => false,
        'max' => 4000,
      ),
    ),
    'columns' => 
    array (
      0 => 'asset_tag',
      1 => 'name',
      2 => 'department_id',
      3 => 'status',
      4 => 'next_service_on',
    ),
  ),
);
