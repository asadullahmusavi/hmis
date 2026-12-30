# Sehat HMIS — Workspace 2030

The new screen layer uses a high-contrast navy navigation rail, a calm teal
action palette, generous page headers, consistent card geometry, clearer table
headers and responsive record actions. It retains all existing workflows,
permissions, localized direction, form validation and print styles. This is a
design direction, not a claim of compliance with any future UI standard.

## Printing

Print / PDF actions are available directly from supported clinical and billing
record lists and card views, laboratory and imaging tables, the latest patient
vital observation, daily operational summary (when permitted), finance
performance, journal, supplier-bill and reconciliation registers. All added
links use the existing permission-checked audited PrintCenter routes. They do
not bypass result-release rules, record-version checks or print settings.
The finance performance link prints the **currently applied** period.

## Fictional finance scenario (explicit opt-in)

Use only the local training database with APP_ENV=local and DEMO_MODE=true,
original synthetic DEMO patients and no non-demo patients. Keep MySQL running,
stop the PHP server, and back up the database and APP_KEY first.

From the project directory (adjust the XAMPP path if necessary):

    & 'C:\xampp\php\php.exe' .\scripts\seed-finance-2030.php
    & 'C:\xampp\php\php.exe' .\scripts\seed-finance-2030.php --apply

The first command is a read-only plan. The second explicitly activates the
additive accounting schema if necessary and then inserts a transactional,
one-time scenario. Existing legacy finance history may block activation.

For six eligible calendar months it creates 48 new invoices (24 fully paid,
12 partially paid, 12 unpaid), 36 receipts across cash/bank/mobile money, 18
expenses, six fictional supplier bills, four supplier settlements, a capital
contribution, up to 18 approved budgets, and 113 posted vouchers. New service
catalog and supplier entries are visibly labeled as training. Closed or
partially overlapping periods are skipped; existing budgets are not revised.
Four random-password synthetic actors are used inside the transaction and
disabled before commit. Approvals are simulated, not actual human approval.
No existing source documents are imported or changed. Earlier unposted
documents remain visible for review in the coverage report. The seed is a
one-time batch, not an automatic startup or a periodic process.

Open Finance & accounting, select the previous six months if desired, and
inspect income, expenses, cash, patient receivables, supplier payables,
budgets and the journal register. Data is not approved for live care or real
financial reporting.

The new regression test runs on a disposable SQLite database and checks
counts, status distribution, independent simulated actors, trial balance,
source coverage, patient receivables, repeat-run protection and the
non-training-patient guard. The existing test suite remains enabled.
