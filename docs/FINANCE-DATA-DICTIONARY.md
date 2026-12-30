# Finance additive schema (003_accounting)

The MySQL/MariaDB and SQLite migration scripts introduce an accounting layer,
separate from clinical and operational registers. Existing operational columns
and indexes are not changed. No automatic data import is performed.

| Table | Responsibility and relationships |
|---|---|
| accounting_settings | Single entity/currency row; transaction serialization key |
| accounting_accounts | Unique stable account codes, statement section and cash marker |
| accounting_periods | Label, nonoverlapping dates, status, preparer and close reviewer |
| accounting_journals | Voucher header; period, preparer, reviewer, source/reversal references and evidence |
| accounting_journal_lines | Child of journal and account; optional department, integer debit/credit, cash class |
| accounting_budget_versions | Period/account budget versions with independent review |
| accounting_reconciliations | External balance, captured book balance, date, status and review |
| accounting_reconciliation_items | Signed child adjustments, type and reference |
| accounting_notes | Append-only period notes, author and timestamp |
| accounting_supplier_bills | Supplier, unique journal, external bill reference and due date |
| accounting_supplier_payments | Allocated bill, unique payment journal and external reference |

## Normalization

The account chart is referenced by line, not copied into each posted journal.
Vouchers and multiple lines are separate. Periods and department identities are
references. Supplier payment balances and supplier ageing are derived from posted
journal lines rather than duplicated in a mutable payable total field. Budget
revisions are versioned, not overwritten. Reconciliation items are children rather
than serialized lists. A captured reconciliation balance is a historical evidence
snapshot, not a live mutable ledger cache.

Source links reference original invoices, receipts and expenses using nullable
foreign keys, with exactly one link for a source voucher. The journal kind distinguishes
manual, opening, source, reversal, payable bill and payable payment. Source and
request keys enforce duplicate controls, and source metadata is retained on void drafts.
One reversal per original manual posting is enforced by a unique key. Only eligible
manual journals can be reversed through the UI.

## Integrity and concurrency

- SQL foreign keys protect user, journal, period, account, supplier and operational
  references.
- SQL checks constrain allowed statuses, account classification, positive line
  amounts and debit/credit exclusivity. Posting validates the whole journal.
- All finance writes pass through a transactional service acquiring the singleton
  finance settings row before performing validation and inserts/updates. MySQL
  uses a locking read and SQLite uses an immediate transaction. Report aggregates
  are generated in a transaction for a consistent accounting snapshot.
- Each posted voucher has independent reviewer identity and review note. A posted
  journal cannot be voided or edited through application routes. This is not a
  database-level tamper-proof ledger: database administrators can modify records.
- Period close validates individual vouchers, source coverage and outstanding
  drafts. It does not establish correctness of external supporting documents.
- A duplicate request token returns the existing draft for the same user and
  compatible type; it cannot be reused by a different user. Keep reviewer actions
  separate from preparation.
- Operational records may continue changing independently. A closed ledger period
  does not automatically close the original operational billing or stock modules.
  Reconcile late operational changes and define a reviewed cut-off policy.

## Migration safety and test coverage

The migration is explicit, additive and repeatable. The application checks the
migration marker before accessing the finance tables. The starter chart contains
no transaction or opening-balance seeds. The test suites generate fictional records
in temporary SQLite databases, and a dedicated MariaDB CI service uses a verified
empty database. The production database and original encryption key are not
accessed by those tests.
