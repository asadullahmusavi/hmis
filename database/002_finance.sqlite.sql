CREATE TABLE IF NOT EXISTS finance_accounts (
  id INTEGER PRIMARY KEY AUTOINCREMENT, code VARCHAR(20) NOT NULL UNIQUE, name VARCHAR(150) NOT NULL, kind VARCHAR(20) NOT NULL, active INTEGER NOT NULL DEFAULT 1, cash_account INTEGER NOT NULL DEFAULT 0, control_account INTEGER NOT NULL DEFAULT 0, CHECK(kind IN ('asset','liability','equity','income','expense')), CHECK(active IN (0,1)), CHECK(cash_account IN (0,1)), CHECK(control_account IN (0,1))
);

CREATE TABLE IF NOT EXISTS finance_periods (
  id INTEGER PRIMARY KEY AUTOINCREMENT, period_key VARCHAR(7) NOT NULL UNIQUE, closed_at DATETIME NULL, closed_by INTEGER NULL, FOREIGN KEY(closed_by) REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS finance_journals (
  id INTEGER PRIMARY KEY AUTOINCREMENT, reference VARCHAR(50) NOT NULL UNIQUE, journal_date DATE NOT NULL, memo VARCHAR(500) NOT NULL, source_type VARCHAR(30) NOT NULL, source_id INTEGER NULL, source_key VARCHAR(100) NOT NULL UNIQUE, status VARCHAR(20) NOT NULL, created_by INTEGER NOT NULL, created_at DATETIME NOT NULL, posted_by INTEGER NULL, posted_at DATETIME NULL, reversal_of INTEGER NULL UNIQUE, cash_flow VARCHAR(20) NOT NULL DEFAULT 'unclassified', FOREIGN KEY(created_by) REFERENCES users(id), FOREIGN KEY(posted_by) REFERENCES users(id), FOREIGN KEY(reversal_of) REFERENCES finance_journals(id), CHECK(status IN ('draft','posted')), CHECK(cash_flow IN ('operating','investing','financing','unclassified','transfer'))
);

CREATE TABLE IF NOT EXISTS finance_lines (
  id INTEGER PRIMARY KEY AUTOINCREMENT, journal_id INTEGER NOT NULL, account_id INTEGER NOT NULL, description VARCHAR(500) NOT NULL, debit_minor BIGINT NOT NULL DEFAULT 0, credit_minor BIGINT NOT NULL DEFAULT 0, FOREIGN KEY(journal_id) REFERENCES finance_journals(id), FOREIGN KEY(account_id) REFERENCES finance_accounts(id), CHECK((debit_minor>0 AND credit_minor=0) OR (credit_minor>0 AND debit_minor=0))
);

CREATE TABLE IF NOT EXISTS finance_budgets (
  id INTEGER PRIMARY KEY AUTOINCREMENT, period_key VARCHAR(7) NOT NULL, account_id INTEGER NOT NULL, amount_minor BIGINT NOT NULL, created_by INTEGER NOT NULL, created_at DATETIME NOT NULL, UNIQUE(period_key,account_id), FOREIGN KEY(account_id) REFERENCES finance_accounts(id), FOREIGN KEY(created_by) REFERENCES users(id), CHECK(amount_minor>=0)
);
