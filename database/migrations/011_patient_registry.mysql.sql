CREATE TABLE IF NOT EXISTS patient_registry_states (
 patient_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 state VARCHAR(16) NOT NULL,
 merged_into_id BIGINT UNSIGNED NULL,
 changed_by BIGINT UNSIGNED NOT NULL,
 changed_at DATETIME NOT NULL,
 FOREIGN KEY (patient_id) REFERENCES patients(id),
 FOREIGN KEY (merged_into_id) REFERENCES patients(id),
 FOREIGN KEY (changed_by) REFERENCES users(id),
 CHECK ((state='archived' AND merged_into_id IS NULL) OR (state='merged' AND merged_into_id IS NOT NULL AND merged_into_id<>patient_id))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS patient_registry_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 patient_id BIGINT UNSIGNED NOT NULL,
 target_id BIGINT UNSIGNED NULL,
 action VARCHAR(20) NOT NULL,
 reason_cipher TEXT NOT NULL,
 actor_id BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL,
 FOREIGN KEY (actor_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
