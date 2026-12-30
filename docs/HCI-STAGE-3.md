# Stage 3 — Role workspaces and visual bed management

## Scope

This stage extends the existing 27-module evaluation application. It is not a
claim of production-ready hospital operation, clinical validation, complete
clinical functionality, or accessibility certification. Use fictional records.

### Shared design system

- A contrasting navy navigation shell, white record surfaces, stronger text
  contrast, accessible focus indicators and larger interaction targets.
- A role-specific dashboard with counts and direct links to the corresponding
  filtered record lists. Counts are operational workflow states, not clinical
  urgency scores.
- A searchable module directory. Server authorization determines which modules
  and create links are rendered.
- A table/card view selector in every registered module, with status totals,
  search, sort and pagination retained in the URL.
- Status filters include declared statuses even when their counts are zero.
- Grouped forms for registration, appointments, admissions, clinical encounters,
  vitals, diagnostic orders, prescriptions, stock and payment records; shared
  reference/details/notes grouping for other forms.
- Required-field completion feedback is based on input validity and does not
  replace any server validation. No medical form data is stored in client-side
  localStorage, sessionStorage or browser caches by this stage.

### Bed board

Open **Bed board** from the sidebar, dashboard or bed/admission list. The board
shows every ward and derives occupancy from the current admission relationship,
not the physical bed's operational status alone.

- Available: unassigned and operationally available.
- Occupied: an active assignment exists; never a drop destination.
- Cleaning: must not be assigned until the existing bed management workflow
  marks it available.
- Out of service / unavailable: cannot be assigned.

Drag an occupied card onto an available card to open the transfer preview.
The Transfer button and native source/destination selects provide equivalent
keyboard, touch and non-JavaScript operation. No patient or bed record changes
on drag, drop, or preview. Confirm patient identity and target, then enter a
transfer reason and submit. The server verifies the source version and bed
under the admission lock, validates the destination and retains the existing
transaction, transfer history and audit rules. The previous bed becomes
cleaning. A stale or replayed preview cannot execute the same transfer twice.

A capacity-only manager does not receive patient identity from the board.
Read-only nurses cannot submit transfer requests. Other roles require their
existing bed/admission/patient permissions. A preview is not a reservation.

The board is a snapshot and can be refreshed. It does not model isolation,
infection-control cohorting, acuity, clinical suitability, or patient transport.
Authorized clinical staff must verify suitability independently. There is no
automated bed recommendation.

### Data and startup

No schema migration or reseeding is required. Keep your original .env and
APP_KEY. Existing accounts and data must not be overwritten. Start XAMPP MySQL,
then run:

    & { Set-Location D:\hmis; git switch main; if ($LASTEXITCODE -ne 0) { throw "Branch switch failed" }; git pull --ff-only origin main; if ($LASTEXITCODE -ne 0) { throw "Update failed" }; powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\start-xampp.ps1 -Port 5000 }

The server stays on loopback; open http://127.0.0.1:5000.

### Verification and remaining work

The real-HTTP suite now exercises the board, stale previews, confirmation, CSRF,
role authorization, capacity-only data exposure, transfer history, cleaning
status, module directory, zero-count filters, every module's card view, form
grouping, local asset serving and new JS syntax where Node is available.
Existing domain, security, PHP lint and installer tests remain in place.

Consult the GitHub Actions run for the actual result of a particular commit.
The browser drag/drop experience, assistive technology behavior, full RTL
translation review, native Windows execution, MariaDB concurrency, backup
restoration and clinical governance require additional validation. Existing
production readiness gates are unchanged. No real patient data is included.
