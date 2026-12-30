# Finance controls, users, permissions and activity review

## What changed

The reviewed `/accounting` workspace now has a unified approval inbox for draft
journals, budget revisions and reconciliation papers. Filter by type, preparer
ownership and literal text; totals are not limited to the displayed page. Evidence
opens the existing review workflow. No bulk or self-approval shortcut was added.
The dashboard includes a six-calendar-month income/expense/cash trend and balanced
summary-card rows. Journal search covers voucher number, reference and description.

`/accounting/close` uses the same checks as the final transactional close. It blocks
unresolved drafts, source coverage differences, out-of-balance individual vouchers,
trial-balance differences, patient/supplier control differences, earlier open periods
and incomplete periods. Every used cash account requires an independently approved
period-end reconciliation that still matches the ledger. Audit event ordering detects
later backdated postings, even offsetting entries in the same second. Missing approval
evidence fails closed. These are application controls, not a bank-statement transaction
matching engine or an audit opinion. External transactions not recorded in HMIS,
accounting judgments, opening balances, disclosures and valuation still need review.

## Access administration

`/users` supports search, role/status filters, paginated records, named-account creation,
profile edits, explicit role/status changes and session revocation. Administrative
writes require the current administrator's password. Edits compare the saved session
version to reject stale updates. Role/status changes invalidate affected sessions.
Self-demotion, self-disable and removal of the last active administrator are blocked.
Passwords are never shown in forms or included in activity metadata.

`/roles` shows the built-in permission matrix. Built-in roles remain protected code
configuration. Optional custom roles select only registered permissions; no wildcard,
user-administration, unrestricted audit or legacy-ledger grants are accepted. Action
permissions require the corresponding view permission. A role needs an accessible
landing page. Changing a custom role invalidates all assigned users' sessions;
active users must be reassigned or disabled before deactivating their role.

All routes still enforce permissions on the server. Changing a checkbox or forging a
URL does not bypass authorization or the finance maker/checker separation.

## Activity review

`/audit` offers date, actor, changed-user, exact action and entity filters, pagination,
and formula-safe CSV export. Exports include all matches up to 10,000 events; larger
selections are rejected rather than silently truncated. Administrators see system
activity. Controllers and financial auditors have finance-only audit access; arbitrary
filters cannot expose clinical or authentication events to them. Logins, failed login
attempts, access denials, role changes, session revocation and CLI recovery are recorded
without plaintext credentials. No edit/delete log route is exposed.

This is an application audit log, not an immutable external archive. Database
administrators require separately monitored access and secured backups.

## Migration and Windows use

Back up the database and original APP_KEY, stop the previous PHP server, and leave
XAMPP MySQL running. Apply the additive `004_access_roles` migration explicitly:

```powershell
C:\xampp\php\php.exe scripts\upgrade-access.php --apply
```

It adds one table and a migration marker. It does not change existing accounts,
passwords, built-in grants, clinical data or finance records. Existing built-in roles
and the finance improvements work without this optional custom-role table. No HTTP
request applies the migration. Production requires a separately reviewed procedure.
The existing `003_accounting` installation/cutover gate is unchanged; do not bypass
its protection against a populated earlier ledger.

After a safe fast-forward pull of `main`, this command runs the local upgrade helper:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\update-local.ps1 -ApplyAccess -ResetAdminPassword -Port 5000
```

It detects C:\xampp or D:\xampp (or accepts `-XamppPath`), refuses an occupied port,
checks PHP, applies only the explicitly requested role migration, asks for an existing
active administrator email and twice for a hidden temporary password, then starts the
loopback server. It never force-kills other processes. The password crosses a UTF-8
stdin pipe, not command-line arguments, environment variables or a file. It resets only
the selected active administrator, does not create/enable an account, revokes existing
sessions, and requires a new password on next sign-in. Sign-in rate limits are retained.
Recovery requires authorized operating-system and database access. The PHP CLI recovery
entry point is not a web route.

For password recovery only, use `scripts/reset-admin-password.ps1`. To run without
changing credentials, omit `-ResetAdminPassword`. Preserve `.env` and APP_KEY.

## Verification boundary

The implementation's local test run used isolated synthetic SQLite through the
explicitly gated FFI test adapter: 79 existing domain checks, 55 accounting checks,
25 new access checks, 171 existing HTTP checks, 81 accounting HTTP checks and 29 new
access/recovery HTTP checks passed. PHP/JavaScript syntax checks also passed. The
PHP 8.4 test adapter was updated to avoid a deprecated static FFI cast.

Fourteen static browser renders of the actual generated HTML were checked at 1440px
and 390px with no document-width overflow. Browser policy prevented direct local URL
navigation, so these rendering checks are not a claim of full browser interaction
coverage. Actual server/form behavior was checked separately by the HTTP suites.

GitHub Actions additionally defines native PDO SQLite, isolated MariaDB 10.11 finance
checks (including the new role-table migration) and Windows PowerShell 5.1 parser
checks. Consult the exact commit's workflow result for their execution status. The
user's Windows/XAMPP instance, real database, live accounting cutover, concurrency,
backup restoration and production certification are not validated by these tests.

## Preserve the current design

This upgrade preserves theme commit `cc67bbb8b0060923f75c1150855a6dbb6a2d0f38`
and the newer HCI commit `eb9d8b8cf6298599fb187504739858a5f18310df`.
The CMYK stylesheet, workspace palette, favicon, clinical dashboard and guest styling
are preserved. New finance/access controls use the shared theme tokens rather than
introducing a competing palette. The shared CMYK and HCI layers remain after the new access stylesheet; their
styles, scripts, translations, form feedback and navigation changes are preserved.

The Windows check also exercises hidden confirmation and a Unicode UTF-8 stdin pipe
using a synthetic mock process on Windows PowerShell 5.1. This is not execution
against the user's XAMPP installation or database.
