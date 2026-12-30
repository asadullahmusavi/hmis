CREATE TABLE IF NOT EXISTS access_roles (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(40) NOT NULL UNIQUE,
    label VARCHAR(100) NOT NULL,
    permissions_json TEXT NOT NULL,
    active SMALLINT NOT NULL DEFAULT 1,
    record_version INTEGER NOT NULL DEFAULT 1,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY(created_by) REFERENCES users(id),
    CHECK(active IN (0,1)),
    CHECK(record_version>0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
