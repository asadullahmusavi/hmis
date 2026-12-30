# Sehat HMIS — finance and accounting

## Scope and status

This is a single-entity, AFN-denominated accounting and management reporting foundation.
It is intended for controlled local evaluation and supervised accounting review, not
an ACCA certification, an audit opinion, a statutory filing system or a claim of full IFRS compliance.
The hospital's qualified accounting team determines the applicable framework,
recognition, measurement, classification, tax treatment, disclosures, policies and
controls. Never use real hospital records in public tests or GitHub.

## Deployment

1. Stop the existing local application server.
2. Secure a database backup and a separate copy of the original APP_KEY. Test restoration.
3. Review database/migrations/003_accounting.mysql.sql for XAMPP/MariaDB.
4. Run scripts/upgrade-accounting.ps1 without switches to see the plan.
5. When approved, run scripts/upgrade-accounting.ps1 -Apply against the configured local database.
6. Restart the application and open /accounting.

The upgrade creates eleven finance tables, indexes and a starter chart. It does not
drop or alter the original hospital tables, reset credentials, create new staff accounts,
or import historical invoices, payments or expenses as accounting events. No migration
runs on an HTTP request. The ordinary server startup does not apply this migration.
The initial HMIS migration must already be recorded. MariaDB DDL is not a transactionally
reversible operation; a failed application must be investigated before retrying.
The migration marker is recorded only after successful schema creation and chart setup.

## Earlier finance module coexistence

This repository also contains an earlier finance implementation using migration 002_finance.
The reviewed workspace uses a separate schema and version 003_accounting so no earlier
account codes, journals, periods or budget history are overwritten. Activation refuses
if the earlier tables contain any voucher, line, period or budget data. If the earlier
schema was installed with only its empty chart, the new workspace can be activated,
preserving the earlier tables. The earlier finance route then redirects authorized users
to reviewed accounting; earlier posting and migration routes are disabled. Existing
clinical invoices, receipts and expenses remain accessible. A populated earlier ledger
requires a supervised conversion and reconciliation before activation.

## Access and segregation

| Role | Responsibilities |
|---|---|
| accountant | Prepare journals, source postings, supplier bills and payments, budgets, reconciliation and notes; read/export |
| finance_controller | Prepare and independently review another person's work, manage chart and periods, close periods, read/export |
| financial_auditor | Read and export only |
| manager | Read and export finance data, subject to the existing manager role |
| admin | Existing system administrator privileges; still cannot post own draft |
| cashier | Existing patient billing and collections; not general-ledger access |
| clinical roles | No general-ledger access |

Create separate named users through User access. Do not share accounts or use the same
person as both preparer and reviewer. The independent review check is a person/account
separation mechanism; the application cannot verify that two users are two real people.
Accountant/controller/auditor logins open the finance workspace after password changes.
The application stores no default finance passwords.

Finance roles expose accounting information such as document references and invoice
identifiers. They do not grant permission to the full patient registry. Supporting
evidence should be retained in approved access-controlled document storage, not entered
as clinical notes in journal text or uploaded to a source repository.

## Accounting cycle

- Review the starter chart against the actual legal entity, reporting framework and
  accounting policies. Create additional accounts as necessary. Account codes and
  classifications are stable after posting; do not repurpose them.
- Configure nonoverlapping accounting periods, starting at a reviewed conversion date.
- Reconcile the previous accounting system's closing trial balance to supporting
  subledgers. Prepare a balanced opening voucher using balance-sheet accounts.
  Opening cash is separately classified. Use the first day of the first configured period.
- Review the legacy operational registers before conversion. Post only records that
  belong to the new ledger and that are not already represented in opening balances.
  Opening patient and supplier control balances without matching detail appear as
  differences in the receivables/payables working papers.
- Prepare vouchers with supporting reference, evidence, dates, account allocation and
  optional department. Each line has exactly one positive debit or credit. A separate
  authorized user reviews and posts. Drafts and void drafts do not change balances.
- Cash-flow classes are required on cash/cash-equivalent lines. Internal cash transfers
  require cash-only lines and offsetting amounts. Classifications are manual accounting
  judgments, not inferred merely from the account's name.
- For a posted manual correction, create an exact reversal and post it independently.
  Source-linked invoices/receipts, supplier bills and settlements need coordinated
  subledger correction; this release deliberately does not expose a blind reversal of
  those transactions. Never delete or directly edit a posted voucher.
- Perform daily cash and bank reconciliation, review source coverage, and resolve
  unmatched documents. Close each completed period in sequence, after all drafts,
  source discrepancies, and reconciliation drafts are resolved.

## Source documents

The patient invoice register contains billing information, not proof of IFRS revenue.
A reviewer must consider whether services have been delivered and whether an
unconditional receivable exists. The standard source voucher debits patient
receivables and credits either reviewed earned revenue or deferred service revenue.
This assumes the billed receivable is valid. Do not post a deposit, disputed claim,
conditional right or other exceptional event using that mapping without review.

A posted invoice may then receive a posted receipt. The receipt debits its mapped
cash, bank or mobile-money clearing account and credits patient receivables. It is not
additional revenue. A source link and a duplicate key prevent two posted source
vouchers for one document. The original operational invoice and receipt are preserved.
Expenses can be reviewed as cash/bank settlements or accruals. Do not post an expense
register item twice through both a supplier bill and the expense-source route.

Supplier bills use the existing supplier register, invoice reference and due date.
Allocate to reviewed expense or asset accounts; the offset is supplier payables.
A bill must be posted before an allocated payment is prepared. Payment vouchers are
checked again against the posted outstanding amount at approval. The subledger balance
is derived from posted bills and allocated posted payments, not a second mutable cache.

This release has no automated three-way PO/receipt/invoice match, credit note,
refund, supplier debit note, multi-invoice payment allocation, insurance adjudication,
or automatic inventory/asset recognition. Do not simulate these as ordinary receipts.

## Close review

Before closing a period, review:

- ledger balance and each posted voucher;
- complete operational source coverage, including historical cutoff and mismatches;
- receivables and payables control-account differences;
- cash/bank statements, outstanding items and changed balances after reconciliation;
- stock quantities, batch costs, impairment/expiry, inventory ledger and purchasing;
- accruals, prepayments, payroll, taxes, fixed asset register and depreciation;
- restricted funds, commitments, leases, financing, estimates and related parties;
- department allocations and approved budget variances;
- comparative information, disclosures, going-concern review and review sign-off.

The application blocks incomplete calendar periods, unresolved draft items and
specified source/balance exceptions. It does not automatically certify each
accounting judgment or establish that every external transaction was recorded.
A close note is required. Closed periods cannot be reopened through this release.

## Standards reference

ACCA guidance informs internal control and segregation of duties; it does not
prescribe a single hospital MIS schema or certify the software.

- IFRS 18: https://www.ifrs.org/issued-standards/list-of-standards/ifrs-18-presentation-and-disclosure-in-financial-statements/
- IAS 1: https://www.ifrs.org/issued-standards/list-of-standards/ias-1-presentation-of-financial-statements/
- IAS 7: https://www.ifrs.org/issued-standards/list-of-standards/ias-7-statement-of-cash-flows/
- IFRS 15: https://www.ifrs.org/issued-standards/list-of-standards/ifrs-15-revenue-from-contracts-with-customers/
- IAS 2: https://www.ifrs.org/issued-standards/list-of-standards/ias-2-inventories/

IFRS 18 replaces IAS 1 for annual reporting periods beginning on or after 1 January
2027, with earlier application permitted. The classified performance report uses
operating, investing, financing and tax sections and defined arithmetic subtotals
as a starting point. The classification rules, special business activities,
management-defined performance measures, OCI, full comparative disclosures,
and jurisdiction-specific requirements still need professional review.

IAS 7 cash-flow reports here use posted classified cash lines and show opening cash,
opening-ledger conversion, period movements, internal transfers and reconciliation
differences. This is a direct-method working paper; cash-equivalent identification,
noncash disclosure, gross/net presentation and classification still require policy.

IFRS 15 requires recognition based on the transfer of promised goods/services.
An invoice date alone does not establish recognition. IAS 2 requires appropriate
inventory cost measurement and lower-of-cost-and-net-realisable-value assessment.
The current inventory paper is an estimate using recorded batch cost, not a complete
IAS 2 valuation. IAS 16, IFRS 9, IFRS 16, IAS 12, IAS 21, IAS 36 and other applicable
standards require additional reviewed accounting policies and measurement processes.

## Production release gaps

Before clinical or statutory production use, implement and independently validate:
tax jurisdiction and rates, payroll, insurance claims, refunds and credit notes,
automated fixed-asset depreciation/disposal and lease schedules, inventory costing
and adjustment workflows, multi-currency, detailed due dates on patient invoices,
historical source cutover strategy, bank statement imports, external attachments,
fiscal-year closing and reopening, external audit controls, backups and disaster recovery,
complete regulatory reports, OCI, notes and disclosures. Financial auditor access is
application read-only; privileged database administrators still have direct access.
Enforce least privilege and database audit/backup procedures. Browser printing is not
a signed or certified PDF document.
