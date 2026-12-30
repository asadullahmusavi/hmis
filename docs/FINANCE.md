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


## ACCA-oriented analytical working papers

The Finance landing page now includes a date-filtered summary and an analysis
workspace. All reports use the existing permission gate, report audit log,
print/PDF view and CSV export. No new schema or historical import is required
after the existing 002_finance upgrade.

| Working paper | Basis |
|---|---|
| Comparative performance | Selected period versus immediately prior equal-duration period; flows over each period and position at each closing date. |
| Financial ratios | Net/operating margins, expense and staff cost ratios, liabilities/assets, cash/total liabilities, unannualized return on average assets, finance cost coverage. |
| Monthly trend | Actual posted income, expense, surplus, margin, cash change and journal counts for up to 36 months; partial periods are labeled in the notes. |
| Receivables reconciliation | Positive invoice issue-age buckets 0–30/31–60/61–90/91+; credit exceptions, operational net receivables versus GL account 1100. |
| Budget review | Full calendar months, favorable/adverse signs by account type, absent versus zero budgets, unbudgeted amounts, matched variance. |
| Accounting controls | Full source backlog counts/amounts, drafts, journal integrity, independent approval, cash classification, transfers, currently void posted sources and GL reconciliation. |

Amounts are summed in integer minor units. Ratios are rounded only for display;
nonpositive denominators produce N/A. No current/quick ratio or ROCE is claimed
without validated maturity and capital data. The source register is not a
historically versioned subledger, so historical void status is a limitation.
A matching control balance or a zero-exception report is not evidence of
complete accounts. The existing close workflow is unchanged.

The automated domain suite includes synthetic analytical fixtures covering
comparative results, zero denominators, empty trend months, budget coverage,
date validation, operational-to-ledger reconciliation and journal integrity.
No migration, auto-posting, tax filing or actual patient-data change is made
by these read-only working papers. Review the outstanding release gates above
with a qualified accountant before relying on any result.
