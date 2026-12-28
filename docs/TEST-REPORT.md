# Verification report — 28 December 2026

**Build:** Sehat HMIS 0.1.0, local evaluation source. **Result:** 105 functional/security checks passed, plus 64 successful page smoke checks. These are development results, not clinical sign-off.

## Executed

| Check | Result | Method |
|---|---:|---|
| Domain/security regression | 72 passed, 0 failed | Native PHP service calls against a new temporary SQLite database. |
| HTTP forms/access regression | 33 passed, 0 failed | Actual loopback HTTP requests, sessions, cookies, CSRF and form POSTs against a separate temporary SQLite database. |
| Authenticated page smoke checks | 64 returned HTTP 200 | All 27 module lists and create forms, plus 10 account/report/detail pages using the seeded administrator. |
| PHP syntax | 37 files passed | `php -l`. |
| JavaScript syntax | Passed | `node --check public/assets/app.js`. |
| Python test-runner syntax | Passed | `python -m py_compile tests/http_smoke.py`. |
| Desktop / mobile / RTL rendering | Inspected | Actual HTTP-returned HTML rendered in Chromium with the application's actual local CSS and JavaScript. |
| Mobile horizontal overflow | None detected at 390 px | `document.documentElement.scrollWidth > innerWidth` returned false. |
| Mobile navigation | Open/close worked | Chromium click checks on the drawer. |
| Render-time JavaScript errors | None observed | Chromium page-error listener. |

Machine-readable results: `domain-results.json`, `http-results.json`, and `render-results.json`. PHP lint output is in `php-lint.txt`.

## Environment and test-adapter disclosure

The execution environment provided PHP 8.4.24 and libsqlite3 but **no PDO database drivers**. Domain and HTTP tests therefore used `tests/SqliteDriver.php`, a narrow FFI adapter gated by both `APP_ENV=testing` and `HMIS_TEST_FFI=1`. The rest of the application ran as PHP, including actual HTTP routing, authentication, service logic and templates. Normal XAMPP uses PDO MySQL and does not use this adapter.

Native browser navigation to localhost was restricted by the environment. HTTP behavior was tested separately with Python's HTTP client. For screenshots and responsive checks, Chromium received the actual returned HTML through `set_content`; the actual local CSS and JS were loaded directly. This is **not** a claim of an unrestricted browser-navigation end-to-end test or production-browser certification.

## Important verified failure paths

The suite checks role denials on direct requests; expired/missing CSRF; forced initial password change; exact password preservation; session revocation; failed-login throttling; encrypted/masked identity fields; output escaping; SQL injection-like text remaining data; impossible dates and future birth dates; cross-patient encounter linking; signed-record immutability; addenda; duplicate form submission; stale record versions; duplicate clinician appointment slots; unique active beds/patients; admission transfers; discharge authorization; preliminary/final diagnostic states; independent result release; batch expiry and duplication; FEFO dispensing; insufficient stock rollback; duplicate dispensing; server-owned invoice prices; restricted discounts; partial payments; overpayment rejection; payment retry idempotency; purchase approval/full receipt; blood availability constraints; theatre collision and consent requirements; and actor/action audit events without raw clinical note values.

A first audit test used an unjustified minimum row count. It was replaced with stronger assertions for actual expected actor/entity/action/field records. A password whitespace bug was corrected. Visual inspection caught narrow mobile patient-name wrapping despite a passing horizontal-overflow check; mobile queue rows were redesigned as readable cards and the render checks rerun.

## Not executed or not established

- No access to the user's Windows computer, running XAMPP or local hospital database.
- No MariaDB/MySQL server execution, engine compatibility certification, actual InnoDB race/deadlock tests or stress/load benchmark.
- No PowerShell execution; installer, backup and first-publish scripts were source-reviewed only.
- At initial build verification, GitHub publication was blocked by HTTP 403. This report is the original local-test snapshot; repository publication and GitHub Actions status are tracked separately on GitHub.
- No full penetration test, vulnerability scanner assessment, external audit, formal accessibility certification, clinical safety evaluation or legal compliance review.
- No real-world device/laboratory/PACS/national-reporting integration or offline synchronization test.
- No validated backup restore, long-duration reliability, power-loss recovery, real patient identity migration or production deployment.

Repeat the tests with native PDO SQLite, then run an equivalent suite on the exact MariaDB/MySQL version intended for deployment. Test multiple independent application/database connections under contention before making concurrency guarantees. Use only synthetic records until the production release gates are closed.
