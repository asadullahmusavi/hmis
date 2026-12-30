CREATE TABLE IF NOT EXISTS hr_fingerprint_devices (
 id INTEGER PRIMARY KEY AUTOINCREMENT, code VARCHAR(64) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL, location VARCHAR(120) NULL,
 token_hash VARCHAR(64) NOT NULL UNIQUE, active INTEGER NOT NULL DEFAULT 1,
 last_received_at DATETIME NULL, last_source VARCHAR(12) NULL,
 created_by INTEGER NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
 FOREIGN KEY(created_by) REFERENCES users(id), CHECK(active IN (0,1))
);
CREATE TABLE IF NOT EXISTS hr_fingerprint_mappings (
 id INTEGER PRIMARY KEY AUTOINCREMENT, device_id INTEGER NOT NULL, terminal_user_id VARCHAR(64) NOT NULL, staff_id INTEGER NOT NULL,
 active INTEGER NOT NULL DEFAULT 1, created_by INTEGER NOT NULL, created_at DATETIME NOT NULL,
 revoked_by INTEGER NULL, revoked_at DATETIME NULL,
 UNIQUE(device_id,terminal_user_id),
 FOREIGN KEY(device_id) REFERENCES hr_fingerprint_devices(id), FOREIGN KEY(staff_id) REFERENCES staff(id),
 FOREIGN KEY(created_by) REFERENCES users(id), FOREIGN KEY(revoked_by) REFERENCES users(id), CHECK(active IN (0,1))
);
CREATE TABLE IF NOT EXISTS hr_fingerprint_punches (
 id INTEGER PRIMARY KEY AUTOINCREMENT, device_id INTEGER NOT NULL, event_id VARCHAR(64) NOT NULL, terminal_user_id VARCHAR(64) NOT NULL,
 staff_id INTEGER NULL, occurred_utc DATETIME NOT NULL, occurred_at DATETIME NOT NULL,
 direction VARCHAR(3) NOT NULL, verification VARCHAR(16) NOT NULL, source VARCHAR(12) NOT NULL,
 status VARCHAR(12) NOT NULL DEFAULT 'pending',
 attendance_id INTEGER NULL, attendance_version INTEGER NULL, imported_by INTEGER NULL,
 reviewed_by INTEGER NULL, reviewed_at DATETIME NULL, review_reason VARCHAR(500) NULL, received_at DATETIME NOT NULL,
 UNIQUE(device_id,event_id),
 
 FOREIGN KEY(device_id) REFERENCES hr_fingerprint_devices(id), FOREIGN KEY(staff_id) REFERENCES staff(id),
 FOREIGN KEY(attendance_id) REFERENCES hr_attendance(id), FOREIGN KEY(imported_by) REFERENCES users(id),
 FOREIGN KEY(reviewed_by) REFERENCES users(id),
 CHECK(direction IN ('in','out')), CHECK(verification='fingerprint'), CHECK(source IN ('api','csv')),
 CHECK(status IN ('pending','applied','excluded'))
);
CREATE INDEX IF NOT EXISTS hr_fp_staff_status_time ON hr_fingerprint_punches(staff_id,status,occurred_at);
CREATE INDEX IF NOT EXISTS hr_fp_time ON hr_fingerprint_punches(occurred_at);
CREATE INDEX IF NOT EXISTS hr_fp_attendance ON hr_fingerprint_punches(attendance_id);
