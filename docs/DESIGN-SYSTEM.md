# Sehat HMIS — hospital workstation design system

## Research basis (reviewed 2026-12-31)

The new interface is an original, single hospital workstation design. It
is informed by established clinical software rather than marketing
dashboard concepts. FMIC publicly documents a HIMS portal and visit-based
records, diagnostic reports and medications, but its internal staff UI
and software vendor were not verified; this is not an FMIC replica.

- FMIC digital imaging responsibilities: https://www.fmic.org.af/WorkWithUs/vacancies/Pages/-Officer-Digital-Imaging.aspx
- FMIC patient services: https://www.fmic.org.af/ForPatients/Pages/default.aspx
- OpenMRS 3 frontend principles (Carbon foundation): https://o3-docs.openmrs.org/en-US/docs/introduction/
- OpenMRS patient chart / patient management: https://o3-docs.openmrs.org/en-US/docs/key-repositories/
- Carbon left panel and data table: https://www.carbondesignsystem.com/building-blocks/core/components/ui-shell-left-panel/guidelines and https://www.carbondesignsystem.com/building-blocks/core/components/data-table/guidelines
- MEDITECH Expanse ED: https://ehr.meditech.com/ehr-solutions/meditech-ed
- Oracle Health clinical suite: https://www.oracle.com/health/clinical-suite/
- Bahmni workflow examples: https://www.bahmni.org/screenshots
- NIST EHR usability evaluation: https://www.nist.gov/publications/nistir-7804-technical-evaluation-testing-and-validation-usability-electronic-health
- ONC SAFER guidance: https://healthit.gov/clinical-quality-and-safety/safer-guides/
- WCAG 2.2: https://www.w3.org/TR/WCAG22/

## Implementation

The competing screen theme files, decorative reference artwork, theme
switcher and appearance studio have been removed. hospital-ui.css is
the new screen palette and component system. hospital-layout.css and
hospital-{module}.css consolidate and normalize existing functional
geometry so that native controls, schedule positions, finance forms,
bed-map state graphics and print workflows continue working. They are
not an independent theme. Standalone audited print and loading CSS are
retained. No React migration, new dependencies, remote fonts or assets.

- Persistent desktop department navigation, modal mobile drawer.
- Dark slate clinical toolbar, white panels, solid blue primary actions.
- Grouped module links, patient search, native filters, role-scoped
  actions, command launcher, density preference, and pagination.
- Patient identity (name, MRN, date of birth and estimated-date marker,
  sex) is rendered from the authorized patient already loaded by the
  controller. A reserved sticky area on desktop keeps context visible.
  Small viewports use a nonsticky identity area to preserve reading space.
- Clinical measurements and exact source records precede history
  charts. No decorative anatomy, fabricated risk score, pulse dial,
  inferred clinical thresholds or continuous monitoring.
- Neutral semantic colors and explicit status text; no selectable
  clinical state palette. Contrast and focus checks are automated.
- Readability preferences remain: density, text size and table scrolling.
  They are allowlisted and browser-local. Old themes are not read.
- Native forms, validation, audit trails, permissions, database schema,
  clinical state logic and standalone print layout remain unchanged.

## Validation limits

Automated HTTP/browser regression checks use synthetic data. NIST's
usability protocol also requires representative clinicians performing
realistic tasks. This code does not establish WCAG certification,
clinical safety, accreditation, parity with FMIC or readiness for live
patient use. Conduct manual keyboard/screen-reader, clinical task and
deployment validation before real-world operation.

## Cashier workflow improvements

Invoice and receipt-number searches, filter-scoped totals, payable-only
invoice lookup, explicit full-balance entry, readable line estimates, linked
receipt history and save-and-print actions reuse existing authorization and
server-side invoice/payment validation. Creating from a scoped list retains the
patient or invoice selection. Preview and actual source totals are distinguished;
print previews do not change financial amounts. Thermal and paper options are
in the existing Printing center. No schema or production data changes.


## Refined clinical workspace

The single system now uses a light toolbar, soft neutral canvas, muted
teal actions, restrained 12px panel corners and higher visual separation
between module navigation, filters and records. The actual schedule is
the first daily operations panel. Billing destinations are directly
available in permitted department navigation. Identity and clinical
status labels remain unchanged, and the original document values remain
authoritative. The previous appearance presets are not restored.

The browser regression workflow captures real screenshots of the
isolated synthetic-data fixture in a seven-day hmis-ui-review artifact.
This is intended for designer review, not an assertion of pixel-perfect
quality or clinical certification. No screenshots are collected from
production installations.

## Interaction and billing refinement

Module registers support an allowlisted 20/50/100 rows per page. All list
links preserve applicable filters and patient/invoice scope. Billing date
filters use issue or receipt dates in Kabul time with an inclusive end day.
Invoice lists expose collectible balances and direct payment actions;
void invoices do not imply a collectible balance. A single status-tone
helper supplies badges and register summary cards. Color never replaces
status labels. Each invoice line has an estimated total. Selected payable
invoices can be refreshed without losing a valid selection or entered
amount; a no-longer-payable selection is removed. Server-side locking,
source prices, idempotency and permission checks remain authoritative.
The existing accounting maximum is enforced on new invoice subtotals
before multiplication; invalid nested invoice inputs restore a bounded
safe editable form. No new schema or actual database changes.


## Priority-first dashboard and search refinement

The operations home presents a small role-scoped action toolbar, recorded
attention queues first, compact headline metrics, care queue and ward
capacity, then exact schedule times. The duplicate segmented bed gauge
and decorative ward columns are replaced with concise measured figures.
The existing visual timeline, secondary role queues and seven-day
activity chart remain available through native disclosures. Recorded
critical flags precede routine queues, but the display is not a medical
triage or severity algorithm. A critical-flagged result is a subset of
results awaiting release, not an additional result. The dashboard
explicitly describes this overlap and links to the underlying filtered
registers, including partially paid invoices. No records are removed.

Register searches use explicit module-specific instructions, visible
status and a primary search action. Less-used date, sort, page size and
other filters are grouped under More filters, automatically expanded
when applied. Native GET forms and patient/invoice scope are preserved.
Search queries are Unicode-safe and literal in module registers and
reference lookups; SQL wildcards entered by staff are treated as text.
Authorized patient-reference searches also support family name and
phone. No new permissions, external calls, data retention or schema
changes. All output continues to be escaped and the server remains
authoritative. Existing thermal-printing and cashier workflows remain
available.

## Compact attention strip and daily training data

All nonempty permission-scoped attention queues are rendered in one
horizontal desktop row, with a scrollable strip when space is insufficient
and two-column reflow on phones. The shared search container is the sole
visible input/focus boundary; search, status and submit controls align.
For local demo installations only, scripts/seed-dashboard-today.php creates
an explicit synthetic batch for the current application date. The script
requires --apply, local/testing mode, DEMO_MODE=true and no non-demo
patients; it never runs migrations, resets records or posts finance journals.
An atomic transaction and unique dated department marker prevent duplicate
batches. Existing source records and administrator credentials are unchanged.

## Minimal dashboard toolbar

The greeting, repeated workspace caption, separate Quick actions label,
queue-count badge and explanatory duplicate-count note were removed from
the visible header. The current snapshot date/time is compact. The
role-scoped primary actions and More menu remain accessible. Every
nonempty attention queue uses a short, single-line button (icon, label,
count), with full accessible descriptions. The buttons never wrap;
narrow containers scroll horizontally within the strip. Critical lab
results and other results awaiting release now use disjoint filters,
including unflagged results in the latter. Recorded flag semantics and
permissions are unchanged. No seed, migration or database change.

## One-row priority toolbar

The dashboard title, up to three role-appropriate primary actions and
up to three nonempty attention queues share one compact row. Recorded
critical flags are always first if authorized. Secondary queues remain
in the existing Work queues disclosure; all source modules and the daily
summary print shortcut remain reachable. The More actions menu and
separate attention panel are removed. Narrow and translated layouts
scroll inside the toolbar instead of overflowing the page. No query,
clinical logic, permission, database or seed changes.
