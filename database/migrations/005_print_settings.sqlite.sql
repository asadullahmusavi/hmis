CREATE TABLE IF NOT EXISTS print_settings (
    id INTEGER PRIMARY KEY,
    profile_json TEXT NOT NULL,
    logo_data TEXT NULL,
    revision INTEGER NOT NULL DEFAULT 1,
    updated_by INTEGER NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (updated_by) REFERENCES users(id)
);
