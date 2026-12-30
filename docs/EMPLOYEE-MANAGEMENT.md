# Employee management

Open Employee management in the main navigation. The existing staff directory remains the source of employee identity. HR data is stored in three additive tables (hr_attendance, hr_contracts, hr_payroll), with foreign keys to staff and the user who performed each action.

## Upgrade
Back up the database and APP_KEY; run `php scripts/upgrade-hr.php --apply` from the local project. MySQL and SQLite migrations are supported. No existing table is dropped, no employee record is overwritten, and no live sample data is inserted automatically. For a separate training database configured with DEMO_MODE=true, run `php scripts/seed-hr-demo.php --apply` to create three clearly fictional employees, signed training contracts, attendance and draft salaries for the previous month.

## Workflow
1. Add employees in the existing staff directory.
2. Record the agreed salary and contract terms. A contract draft can be signed or cancelled; signed contracts are immutable and cannot overlap. An explicit end date is required. Contract renewals are new records.
3. Record completed shifts, absence, leave, holiday or off days. One attendance record per employee and date. Overnight completed shifts up to 24 hours are allowed. Unrecorded dates are not automatically absent.
4. Prepare one payroll draft per employee/month. Exactly one signed contract must cover the entire month. The contractual monthly salary is copied; attendance is snapshotted, and manually approved allowances and deductions require a reason. Partial months and split contracts are not automatically calculated.
5. A different authorized user approves after month end. Any attendance change requires a draft refresh. Approved months lock attendance. Record an actual payment date and reference after external payment; repeat payment is prevented.
6. Use the existing Printing Center preview with paper, logo, margins, PDF saving and audited requests for employee profiles, attendance entries, contracts, payslips, monthly attendance registers and monthly payroll registers. Register previews include up to 500 entries and can be narrowed by employee.

## Authorization and limitations
Manager: employee/attendance/contract management. Accountant: payroll preparation and salary review. Finance controller: approval and recording payment. Administrator: all permissions, but no self-approval. Custom roles can select explicit HR permissions. Payroll does not automatically transfer money, create accounting ledger entries, apply statutory withholding, calculate partial-month proration, or enforce a leave accrual policy. Review employment terms and payroll policies before production use. Do not seed real personal information into the public repository. Print audits record requests rather than physical output.

Fingerprint devices and review: see [Fingerprint attendance](FINGERPRINT-ATTENDANCE.md). Device-linked attendance remains subject to the existing payroll review and lock.
