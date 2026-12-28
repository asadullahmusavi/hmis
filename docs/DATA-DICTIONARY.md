# Data dictionary — initial schema

This is a structural inventory, not a clinical terminology standard. Types below are the MySQL/MariaDB definitions. Foreign keys and constraints remain authoritative in `database/schema.mysql.sql`.

## schema_migrations

```sql
  version VARCHAR(80) PRIMARY KEY,
  applied_at DATETIME NOT NULL
```

## users

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role VARCHAR(40) NOT NULL,
  active INTEGER NOT NULL DEFAULT 1,
  auth_version INTEGER NOT NULL DEFAULT 1,
  must_change_password INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
```

## login_attempts

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  email_hash VARCHAR(64) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  success INTEGER NOT NULL,
  created_at DATETIME NOT NULL
```

## audit_logs

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  entity VARCHAR(80) NOT NULL,
  entity_id BIGINT UNSIGNED NULL,
  field_names TEXT NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  created_at DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id)
```

## departments

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  code VARCHAR(30) NOT NULL UNIQUE,
  status VARCHAR(30) NOT NULL DEFAULT 'active',
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id)
```

## patients

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  mrn VARCHAR(50) NOT NULL UNIQUE,
  name VARCHAR(150) NOT NULL,
  father_name VARCHAR(150) NULL,
  sex VARCHAR(30) NOT NULL,
  date_of_birth DATE NULL,
  birth_date_estimated VARCHAR(30) NOT NULL DEFAULT 'unknown',
  phone VARCHAR(30) NULL,
  province VARCHAR(80) NOT NULL,
  district VARCHAR(150) NULL,
  address TEXT NULL,
  national_id TEXT NULL,
  emergency_contact VARCHAR(200) NULL,
  preferred_language VARCHAR(40) NOT NULL,
  consent_status VARCHAR(40) NOT NULL,
  is_demo INTEGER NOT NULL DEFAULT 0,
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id)
```

## appointments

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  patient_id BIGINT UNSIGNED NOT NULL,
  doctor_id BIGINT UNSIGNED NOT NULL,
  department_id BIGINT UNSIGNED NOT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  duration_minutes INTEGER NOT NULL,
  reason TEXT NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'scheduled',
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY(patient_id) REFERENCES patients(id),
  FOREIGN KEY(doctor_id) REFERENCES users(id),
  FOREIGN KEY(department_id) REFERENCES departments(id)
```

## encounters

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  patient_id BIGINT UNSIGNED NOT NULL,
  clinician_id BIGINT UNSIGNED NOT NULL,
  kind VARCHAR(30) NOT NULL,
  chief_complaint TEXT NOT NULL,
  clinical_notes TEXT NULL,
  diagnosis TEXT NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'open',
  signed_at DATETIME NULL,
  signed_by BIGINT UNSIGNED NULL,
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY(patient_id) REFERENCES patients(id),
  FOREIGN KEY(clinician_id) REFERENCES users(id),
  FOREIGN KEY(signed_by) REFERENCES users(id)
```

## vitals

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  patient_id BIGINT UNSIGNED NOT NULL,
  encounter_id BIGINT UNSIGNED NULL,
  recorded_at DATETIME NOT NULL,
  temperature_c DECIMAL(5,2) NULL,
  pulse_bpm INTEGER NULL,
  respirations INTEGER NULL,
  systolic INTEGER NULL,
  diastolic INTEGER NULL,
  spo2 DECIMAL(5,2) NULL,
  weight_kg DECIMAL(6,2) NULL,
  height_cm DECIMAL(5,2) NULL,
  notes TEXT NULL,
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY(patient_id) REFERENCES patients(id),
  FOREIGN KEY(encounter_id) REFERENCES encounters(id)
```

## notes

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  patient_id BIGINT UNSIGNED NOT NULL,
  encounter_id BIGINT UNSIGNED NULL,
  note_type VARCHAR(40) NOT NULL,
  body TEXT NOT NULL,
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY(patient_id) REFERENCES patients(id),
  FOREIGN KEY(encounter_id) REFERENCES encounters(id)
```

## allergies

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  patient_id BIGINT UNSIGNED NOT NULL,
  substance VARCHAR(200) NOT NULL,
  reaction TEXT NOT NULL,
  status VARCHAR(30) NOT NULL,
  notes TEXT NULL,
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY(patient_id) REFERENCES patients(id)
```

## wards

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  department_id BIGINT UNSIGNED NOT NULL,
  floor VARCHAR(100) NOT NULL,
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY(department_id) REFERENCES departments(id)
```

## beds

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  label VARCHAR(50) NOT NULL UNIQUE,
  ward_id BIGINT UNSIGNED NOT NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'available',
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY(ward_id) REFERENCES wards(id)
```

## admissions

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  patient_id BIGINT UNSIGNED NOT NULL,
  bed_id BIGINT UNSIGNED NOT NULL,
  current_bed_id BIGINT UNSIGNED NULL UNIQUE,
  current_patient_id BIGINT UNSIGNED NULL UNIQUE,
  doctor_id BIGINT UNSIGNED NOT NULL,
  reason TEXT NOT NULL,
  admitted_at DATETIME NOT NULL,
  discharged_at DATETIME NULL,
  discharge_summary TEXT NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'active',
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY(patient_id) REFERENCES patients(id),
  FOREIGN KEY(bed_id) REFERENCES beds(id),
  FOREIGN KEY(current_bed_id) REFERENCES beds(id),
  FOREIGN KEY(current_patient_id) REFERENCES patients(id),
  FOREIGN KEY(doctor_id) REFERENCES users(id)
```

## lab_orders

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  patient_id BIGINT UNSIGNED NOT NULL,
  encounter_id BIGINT UNSIGNED NULL,
  test_name VARCHAR(200) NOT NULL,
  specimen VARCHAR(150) NOT NULL,
  priority VARCHAR(30) NOT NULL,
  clinical_details TEXT NULL,
  result_text TEXT NULL,
  units VARCHAR(100) NULL,
  reference_range VARCHAR(200) NULL,
  result_flag VARCHAR(30) NULL,
  resulted_by BIGINT UNSIGNED NULL,
  released_by BIGINT UNSIGNED NULL,
  released_at DATETIME NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'ordered',
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY(patient_id) REFERENCES patients(id),
  FOREIGN KEY(encounter_id) REFERENCES encounters(id),
  FOREIGN KEY(resulted_by) REFERENCES users(id),
  FOREIGN KEY(released_by) REFERENCES users(id)
```

## radiology_orders

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  patient_id BIGINT UNSIGNED NOT NULL,
  encounter_id BIGINT UNSIGNED NULL,
  study VARCHAR(200) NOT NULL,
  modality VARCHAR(40) NOT NULL,
  priority VARCHAR(30) NOT NULL,
  clinical_details TEXT NULL,
  result_text TEXT NULL,
  resulted_by BIGINT UNSIGNED NULL,
  released_by BIGINT UNSIGNED NULL,
  released_at DATETIME NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'ordered',
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY(patient_id) REFERENCES patients(id),
  FOREIGN KEY(encounter_id) REFERENCES encounters(id),
  FOREIGN KEY(resulted_by) REFERENCES users(id),
  FOREIGN KEY(released_by) REFERENCES users(id)
```

## medicines

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(180) NOT NULL,
  strength VARCHAR(100) NOT NULL,
  dosage_form VARCHAR(40) NOT NULL,
  unit VARCHAR(60) NOT NULL,
  reorder_level INTEGER NOT NULL DEFAULT 20,
  status VARCHAR(30) NOT NULL DEFAULT 'active',
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  CHECK(reorder_level>=0)
```

## suppliers

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(180) NOT NULL,
  contact_person VARCHAR(150) NULL,
  phone VARCHAR(30) NULL,
  address TEXT NULL,
  status VARCHAR(30) NOT NULL,
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id)
```

## medicine_batches

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  medicine_id BIGINT UNSIGNED NOT NULL,
  batch_number VARCHAR(100) NOT NULL,
  expires_on DATE NOT NULL,
  quantity_received INTEGER NOT NULL,
  quantity_available INTEGER NOT NULL,
  unit_cost_minor BIGINT NOT NULL,
  supplier_id BIGINT UNSIGNED NULL,
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY(medicine_id) REFERENCES medicines(id),
  FOREIGN KEY(supplier_id) REFERENCES suppliers(id),
  UNIQUE(medicine_id,batch_number),
  CHECK(quantity_available>=0),
  CHECK(quantity_received>0),
  CHECK(unit_cost_minor>=0)
```

## prescriptions

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  patient_id BIGINT UNSIGNED NOT NULL,
  encounter_id BIGINT UNSIGNED NOT NULL,
  medicine_id BIGINT UNSIGNED NOT NULL,
  prescriber_id BIGINT UNSIGNED NOT NULL,
  quantity INTEGER NOT NULL,
  instructions TEXT NOT NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'prescribed',
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY(patient_id) REFERENCES patients(id),
  FOREIGN KEY(encounter_id) REFERENCES encounters(id),
  FOREIGN KEY(medicine_id) REFERENCES medicines(id),
  FOREIGN KEY(prescriber_id) REFERENCES users(id),
  CHECK(quantity>0)
```

## dispensations

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  prescription_id BIGINT UNSIGNED NOT NULL UNIQUE,
  dispensed_by BIGINT UNSIGNED NOT NULL,
  quantity INTEGER NOT NULL,
  request_key VARCHAR(64) NOT NULL UNIQUE,
  created_at DATETIME NOT NULL,
  FOREIGN KEY(prescription_id) REFERENCES prescriptions(id),
  FOREIGN KEY(dispensed_by) REFERENCES users(id)
```

## stock_movements

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  batch_id BIGINT UNSIGNED NOT NULL,
  kind VARCHAR(30) NOT NULL,
  quantity INTEGER NOT NULL,
  prescription_id BIGINT UNSIGNED NULL,
  user_id BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  FOREIGN KEY(batch_id) REFERENCES medicine_batches(id),
  FOREIGN KEY(prescription_id) REFERENCES prescriptions(id),
  FOREIGN KEY(user_id) REFERENCES users(id)
```

## service_catalog

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(180) NOT NULL,
  department_id BIGINT UNSIGNED NULL,
  price_minor BIGINT NOT NULL,
  status VARCHAR(30) NOT NULL,
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY(department_id) REFERENCES departments(id),
  CHECK(price_minor>=0)
```

## invoices

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  number VARCHAR(50) NOT NULL UNIQUE,
  patient_id BIGINT UNSIGNED NOT NULL,
  subtotal_minor BIGINT NOT NULL,
  discount_minor BIGINT NOT NULL DEFAULT 0,
  total_minor BIGINT NOT NULL,
  paid_minor BIGINT NOT NULL DEFAULT 0,
  status VARCHAR(30) NOT NULL,
  request_key VARCHAR(64) NOT NULL UNIQUE,
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY(patient_id) REFERENCES patients(id),
  CHECK(total_minor>=0),
  CHECK(paid_minor>=0),
  CHECK(paid_minor<=total_minor)
```

## invoice_items

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  invoice_id BIGINT UNSIGNED NOT NULL,
  service_id BIGINT UNSIGNED NOT NULL,
  description VARCHAR(180) NOT NULL,
  quantity INTEGER NOT NULL,
  unit_price_minor BIGINT NOT NULL,
  total_minor BIGINT NOT NULL,
  FOREIGN KEY(invoice_id) REFERENCES invoices(id),
  FOREIGN KEY(service_id) REFERENCES service_catalog(id),
  CHECK(quantity>0),
  CHECK(total_minor>=0)
```

## payments

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  receipt_number VARCHAR(50) NOT NULL UNIQUE,
  invoice_id BIGINT UNSIGNED NOT NULL,
  amount_minor BIGINT NOT NULL,
  method VARCHAR(40) NOT NULL,
  reference VARCHAR(150) NULL,
  request_key VARCHAR(64) NOT NULL UNIQUE,
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY(invoice_id) REFERENCES invoices(id),
  CHECK(amount_minor>0)
```

## expenses

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  category VARCHAR(40) NOT NULL,
  description VARCHAR(400) NOT NULL,
  amount_minor BIGINT NOT NULL,
  spent_on DATE NOT NULL,
  reference VARCHAR(100) NULL,
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  CHECK(amount_minor>0)
```

## surgeries

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  patient_id BIGINT UNSIGNED NOT NULL,
  doctor_id BIGINT UNSIGNED NOT NULL,
  procedure_name VARCHAR(250) NOT NULL,
  theatre VARCHAR(100) NOT NULL,
  scheduled_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  duration_minutes INTEGER NOT NULL,
  consent_status VARCHAR(30) NOT NULL,
  checklist_status VARCHAR(30) NOT NULL,
  notes TEXT NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'scheduled',
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY(patient_id) REFERENCES patients(id),
  FOREIGN KEY(doctor_id) REFERENCES users(id)
```

## maternity

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  patient_id BIGINT UNSIGNED NOT NULL,
  visit_date DATE NOT NULL,
  gestational_weeks INTEGER NULL,
  visit_type VARCHAR(40) NOT NULL,
  assessment TEXT NOT NULL,
  plan TEXT NULL,
  next_visit DATE NULL,
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY(patient_id) REFERENCES patients(id)
```

## blood_units

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  unit_number VARCHAR(100) NOT NULL UNIQUE,
  blood_group VARCHAR(20) NOT NULL,
  component VARCHAR(30) NOT NULL,
  collected_on DATE NOT NULL,
  expires_at DATETIME NOT NULL,
  screening_status VARCHAR(30) NOT NULL,
  status VARCHAR(30) NOT NULL,
  notes TEXT NULL,
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id)
```

## referrals

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  patient_id BIGINT UNSIGNED NOT NULL,
  destination VARCHAR(200) NOT NULL,
  reason TEXT NOT NULL,
  priority VARCHAR(30) NOT NULL,
  status VARCHAR(30) NOT NULL,
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY(patient_id) REFERENCES patients(id)
```

## staff

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  staff_code VARCHAR(50) NOT NULL UNIQUE,
  job_title VARCHAR(150) NOT NULL,
  department_id BIGINT UNSIGNED NULL,
  phone VARCHAR(30) NULL,
  started_on DATE NULL,
  status VARCHAR(30) NOT NULL,
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY(department_id) REFERENCES departments(id)
```

## purchases

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  supplier_id BIGINT UNSIGNED NOT NULL,
  medicine_id BIGINT UNSIGNED NOT NULL,
  quantity INTEGER NOT NULL,
  unit_cost_minor BIGINT NOT NULL,
  total_minor BIGINT NOT NULL,
  expected_on DATE NULL,
  notes TEXT NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'draft',
  batch_id BIGINT UNSIGNED NULL,
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY(supplier_id) REFERENCES suppliers(id),
  FOREIGN KEY(medicine_id) REFERENCES medicines(id),
  FOREIGN KEY(batch_id) REFERENCES medicine_batches(id),
  CHECK(quantity>0),
  CHECK(total_minor>=0)
```

## assets

```sql
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  asset_tag VARCHAR(80) NOT NULL UNIQUE,
  name VARCHAR(180) NOT NULL,
  department_id BIGINT UNSIGNED NULL,
  serial_number VARCHAR(150) NULL,
  status VARCHAR(30) NOT NULL,
  next_service_on DATE NULL,
  notes TEXT NULL,
  record_version INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY(department_id) REFERENCES departments(id)
```

## form_submissions

```sql
  request_key VARCHAR(64) PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  module VARCHAR(80) NOT NULL,
  record_id BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  FOREIGN KEY(user_id) REFERENCES users(id)
```
