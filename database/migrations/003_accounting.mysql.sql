-- Additive finance migration. No legacy table alterations, resets or backfills.
-- Monetary amounts are signed 64-bit AFN minor units, never floats.

CREATE TABLE IF NOT EXISTS accounting_settings (
    id SMALLINT PRIMARY KEY,
    currency CHAR(3) NOT NULL,
    created_at DATETIME NOT NULL,
    CHECK(id=1),
    CHECK(currency='AFN')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS accounting_accounts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(12) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    section VARCHAR(32) NOT NULL,
    is_cash INTEGER NOT NULL DEFAULT 0,
    active INTEGER NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    CHECK(section IN ('asset_current','asset_noncurrent','liability_current','liability_noncurrent','equity','operating_income','operating_expense','investing_income','investing_expense','financing_income','financing_expense','tax_expense')),
    CHECK(is_cash IN (0,1)),
    CHECK(active IN (0,1)),
    CHECK(is_cash=0 OR section='asset_current')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS accounting_periods (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    label VARCHAR(40) NOT NULL UNIQUE,
    starts_on DATE NOT NULL UNIQUE,
    ends_on DATE NOT NULL UNIQUE,
    status VARCHAR(12) NOT NULL DEFAULT 'open',
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    closed_by BIGINT UNSIGNED NULL,
    closed_at DATETIME NULL,
    close_note TEXT NULL,
    FOREIGN KEY(created_by) REFERENCES users(id),
    FOREIGN KEY(closed_by) REFERENCES users(id),
    CHECK(starts_on<=ends_on),
    CHECK(status IN ('open','closed')),
    CHECK((status='closed' AND closed_by IS NOT NULL AND closed_at IS NOT NULL) OR (status='open' AND closed_by IS NULL AND closed_at IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS accounting_journals (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    number VARCHAR(50) NOT NULL UNIQUE,
    period_id BIGINT UNSIGNED NOT NULL,
    journal_date DATE NOT NULL,
    kind VARCHAR(20) NOT NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'draft',
    description VARCHAR(500) NOT NULL,
    reference VARCHAR(150) NULL,
    evidence TEXT NOT NULL,
    request_key VARCHAR(64) NOT NULL UNIQUE,
    source_key VARCHAR(64) NULL UNIQUE,
    invoice_id BIGINT UNSIGNED NULL,
    payment_id BIGINT UNSIGNED NULL,
    expense_id BIGINT UNSIGNED NULL,
    reversal_of BIGINT UNSIGNED NULL,
    reversal_key VARCHAR(64) NULL UNIQUE,
    opening_key VARCHAR(64) NULL UNIQUE,
    prepared_by BIGINT UNSIGNED NOT NULL,
    prepared_at DATETIME NOT NULL,
    posted_by BIGINT UNSIGNED NULL,
    posted_at DATETIME NULL,
    voided_by BIGINT UNSIGNED NULL,
    voided_at DATETIME NULL,
    review_note TEXT NULL,
    FOREIGN KEY(period_id) REFERENCES accounting_periods(id),
    FOREIGN KEY(invoice_id) REFERENCES invoices(id),
    FOREIGN KEY(payment_id) REFERENCES payments(id),
    FOREIGN KEY(expense_id) REFERENCES expenses(id),
    FOREIGN KEY(reversal_of) REFERENCES accounting_journals(id),
    FOREIGN KEY(prepared_by) REFERENCES users(id),
    FOREIGN KEY(posted_by) REFERENCES users(id),
    FOREIGN KEY(voided_by) REFERENCES users(id),
    CHECK(kind IN ('manual','opening','source','reversal','payable_bill','payable_payment')),
    CHECK(status IN ('draft','posted','void')),
    CHECK(posted_by IS NULL OR posted_by<>prepared_by),
    CHECK((kind='source' AND ((CASE WHEN invoice_id IS NULL THEN 0 ELSE 1 END)+(CASE WHEN payment_id IS NULL THEN 0 ELSE 1 END)+(CASE WHEN expense_id IS NULL THEN 0 ELSE 1 END))=1) OR (kind<>'source' AND invoice_id IS NULL AND payment_id IS NULL AND expense_id IS NULL)),
    CHECK((kind='reversal' AND reversal_of IS NOT NULL) OR (kind<>'reversal' AND reversal_of IS NULL)),
    CHECK((status='posted' AND posted_by IS NOT NULL AND posted_at IS NOT NULL) OR (status<>'posted' AND posted_by IS NULL AND posted_at IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS accounting_journal_lines (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    journal_id BIGINT UNSIGNED NOT NULL,
    line_no INTEGER NOT NULL,
    account_id BIGINT UNSIGNED NOT NULL,
    department_id BIGINT UNSIGNED NULL,
    memo VARCHAR(250) NULL,
    debit_minor BIGINT NOT NULL DEFAULT 0,
    credit_minor BIGINT NOT NULL DEFAULT 0,
    cash_class VARCHAR(16) NULL,
    FOREIGN KEY(journal_id) REFERENCES accounting_journals(id),
    FOREIGN KEY(account_id) REFERENCES accounting_accounts(id),
    FOREIGN KEY(department_id) REFERENCES departments(id),
    UNIQUE(journal_id,line_no),
    CHECK(line_no>0),
    CHECK((debit_minor>0 AND credit_minor=0) OR (credit_minor>0 AND debit_minor=0)),
    CHECK(cash_class IS NULL OR cash_class IN ('operating','investing','financing','transfer','opening'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS accounting_budget_versions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    period_id BIGINT UNSIGNED NOT NULL,
    account_id BIGINT UNSIGNED NOT NULL,
    amount_minor BIGINT NOT NULL,
    note VARCHAR(500) NOT NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'draft',
    prepared_by BIGINT UNSIGNED NOT NULL,
    prepared_at DATETIME NOT NULL,
    approved_by BIGINT UNSIGNED NULL,
    approved_at DATETIME NULL,
    request_key VARCHAR(64) NOT NULL UNIQUE,
    FOREIGN KEY(period_id) REFERENCES accounting_periods(id),
    FOREIGN KEY(account_id) REFERENCES accounting_accounts(id),
    FOREIGN KEY(prepared_by) REFERENCES users(id),
    FOREIGN KEY(approved_by) REFERENCES users(id),
    CHECK(amount_minor>=0),
    CHECK(status IN ('draft','approved','void')),
    CHECK(approved_by IS NULL OR approved_by<>prepared_by),
    CHECK((status='approved' AND approved_by IS NOT NULL AND approved_at IS NOT NULL) OR (status<>'approved' AND approved_by IS NULL AND approved_at IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS accounting_reconciliations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    account_id BIGINT UNSIGNED NOT NULL,
    as_of DATE NOT NULL,
    statement_minor BIGINT NOT NULL,
    book_minor BIGINT NOT NULL,
    statement_reference VARCHAR(150) NOT NULL,
    note TEXT NOT NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'draft',
    prepared_by BIGINT UNSIGNED NOT NULL,
    prepared_at DATETIME NOT NULL,
    approved_by BIGINT UNSIGNED NULL,
    approved_at DATETIME NULL,
    request_key VARCHAR(64) NOT NULL UNIQUE,
    FOREIGN KEY(account_id) REFERENCES accounting_accounts(id),
    FOREIGN KEY(prepared_by) REFERENCES users(id),
    FOREIGN KEY(approved_by) REFERENCES users(id),
    CHECK(status IN ('draft','approved','void')),
    CHECK(approved_by IS NULL OR approved_by<>prepared_by),
    CHECK((status='approved' AND approved_by IS NOT NULL AND approved_at IS NOT NULL) OR (status<>'approved' AND approved_by IS NULL AND approved_at IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS accounting_reconciliation_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    reconciliation_id BIGINT UNSIGNED NOT NULL,
    line_no INTEGER NOT NULL,
    kind VARCHAR(20) NOT NULL,
    amount_minor BIGINT NOT NULL,
    reference VARCHAR(150) NOT NULL,
    description VARCHAR(250) NOT NULL,
    FOREIGN KEY(reconciliation_id) REFERENCES accounting_reconciliations(id),
    UNIQUE(reconciliation_id,line_no),
    CHECK(kind IN ('deposit_in_transit','outstanding_payment','bank_adjustment')),
    CHECK(amount_minor<>0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS accounting_notes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    period_id BIGINT UNSIGNED NOT NULL,
    topic VARCHAR(80) NOT NULL,
    body TEXT NOT NULL,
    prepared_by BIGINT UNSIGNED NOT NULL,
    prepared_at DATETIME NOT NULL,
    request_key VARCHAR(64) NOT NULL UNIQUE,
    FOREIGN KEY(period_id) REFERENCES accounting_periods(id),
    FOREIGN KEY(prepared_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS accounting_supplier_bills (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    supplier_id BIGINT UNSIGNED NOT NULL,
    journal_id BIGINT UNSIGNED NOT NULL UNIQUE,
    document_number VARCHAR(150) NOT NULL,
    due_date DATE NOT NULL,
    reference_key VARCHAR(64) NULL UNIQUE,
    FOREIGN KEY(supplier_id) REFERENCES suppliers(id),
    FOREIGN KEY(journal_id) REFERENCES accounting_journals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS accounting_supplier_payments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    bill_id BIGINT UNSIGNED NOT NULL,
    journal_id BIGINT UNSIGNED NOT NULL UNIQUE,
    external_reference VARCHAR(150) NOT NULL,
    FOREIGN KEY(bill_id) REFERENCES accounting_supplier_bills(id),
    FOREIGN KEY(journal_id) REFERENCES accounting_journals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_finance_1 ON accounting_journals (status,journal_date);
CREATE INDEX idx_finance_2 ON accounting_journals (period_id,status);
CREATE INDEX idx_finance_3 ON accounting_journals (invoice_id);
CREATE INDEX idx_finance_4 ON accounting_journals (payment_id);
CREATE INDEX idx_finance_5 ON accounting_journals (expense_id);
CREATE INDEX idx_finance_6 ON accounting_journal_lines (account_id,journal_id);
CREATE INDEX idx_finance_7 ON accounting_journal_lines (department_id,account_id);
CREATE INDEX idx_finance_8 ON accounting_budget_versions (period_id,account_id,status);
CREATE INDEX idx_finance_9 ON accounting_reconciliations (account_id,as_of,status);
CREATE INDEX idx_finance_10 ON accounting_notes (period_id,topic,id);
CREATE INDEX idx_finance_11 ON accounting_supplier_bills (supplier_id,due_date);
CREATE INDEX idx_finance_12 ON accounting_supplier_payments (bill_id,journal_id);
