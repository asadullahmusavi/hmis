CREATE TABLE IF NOT EXISTS hr_fingerprint_devices (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, code VARCHAR(64) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL, location VARCHAR(120) NULL,
 token_hash VARCHAR(64) NOT NULL UNIQUE, active INTEGER NOT NULL DEFAULT 1,
 last_received_at DATETIME NULL, last_source VARCHAR(12) NULL,
 created_by BIGINT UNSIGNED NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
 FOREIGN KEY(created_by) REFERENCES users(id), CHECK(active IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS hr_fingerprint_mappings (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, device_id BIGINT UNSIGNED NOT NULL, terminal_user_id VARCHAR(64) NOT NULL, staff_id BIGINT UNSIGNED NOT NULL,
 active INTEGER NOT NULL DEFAULT 1, created_by BIGINT UNSIGNED NOT NULL, created_at DATETIME NOT NULL,
 revoked_by BIGINT UNSIGNED NULL, revoked_at DATETIME NULL,
 UNIQUE(device_id,terminal_user_id),
 FOREIGN KEY(device_id) REFERENCES hr_fingerprint_devices(id), FOREIGN KEY(staff_id) REFERENCES staff(id),
 FOREIGN KEY(created_by) REFERENCES users(id), FOREIGN KEY(revoked_by) REFERENCES users(id), CHECK(active IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS hr_fingerprint_punches (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, device_id BIGINT UNSIGNED NOT NULL, event_id VARCHAR(64) NOT NULL, terminal_user_id VARCHAR(64) NOT NULL,
 staff_id BIGINT UNSIGNED NULL, occurred_utc DATETIME NOT NULL, occurred_at DATETIME NOT NULL,
 direction VARCHAR(3) NOT NULL, verification VARCHAR(16) NOT NULL, source VARCHAR(12) NOT NULL,
 status VARCHAR(12) NOT NULL DEFAULT 'pending',
 attendance_id BIGINT UNSIGNED NULL, attendance_version INTEGER NULL, imported_by BIGINT UNSIGNED NULL,
 reviewed_by BIGINT UNSIGNED NULL, reviewed_at DATETIME NULL, review_reason VARCHAR(500) NULL, received_at DATETIME NOT NULL,
 UNIQUE(device_id,event_id),
 KEY hr_fp_staff_status_time (staff_id,status,occurred_at), KEY hr_fp_time (occurred_at), KEY hr_fp_attendance (attendance_id),
 FOREIGN KEY(device_id) REFERENCES hr_fingerprint_devices(id), FOREIGN KEY(staff_id) REFERENCES staff(id),
 FOREIGN KEY(attendance_id) REFERENCES hr_attendance(id), FOREIGN KEY(imported_by) REFERENCES users(id),
 FOREIGN KEY(reviewed_by) REFERENCES users(id),
 CHECK(direction IN ('in','out')), CHECK(verification='fingerprint'), CHECK(source IN ('api','csv')),
 CHECK(status IN ('pending','applied','excluded'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

