# Architecture — v0.1.0

## Runtime and boundaries

The implementation is plain PHP 8.2+ with a small server-rendered MVC structure, PDO, prepared statements, vanilla JavaScript and local CSS/SVG assets. It is not a Laravel application. There is no build step, framework package manager, background queue, scheduler, hosted AI dependency, or remote asset request. Production dependency selection and any later framework migration should be an explicit engineering decision.

`public/index.php` is the HTTP front controller. `public/router.php` is only for the local PHP development server. Serve **only `public/`**. Never expose the repository root, database schemas, tests, storage or `.env` through a web server.

`app/bootstrap.php` loads environment variables without overriding existing process variables, registers class loading and initializes Kabul time. Configuration is in `config/`. Controllers handle routes and presentation; `HospitalService` owns module writes, validation, permissions and transactional workflow transitions. Views escape user-controlled text. The reference-search JSON endpoint uses allowlisted module definitions. There is no public FHIR or general REST clinical API in this release.

## Schema and relationships

There are 36 application tables. `schema.mysql.sql` targets MySQL/MariaDB; `schema.sqlite.sql` supports isolated development testing. Each has foreign keys and key financial/stock constraints. `schema_migrations` tracks the initial migration. No destructive reset is part of setup.

- `patients` is the registration anchor; appointments, encounters, allergies, notes, vitals, admissions, diagnostics, prescriptions, invoices and specialty records link to it.
- `users` is the authenticated identity and actor source; `staff` is a directory, not a login table.
- `admissions.current_bed_id` and `current_patient_id` are unique nullable assignments. Transfer history is stored separately in `admission_transfers`; the historical admission remains after discharge.
- `medicines` → `medicine_batches` → `stock_movements`; `prescriptions` → `dispensations`. Full requested quantities are allocated from unexpired batches by earliest expiry.
- `service_catalog` → immutable `invoice_items` price snapshots → `invoices` → `payments`. Amounts use integer minor units, not floating-point persistence.
- `form_submissions` associates a request token with its actor, module and resulting record. The same token may only be retried by the same actor/module. State transitions have additional status checks; dispensing and payments have dedicated duplicate protection.
- `audit_logs` records actor, action, entity, record ID, changed field names, time and source IP. Values of clinical notes are not copied into this metadata log.

## Concurrency and integrity

Writes use transactions; MySQL paths use `SELECT ... FOR UPDATE`, and tests use SQLite `BEGIN IMMEDIATE`. Relevant resource rows are locked before capacity, availability, balance or overlap checks. New module writes also lock the acting user for request-token serialization. Theatre reservations serialize through the migration row. These are conservative initial locking choices, not a demonstrated high-throughput design.

Editable records carry `record_version`. A stale edit is rejected instead of overwriting a newer version. Signed clinical encounters, released results, care notes, vital observations, invoices, payments, dispensing and stock receipts do not expose normal overwrite/delete actions. Signed encounters support separate addenda. There is no full signed-result amendment process, accounting reversal workflow, general chart version history, or record merge workflow yet.

The actual MySQL concurrency/isolation behavior, deadlock retry strategy and high-contention workloads require testing on the deployment database. SQLite checks do not establish those properties for MariaDB.

## Roles

Server-side permissions live in `config/permissions.php`. Roles are administrator, reception, doctor, nurse, laboratory, radiology, pharmacist, cashier, manager and blood bank. Unauthorized direct requests are checked independently of menu visibility. Doctors edit/sign their own open encounters unless acting as administrator. Diagnostic result release requires a different authorized user than the result author.

The role model is an initial module-level boundary. It does **not** implement patient-care-team scoping, institution tenancy, purpose-of-use access, guardian/proxy access, emergency break-glass, comprehensive export approval or enforced patient-consent policy. The consent field is documentation only. Shared staff logins are inappropriate.

## Security implemented and limits

Passwords use PHP password hashing; verification preserves the exact entered bytes, including spaces. Password changes revoke other sessions by version, and disabling an account invalidates its sessions. First-use password change, 30-minute inactivity expiry, CSRF, secure-cookie support, restrictive CSP, no-cache responses, failed-sign-in throttling, prepared SQL and output encoding are implemented.

The optional Tazkira field uses authenticated AES-256-GCM encryption and is masked in views. **This does not encrypt the whole chart or database.** Names, notes and most other clinical information remain plaintext in the database. Full-storage encryption, key custody/rotation, TLS, backup encryption, least-privilege database access and administrative controls are deployment work.

Audit entries are append-only through the application UI, but a privileged database operator could alter them. The audit is **not cryptographically tamper-evident or independently retained**. It records field names, not a full before-and-after revision history. Unauthorized-access alerting and SIEM integration are not present.

## User interface and locale

White surfaces, restrained violet accents, visible labels, keyboard focus, mobile navigation, narrow-screen appointment cards, RTL shell, inline errors, confirmations and print layouts are included. No claim of an independent WCAG audit is made. All clinical translation needs human review. The stored calendar is Gregorian; times are Kabul-local rather than a multi-site UTC conversion architecture.

## API outline

Authenticated routes include `GET /dashboard`, `GET/POST /modules/{section}`, `GET /modules/{section}/create`, `GET/POST /modules/{section}/{id}`, and controlled POST workflow actions. `GET /references` serves allowlisted reference labels; `GET /reports?export=csv` exports aggregate metrics only. `GET /health` is a process liveness endpoint, **not** a database readiness or clinical-safety check. There is no unauthenticated clinical data endpoint by design.
