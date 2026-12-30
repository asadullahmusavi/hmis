CREATE TABLE IF NOT EXISTS patient_registry_states (
 patient_id INTEGER NOT NULL PRIMARY KEY,
 state VARCHAR(16) NOT NULL,
 merged_into_id INTEGER NULL,
 changed_by INTEGER NOT NULL,
 changed_at DATETIME NOT NULL,
 FOREIGN KEY (patient_id) REFERENCES patients(id),
 FOREIGN KEY (merged_into_id) REFERENCES patients(id),
 FOREIGN KEY (changed_by) REFERENCES users(id),
 CHECK ((state='archived' AND merged_into_id IS NULL) OR (state='merged' AND merged_into_id IS NOT NULL AND merged_into_id<>patient_id))
);
CREATE TABLE IF NOT EXISTS patient_registry_events (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 patient_id INTEGER NOT NULL,
 target_id INTEGER NULL,
 action VARCHAR(20) NOT NULL,
 reason_cipher TEXT NOT NULL,
 actor_id INTEGER NOT NULL,
 created_at DATETIME NOT NULL,
 FOREIGN KEY (actor_id) REFERENCES users(id)
);
