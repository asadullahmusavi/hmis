# Finance foundation — evaluation release

This module implements a single-entity, AFN, accrual-basis management ledger.
It is not audited, certified by ACCA, or a claim of IFRS compliance.

## Setup and cutover
Back up the local database and protect the original APP_KEY. With the
application stopped, run the CLI-only scripts/upgrade-finance.php using
the configured XAMPP PHP. It creates five new tables and a starter chart
of accounts. It does not update or delete existing clinical or billing records.
Existing and new operational invoices, receipts and expenses remain in a
source queue until a reviewer explicitly posts them. Do not treat partial
ledger balances as complete accounts. Review opening balances and source
completeness before a cutover. No historical data is automatically imported.

## Controls
The cashier prepares manual drafts; a manager or administrator approves.
The original preparer cannot approve their draft. Posted manual journals
are corrected with linked opposite entries, not edits. Source records have
unique journal keys. Closed months block backdated journal and budget writes.
Cash and bank manual postings require supporting evidence; reconcile them
against the source register and bank statements. Expense records lack
settlement evidence, so their default accounting is an accrual, not cash.
Receipts cannot be posted before their linked invoice. Zero-value and void
invoices require separate review. No source correction/refund workflow exists.

## Working papers
Trial balance, period income and expenditure, cumulative financial position,
cash movement by classification, journal activity, monthly budget variance,
and operational receivables aging by issue date. Print through the browser
or save as PDF; report CSV exports include formula-injection safeguards.
Posted source journals use gross service revenue, discount contra-income
and net receivables. Review recognition timing against actual service delivery.

## Remaining professional release gates
Opening balances, financial-year close, current/noncurrent classification,
comparative statements, equity changes, disclosures, IFRS 18 presentation,
IAS 7 cash flow adjustments, IFRS 9 impairment, IFRS 15 recognition,
IAS 2 inventory valuation, IAS 16 depreciation, statutory tax rules, supplier
subledger, bank reconciliation, refunds, asset register, payroll, and audited
financial controls require additional implementation and qualified review.
Do not represent the management reports as general-purpose IFRS statements.
MariaDB concurrency, backups/restoration and live deployment are not validated.
