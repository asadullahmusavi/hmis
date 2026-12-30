CREATE TABLE IF NOT EXISTS print_settings (
    id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    profile_json LONGTEXT NOT NULL,
    logo_data LONGTEXT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    updated_by BIGINT UNSIGNED NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (updated_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
