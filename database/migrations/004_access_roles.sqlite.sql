CREATE TABLE IF NOT EXISTS access_roles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code VARCHAR(40) NOT NULL UNIQUE,
    label VARCHAR(100) NOT NULL,
    permissions_json TEXT NOT NULL,
    active SMALLINT NOT NULL DEFAULT 1,
    record_version INTEGER NOT NULL DEFAULT 1,
    created_by INTEGER NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY(created_by) REFERENCES users(id),
    CHECK(active IN (0,1)),
    CHECK(record_version>0)
);
