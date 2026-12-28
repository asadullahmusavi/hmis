# Security and sensitive information

This is an evaluation release, not a clinically validated production system. Use synthetic data only until the gates in `docs/PRODUCTION-READINESS.md` are completed.

Do not submit passwords, tokens, `.env`, real patient information, SQL backups, session files or clinical screenshots to public GitHub issues. Report suspected vulnerabilities privately to the repository owner through an authenticated contact method you already trust. No dedicated response mailbox or response-time guarantee is configured in this project.

Before reporting, describe the affected component and a reproducible synthetic-data case. Do not exploit a live hospital, access other patients' data, or perform destructive testing. Do not publish sensitive proof-of-concept data.

Serve only `public/`. Keep database credentials and APP_KEY outside version control. A database backup must be protected independently from its encryption key. Tazkira field encryption does not encrypt the rest of the chart. The test-only SQLite FFI adapter is gated by `APP_ENV=testing` and `HMIS_TEST_FFI=1` and must not be enabled in a deployed application.
