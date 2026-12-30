# Finance report catalogue and paper instructions

## Shared conventions

All financial report calculations use posted journal lines. Monetary fields store
integer minor units (100 minor units = 1 AFN), with typed decimal text for display
and CSV. Use Kabul accounting dates. Range filters are inclusive; drafts and void
drafts are excluded. The default comparison is an equal-length preceding interval,
not automatically a prior financial year. A zero ledger is incomplete until opening
balances and source coverage have been reviewed.

The finance report library supports HTML print to A4 and the browser's Save as PDF
function. CSV exports use the same typed report data and protect text fields from
spreadsheet formula injection. Printed/exported reports contain their title, dates,
currency, generation time, limitations and applicable pagination. Journal and
reconciliation papers contain actual preparer/reviewer details. Report signature
spaces are manual review fields, not electronic signatures. Large general-ledger
and journal-register reports are paginated; print/export one page at a time.
No physical paper, PDF file, external report or signed audit opinion is generated
without a user's print action.

## 15 report working papers

| Report | Basis and principal control |
|---|---|
| Trial balance | Opening debit/credit, period movements, closing debit/credit; both sides reconcile |
| Profit or loss | Classified income less expense; operating result, before financing and taxes, profit/loss; preceding interval |
| Financial position | Assets minus liabilities minus equity, with cumulative unclosed earnings in equity |
| Cash flows | Gross receipts and payments by manually reviewed class; opening + movement + conversion = closing |
| Changes in equity | Opening equity, capital/reserve/distribution movements and posted earnings |
| General ledger | Account drill-down by voucher and running debit-minus-credit balance, opening and page brought forward |
| Journal register | Posted journal vouchers and totals; prepare/review history accessible via voucher links |
| Source document reconciliation | Invoice, receipt and expense records compared to their posted vouchers; unmatched counts and amount exceptions |
| Receivables ageing | Operational invoice balances by age since invoice issue, not overdue ageing; compared with posted links and ledger control |
| Payables ageing | Posted supplier bills, due-date buckets, posted allocated settlements; compares to supplier ledger control |
| Cash register | Gross cash debit/credit amounts by account and cash-flow class |
| Inventory working paper | Current quantity times recorded batch cost, quantity mismatch versus stock movements, expired stock, ledger comparison |
| Department performance | Recorded journal-line income/expense allocation, including unallocated balances; no automatic allocation |
| Budget versus actual | Latest approved budget revision per period/account versus posted actual; favourable expense variance = budget less actual |
| Notes and close working papers | Authored accounting notes, grouped by accounting period and retained in chronological order |

## Example journal working papers (illustrative AFN only)

These are demonstrations of the posting mechanism, not prescriptions for real
hospital accounting policies. The accounts and amounts are fictitious. Do not
automatically import them into the hospital database.

| Scenario | Debit | Credit |
|---|---|---|
| Reviewed opening bank balance | Bank 1,000 | Contributed funds 1,000 |
| Delivered patient service on credit | Patient receivables 100 | Service revenue 100 |
| Valid billed but unearned service | Patient receivables 20 | Deferred service revenue 20 |
| Collect part of posted invoice | Cash 40 | Patient receivables 40 |
| Reviewed unpaid operating expense | Expense 10 | Accrued expenses 10 |
| Supplier bill for equipment and supplies | Equipment 100; expense 50 | Supplier payables 150 |
| Pay part of supplier bill | Supplier payables 100 | Bank 100 |
| Internal transfer | Petty cash 10 | Bank 10 |
| Recognize deferred revenue when earned (manual, reviewed) | Deferred service revenue 20 | Service revenue 20 |

For the invoice and receipt examples, the uncollected receivable is 60 AFN,
not 100 AFN revenue plus 40 AFN revenue. In the supplier example, 50 AFN remains
outstanding after the 100 AFN settlement; the payment is not another expense.

## Bank reconciliation form

1. Obtain an independent external statement at the selected date.
2. Record its ending balance and a secure evidence reference.
3. Add valid deposits in transit and subtract valid outstanding payments.
4. Compare the adjusted external balance to the posted book balance.
5. Record book-side adjustments through separate reviewed journals if necessary.
6. Review the reconciliation independently after postings. If the book balance has
   changed after preparation, void the draft and prepare a fresh paper.
7. Preserve approved snapshots and review later postings that may affect their date.

A zero arithmetic difference is necessary but not sufficient to establish the
accuracy or completeness of bank reconciliation.

## Reporting controls and practical use

Review the trial balance before any financial statements. Tie opening balances
to the conversion working papers and ending balances to reconciled subledgers.
Inspect source exceptions independently: operational billing, source cash receipts,
and expense documents are separate registers and must not be summed as revenue.
Control accounts may include manual adjustments and opening balances; investigate
differences instead of forcing them to zero. A department's unallocated items are
shown rather than spread by an arbitrary rule. Historical inventory valuation is
not reconstructed by this release; current batch estimates need valuation review.

Review source dates and reporting boundaries, print preview, legibility, totals
and signatures. A full statutory report pack needs entity-specific disclosure
review and professional sign-off before external distribution.
