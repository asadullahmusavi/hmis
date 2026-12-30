# Sehat HMIS — Afghanistan

**Command center design · Working local evaluation build**

Stage 3 adds the role-specific workspace, visual ward/bed board, confirmed drag-and-drop transfers, a module directory, grouped forms and table/card views across all existing modules. See [HCI Stage 3](docs/HCI-STAGE-3.md) and the [light command center design system](docs/DESIGN-SYSTEM.md). Existing clinical release gates still apply.

A database-backed hospital-management application with a white, responsive interface, Afghanistan registration fields, explicit role permissions, and linked clinical and operational workflows. Built for PHP 8.2+ and XAMPP's MySQL/MariaDB service. No Composer, Node, remote fonts, CDN, or paid API is required to run the application.

> **Not approved for live patient care.** This release is a substantial first implementation, not a complete international-hospital platform or a certified medical system. Use fictional records while evaluating it. Clinical governance, independent security review, MariaDB validation, backup/restore drills, and the release gates in `docs/PRODUCTION-READINESS.md` remain mandatory before any real deployment. There is no diagnostic, treatment, dosing, or transfusion recommendation engine.

## Start on Windows with XAMPP

1. Extract the source archive so this file is at `D:\hmis\README.md`. Another folder is also supported.
2. Start **MySQL** in the XAMPP control panel. The scripts detect `C:\xampp` or `D:\xampp`.
3. Open PowerShell and run:

```powershell
Set-Location D:\hmis
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\setup-xampp.ps1 -Demo
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\start-xampp.ps1
```

Open `http://127.0.0.1:8080`. The installer asks for your administrator email and a unique temporary password. Change that password on first sign-in. **There is no shared/default administrator password.**

The installer creates the `hmis` database, 36 application tables, the first administrator, and—when `-Demo` is supplied—64 fictional patient records with linked example workflows. It creates `.env` and a random encryption key. It does not drop tables, reset existing passwords, or overwrite existing patient records. Demo seeding refuses a populated patient/department dataset.

The local PHP web server binds only to `127.0.0.1`. Keep its terminal open; press Ctrl+C to stop it. XAMPP Apache is not needed for this local evaluation route. This is not a hospital-network or Internet deployment command.

### Nonstandard installation or database credentials

```powershell
# For another XAMPP location:
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\setup-xampp.ps1 -XamppPath E:\xampp -Demo
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\start-xampp.ps1 -XamppPath E:\xampp -Port 8081
```

For a non-default MySQL password, database name, host or port, **before the first setup**:

```powershell
Copy-Item .env.example .env
notepad .env
```

Edit `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD`. For training data also set `DEMO_MODE=true`. Leave an initially empty `APP_KEY` blank: the installer generates it once. Never replace a non-empty key on an existing installation. The default `root` account with an empty password is a local XAMPP convenience only, never a production configuration. To create an empty evaluation workspace, omit `-Demo`.

A working PDO MySQL extension is required. Check the installed PHP with:

```powershell
C:\xampp\php\php.exe scripts\check.php
```

## What works in this release

| Area | Implemented workflows |
|---|---|
| Registration | Patient IDs, optional Tazkira with field encryption, optional phone, father/family name, province/district, estimated or unknown birth date, language and privacy-notice status, search and patient activity view. |
| Scheduling and clinical records | Clinician appointments with overlap checks, arrival/completion/cancellation, outpatient/emergency/inpatient encounter types, vital signs, allergy records, care notes and addenda, clinician-owned encounters, sign-and-lock. |
| Admissions | Ward/bed directory, one active admission per patient, occupied-bed conflict protection, bed transfer history, discharge summary, previous bed moved to cleaning. |
| Laboratory and radiology | Orders, specimen/study progression, preliminary results, units/ranges/manual flags for laboratory results, a second authorized user required for release, released results locked. |
| Pharmacy | Medicine catalog, batch receipts, expiry tracking, reorder overview, prescriptions linked to encounters, review confirmation before dispensing, earliest-expiry-first stock deductions and movement ledger. |
| Finance | Service catalog, invoices, discounts, payments, expenses, controlled double-entry ledger and budgets. ACCA-oriented management working papers include comparative performance, ratios, monthly trends, receivables aging and GL reconciliation, budget exceptions and close-readiness checks. See [Finance](docs/FINANCE.md). |
| Specialty registers | Theatre scheduling with overlap checks and recorded consent/checklist requirements; maternity, referral and blood-inventory registers. These are not complete specialist clinical systems. |
| Administration | Staff directory, departments, wards, beds, suppliers, single-line purchase approval/full receipt, equipment/maintenance register, role-based user accounts, password changes, disable/re-enable access, audit event viewer. |

There are **27 module sections**, plus overview, reports, user access, audit and account pages. The application stores records in the database; it is not a static interface or a collection of placeholder dashboards.

### Afghanistan localization

AFN is stored as integer minor units and displayed to two decimal places. The timezone is `Asia/Kabul`. Registration offers 34 province names plus “Not recorded,” optional identity/phone fields and Dari/Pashto/English patient-language choices. The interface has English plus **partial Dari and Pashto translations with RTL layout**. Dates currently use the **Gregorian calendar**. Complete clinical translation, Jalali date entry, terminology governance and local regulatory review are not finished.

### Training records, not actual people

`-Demo` creates 64 fictional patients, 8 departments, 4 wards, 36 beds, 15 active admissions, 79 encounters, today's appointments, preliminary diagnostic orders, prescriptions, stock, invoices/payments, and administrative examples. Counts are initial seed values; they change as you use the application. Names may coincidentally match real people. Addresses, identifiers, prices, clinical text and catalog entries are synthetic or illustrative, not real patient or market data.

The demonstration clinician/department accounts have randomly generated, undistributed passwords. Create named test users in **User access** to test role-specific sign-in and independent diagnostic release. The staff directory itself does not create login access. Do not mix the training database with genuine patient records.

## Workflow checks worth trying

- Register a patient, book a clinician appointment, mark arrival, create an encounter, enter a note, sign it, and add a separate addendum. Signing blocks edits to the original encounter.
- Admit a patient to an available bed, try assigning the same bed to someone else, transfer to another bed, inspect transfer history, then discharge with a summary.
- Enter a lab result with one authorized account and release it using a different authorized account. A self-review attempt is rejected. Critical flags are **not** automated notifications.
- Create an invoice from the service catalog, make two partial payments and try an overpayment. Re-submitting the same payment request must not produce another receipt.
- Receive an unexpired batch, prescribe through an open encounter, then dispense as a pharmacist after review. Insufficient stock cannot be partially or silently deducted.

## GitHub and the main branch

Repository: `https://github.com/asadullahmusavi/hmis.git`. This project uses **only `main`**.

To install a fresh local copy after the source is published:

```powershell
git clone --branch main https://github.com/asadullahmusavi/hmis.git D:\hmis
Set-Location D:\hmis
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\setup-xampp.ps1 -Demo
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\start-xampp.ps1
```

For a local clone that is already connected to this repository, review and commit your local changes before pulling updates:

```powershell
git status
git pull --ff-only origin main
```

Never commit `.env`, real patient data, database files, backups, access tokens, or private keys. The included `publish-main.ps1` is a historical helper for the initial publication to an **empty** repository; do not run it against this populated repository. Use normal Git commits and pushes to `main` instead. No force-push or additional branch is needed.

## Tests and verification

The delivered build passed **72 domain/security checks**, **33 real-HTTP form/access checks**, and **64 page smoke checks**. All **37 PHP files** passed syntax checks, and JavaScript syntax was checked. Desktop/mobile/RTL rendering was inspected; the mobile appointment queue was corrected to retain readable names.

These results used **isolated SQLite**, not your MariaDB instance. The environment lacked PDO database drivers, so the PHP runs used the explicitly gated test-only SQLite FFI adapter. The actual XAMPP installer, PowerShell execution and MySQL/MariaDB path were **not run here**. A passing report is not clinical validation or a penetration test. See `docs/TEST-REPORT.md` and the included machine-readable reports for the exact boundary.

For normal developer environments with PDO SQLite:

```powershell
C:\xampp\php\php.exe tests\run.php
# Optional HTTP checks require Python 3.10+:
$env:HMIS_PHP = 'C:\xampp\php\php.exe'
python tests\http_smoke.py
```

Tests create temporary databases and do not use the configured hospital database. The FFI adapter is not needed or enabled for normal XAMPP use. A GitHub Actions workflow is included for native PDO SQLite checks; it has not run on the remote repository.

## Backup and documentation

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\backup-local.ps1 -Database hmis
```

This creates a **plaintext local SQL backup**, prompts for the database password, and never changes the source database. Supply matching connection parameters for non-default settings. Protect backups and a separate copy of `APP_KEY`; test restores into a separate database. Backups are excluded from Git. This script has not been executed on Windows here.

- `docs/HCI-STAGE-3.md`: new workspace, board, controls and test boundaries.
- `docs/ARCHITECTURE.md`: application flow, data relationships, roles and transaction boundaries.
- `docs/PRODUCTION-READINESS.md`: missing capabilities and deployment/clinical release gates.
- `docs/TEST-REPORT.md`: executed checks and explicit verification gaps.
- `docs/XAMPP-APACHE.md`: optional local Apache configuration and troubleshooting.
- `docs/DATA-DICTIONARY.md`: table and field inventory.
- `SECURITY.md`: sensitive-data and vulnerability-reporting boundaries.

License: MIT. No real patient data, credentials, external font files or compiled dependencies are distributed.


### Update an existing finance installation (local evaluation)

Stop the running PHP server, keep MySQL running and back up the database.
From the existing repository, use a fast-forward pull. If finance setup is
not yet installed, run the existing CLI upgrade after the backup; this only
creates the finance tables and starter accounts.

```powershell
Set-Location D:\hmis
git pull --ff-only origin main
# Only if the finance schema is not installed:
# C:\xampp\php\php.exe scripts\upgrade-finance.php
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\start-xampp.ps1 -Port 5000
```

Open http://127.0.0.1:5000/finance. The analysis upgrade itself requires no new migration.

## Reviewed finance and accounting workspace

The enhanced accounting command center at `/accounting` adds a controlled double-entry ledger, supplier subledger, budgets, reconciliation and 15 financial working papers. Existing operational billing remains available. Review [finance setup](docs/FINANCE-ACCOUNTING.md), [report papers](docs/FINANCE-REPORT-PAPERS.md) and [data dictionary](docs/FINANCE-DATA-DICTIONARY.md). The explicit `scripts/upgrade-accounting.ps1 -Apply` migration does not run on normal startup. It preserves the earlier finance module and refuses to activate if that module contains journal, period or budget history requiring conversion. The two ledgers cannot be operated simultaneously.

### Finance controls and access-management upgrade

The `/accounting` workspace now includes an approval inbox, six-month trends, journal
search and a transactionally enforced close-readiness checklist. User administration
adds versioned role/status edits, session revocation, protected built-in roles,
optional custom permission profiles and a searchable, role-scoped activity log.
See [Finance and access upgrade](docs/FINANCE-ACCESS-UPGRADE.md) for the optional
additive migration, test boundaries and secure administrator recovery.

After updating `main` and backing up the database, start the existing local installation
on port 5000 with the new helper. Passwords are prompted securely, never hardcoded:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\update-local.ps1 -ApplyAccess -ResetAdminPassword -Port 5000
```

This does not activate or convert the older finance ledger automatically. No production
records or administrator passwords are changed merely by pulling this source code.

## Catalog Trash (local evaluation)

After backing up the existing database, run `php scripts/upgrade-trash.php` using your XAMPP PHP executable. The additive migration is idempotent and does not change or delete any existing record. In the sidebar, administrators can open System → Trash. On an unused medicine, supplier or service catalog detail page, choose Move to Trash, enter a reason and confirm. Incoming database references block deletion; the archived copy is encrypted with the existing APP_KEY. Restore preserves the original ID, data and prior status while incrementing record_version. Permanent delete requires an administrator password, a reason, typed DELETE and a 30-day minimum recovery period. No automatic or bulk purge. Audit history remains; backups may retain copies. Clinical, financial, staff, user and other records are not eligible. No claim of production regulatory compliance. Preserve the original APP_KEY and backups.

## Patient registry lifecycle (local evaluation)

After a database backup run `php scripts/upgrade-patient-registry.php` using XAMPP PHP. This installs the existing Trash schema if necessary plus two additive tables for registry states and encrypted decision history. No existing patients are changed by migration. Open a patient detail, then **Manage patient** or **Move to Trash**. Only an unused, unlinked registration can move to Trash; every incoming database foreign key is checked and no cascading removal is allowed. Restore retains the original MRN and ID. Permanent removal additionally requires administrator password, typed DELETE, 30-day minimum recovery period and an explicit applicable retention/legal-hold review; no automatic purge or claim of legal compliance. Archive preserves existing records and hides the patient from active lists/new care selectors; unfinished care/billing blocks archiving. Reactivation restores active selection. Duplicate merge is a conservative identity link: only unused source, active target, matching exact demographics and corroborating information, no conflicts, administrator password and explicit review. Both patient IDs/MRNs and all clinical/financial history are retained; no clinical or financial data is transferred, combined or rewritten. Undo is audited. Archived and merged identities remain readable and searchable under Patients → registry tabs. Cases with linked histories require a separate clinical reconciliation procedure. Keep backups and APP_KEY private; use only synthetic data until clinical governance and production release gates are satisfied.
