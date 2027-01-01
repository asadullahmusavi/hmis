# Patient visits and recoverable deletion

Run the additive local upgrade after backing up the configured database and original APP_KEY:

    php scripts/upgrade-patient-recovery.php

This registers migration 012_patient_recovery_visits for MySQL/MariaDB and SQLite.
The migration adds patients.is_deleted (default 0), encounters.visit_started_at
(nullable date/time), and encounters.follow_up_date (nullable date).
Existing visits have no invented dates, and no existing rows are deleted.

## Patient visit workflow

Start a patient visit, select the patient and visit type, record the reason,
diagnosis if known, assessment and treatment plan, and optional follow-up.
Saving creates an open visit. Signing retains the existing review requirement
and locks the original clinical record. Linked care actions use the existing
permission checks and patient/encounter validation.

## Force delete patient (recoverable)

Available only to the built-in admin role after the migration. The existing
ordinary Trash flow for unused catalog/registration records is unchanged.

Review the linked-record counts, enter a reason, confirm, and verify the
current administrator password. A single transaction marks the patient
is_deleted=1, adds the registry exclusion, and creates a linked-patient entry
in record_trash. Clinical records are hidden through the patient's marker;
original rows, identities, foreign keys, signed results, stock movements,
invoices, payments and financial ledger entries are not physically removed.

Unfinished care/billing and retained merge identities block force deletion.
Do not bypass these safeguards or directly edit is_deleted.

Restore via Trash, using the administrator password and a reason. The same
transaction clears the flag and registry exclusion, restores the original
clinical visibility, and closes the Trash entry with an audit event. Review
possible duplicate registrations first. Linked patient entries cannot be
permanently purged through the application; there is no automatic expiration.

This is logical administrative recovery, not file-system recovery, secure
erasure or clinical/legal retention validation. It does not replace tested
backups or a reviewed production process.
