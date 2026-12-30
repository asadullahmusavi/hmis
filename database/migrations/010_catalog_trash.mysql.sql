CREATE TABLE IF NOT EXISTS record_trash (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 module_key VARCHAR(40) NOT NULL,
 record_id BIGINT UNSIGNED NOT NULL,
 active_marker INTEGER NULL DEFAULT 1,
 state VARCHAR(16) NOT NULL DEFAULT 'trashed',
 snapshot_cipher LONGTEXT NULL,
 deleted_by BIGINT UNSIGNED NOT NULL,
 deleted_at DATETIME NOT NULL,
 retain_until DATETIME NOT NULL,
 closed_by BIGINT UNSIGNED NULL,
 closed_at DATETIME NULL,
 closed_reason_cipher TEXT NULL,
 UNIQUE (module_key,record_id,active_marker),
 FOREIGN KEY (deleted_by) REFERENCES users(id),
 FOREIGN KEY (closed_by) REFERENCES users(id),
 CHECK ((state='trashed' AND active_marker=1 AND snapshot_cipher IS NOT NULL AND closed_by IS NULL AND closed_at IS NULL) OR (state IN ('restored','purged') AND active_marker IS NULL AND snapshot_cipher IS NULL AND closed_by IS NOT NULL AND closed_at IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
