# Sehat HMIS — CMYK-inspired light command center

A delicate, glossy screen theme retains the compact white sidebar, white
record surfaces and established workflows. Fine one-pixel borders, controlled
highlights and thin category accents create a consistent visual language
without placing saturated colors behind clinical record text.

The screen colors are sRGB approximations of the print CMYK family, not
a calibrated print color profile. The bright decorative accents are cyan
#00aeef, magenta #ec008c, yellow #fff200 and key #231f20. High-contrast
companion colors carry text, controls and explicitly labeled statuses.
Decorative category accents do not encode urgency or clinical conditions.

## Design rules

- Canvas #f4f8fa, surface #ffffff, primary #006786, hover #004e69,
  main text #231f20, secondary text #4b5867, decorative border #d5dfe6.
  Interactive field/control borders use #748696. The lightest primary
  gradient stop #007797 has approximately 5.14:1 contrast with white text.
- Status text/background pairs: information #005c7a/#e8f7fb; success
  #006847/#e5f7ee; caution #765000/#fff8cd; error #a10043/#fff0f7.
  All four text pairs exceed 4.5:1. Status colors continue to have labels.
- Bed occupancy, availability, cleaning, blocked and unknown retain distinct
  meanings across charts, legend, board and review; no state logic changes.
- One type scale: 27px page titles, 16px panel titles, 14px body, 12–13px
  labels and compact metadata. A 4/8/12/16/20/24/32px spacing scale.
- The shared workspace.css owns layout and foundational tokens. The final
  screen-only cmyk.css layer owns gloss, CMYK accents, contrast refinements
  and shared finance aliases. Both authenticated and guest shells load it;
  accounting loads its finance layer before it. The earlier app.css remains
  the base and print fallback. No remote dependencies or fonts.
- Sidebar exposes frequent authorized actions directly; the rest remain
  grouped and discoverable by search and module directory.
- Responsive grids collapse on tablet and mobile. Native form fields and
  buttons remain keyboard accessible; coarse-pointer controls receive larger
  hit targets. RTL and print rules remain supported.
- Status colors always accompany explicit labels, not just colored dots.

## Command center

The header greets the signed-in user and shows the actual request timestamp.
The attention strip summarizes positive monitored workflow counts. These
counts are not urgency classifications or clinical alerts. Metrics and
ward capacity derive from existing records and the actual bed assignments.
The care queue and schedule show authorized records for the current Kabul
date; the surgery tab appears only when permitted. Lower sections link to
all role-specific queues and show recorded encounter activity if permitted.
No fake live status, staffing roster, triage queue, discharge forecast,
or scheduled procedure was added.

## Shared pages

Record lists, table/card views, status totals, the module directory, grouped
forms, patient details, invoices, reports, access control, audit and sign-in
use the same palette, spacing and controls. The ward board uses compact
cards; transfer review, transaction checks, reasons, history and cleaning
status are unchanged. Dragging is still optional; touch and keyboard
selection work through native links and forms.

## Verification boundary

HTTP regression checks cover the command center, real capacity counts,
role scoping, existing bed transfers and all module views. When Chrome and
ChromeDriver are present, the HTTP suite also checks computed colors, desktop
columns, responsive overflow, schedule switching and the mobile drawer.
A missing browser is reported as a skip. Visual identity
is based on the supplied reference, not a pixel-for-pixel copy. A real
browser on the target Windows/XAMPP environment, complete localization,
assistive-technology testing, MariaDB concurrency and clinical production
validation remain required. No schema changes or reseeding are necessary.


## Refined capacity workspace

The ward board uses a dedicated white capacity strip, a segmented ward
navigator, top-view bed SVG symbols, status chips, identity rows, and compact
actions. Its map and list views use the same permission-scoped bed snapshot.
Ward, status, and search filters are server-rendered; patient names and
identifiers are searchable only when authorized. The map is schematic, not
an architectural floor plan. The optional transfer selector is a native
disclosure; drag/drop still requires the existing reviewed POST workflow.
Dashboard occupancy uses segmented illustrations and a compact ward chart
based on recorded assignments. No database changes are needed.


The schedule panel now uses a real resource-based time grid for the displayed
appointment and surgery previews, with a wider column matching the reference.
Each recorded event is linked to its source record. Exact times are available
in the expandable agenda, with 15-minute rounding used only for the visual
bar geometry. Overlapping visual intervals are separated into lanes. The
timeline scrolls internally rather than overflowing the mobile page.

## CMYK refresh verification

HTTP checks verify shared theme delivery and calculate contrast for named palette pairs;
optional browser checks verify the actual primary gradient, dashboard accent, and
existing responsive interactions. These tests do not establish full WCAG compliance
or clinical production readiness. Print media, RTL support, role boundaries,
existing form validation, transaction logic and database schema are preserved.

## Shared HCI refinement

The HCI layer follows consistent navigation, visible system status, recognition
rather than recall, error prevention, recovery and keyboard access. It is
loaded by both shells after the existing CMYK and accounting styles.

- Section links in grouped record forms and clear controls in module searches.
- Filter-result feedback, named pagination and scrollable keyboard-accessible
  table regions; no hidden data columns or new client-side patient searches.
- Server error-summary focus, native field-validation feedback, labeled
  dynamic invoice inputs, row limits, live totals, and submission feedback.
- Unsaved POST form edits are tracked only in page memory; the native browser
  warning is used on navigation, and submitting another form requires explicit
  discard confirmation. Browsers can suppress unload warnings; this is not
  autosave or recovery. No patient values are placed in persistent storage.
- One guarded POST submission path preserves named submitter payloads.
  Server validation, permissions, request keys and transaction logic remain.
- Readable mobile input sizes, larger coarse-pointer targets, keyboard focus
  and wrap behavior with unchanged print styles and the glossy CMYK palette.
  Existing translations are retained; newly introduced shell messages have
  Dari and Pashto variants. Complete localization remains outstanding.

HTTP and optional browser tests cover theme loading and selected interactions.
Neither these tests nor the new styles constitute a full WCAG or clinical
usability certification; test actual workflows with representative hospital staff.

## Patient intake and admissions

Dedicated grouped capture and server-side duplicate review follow DHIS2 Tracker-inspired identity/episode separation. See [Patient and admission intake](PATIENT-ADMISSION-INTAKE.md) for scope, controls and limitations.


## Unified interaction layer

The system-wide interface layer follows the existing CMYK palette and screen-only
HCI rules. It loads after the shared theme and patient/admission intake styles.
It standardizes spacing, page and panel headings, form section markers, filter
layout, responsive action groups and internal table scrolling across the
clinical, operational, finance, access and login screens. It does not replace
the existing stylesheets, clinical state labels, navigation permissions, intake
logic, print formats or server validation.

Finance is promoted into the visible primary navigation, with a permission-gated
directory shortcut. User role permissions can be searched without changing
which permissions are selected or submitted. Existing form section links
highlight the visible section when IntersectionObserver is available. All
native forms and links remain usable without the enhancement. Reduced-motion
preferences are respected. The two intake partials explicitly qualify Auth to
avoid a PHP error caused by aliases not being inherited from the parent file.


## Clinical workspace reference upgrade

Five database-backed presentations reuse the existing system: Doctors & staff
(/modules/staff), Laboratory and Radiology (/modules/labs and /modules/radiology),
hospital operations (/dashboard), the patient profile (/modules/patients/{id}),
and patient health (/modules/patients/{id}/health).

Staff cards use the staff register and real department filters. Employment
status is not duty attendance; there is no implicit staff-to-user mapping or
invented ratings. Diagnostic summaries use created and released timestamps,
recorded critical flags and actual workflow states. A test/study can be
searched alongside patient name or MRN. There are no inferred clinician
assignments, collection timestamps or TAT targets.

Patient profile panels and exact patient-ID list filters reuse authorized
admissions, clinicians, encounters, appointments, observations and invoices.
The health page requires BOTH patients.view and vitals.view, shows the latest
complete observation record and up to 200 most recent observations over
7/30/90 days. Point charts use real measurement times without interpolation.
No clinical normal ranges, AI recommendations, anatomical findings, wearable
data, discharge predictions or wellness targets are fabricated. Missing
measurements remain missing. Billing is explicitly operational, not ledger
income.

All pages preserve native permissions and original record actions. The added
clinical-workspaces.css uses the existing CMYK variables, is responsive,
and does not require any network assets or new database schema. No migration
or password reset is needed for an already installed HMIS.

Patient-scoped diagnostics also constrain summaries and activity events; invalid
patient IDs fail closed rather than silently expanding to an unfiltered list.


## Dedicated print workspace

Printing uses a standalone page, separate from the interactive clinical and
finance shell. It inherits Sehat HMIS's CMYK accent, system font choices,
accessible controls and consistent typography while keeping all navigation and
editing controls outside the printed paper. See PRINTING.md for details.


## Sehat 2028 interaction layer

The 2028 label describes the design direction, not a clinical certification.
The existing CMYK palette, role-based navigation, forms, finance controls,
document layouts and print styling remain intact. The final screen-only
stylesheet applies coherent spacing, table typography, card proportions,
focus indicators and control styling across existing modules.

- Ctrl/Cmd+K opens a native dialog for authorized destination links and
  quick actions. It does not search patient records or persist search terms.
- The desktop focus toggle temporarily hides the sidebar. The mobile
  navigation drawer retains its original behavior.
- Comfortable/compact density changes presentation, never records or form
  validation. Only this display preference is stored locally.
- Active filter chips remove individual filters. Clearing ordinary list
  filters preserves an explicit patient scope until the user clears that
  scope separately. Constrained tables can expand the current page only.
- Print previews have their own independent screen presentation; the actual
  paper size, settings and audited request pipeline must remain authoritative.


## Clinical operations visual and accessibility refresh

The final screen-only `ios-workspace.css` layer now uses a restrained clinical
palette (teal #006c73, ink #172c3a, canvas #f3f6f8, white rail and panels),
12px surface corners and 8px controls. Its existing filename and legacy token
names remain for compatibility. It supersedes the historical palette above,
not semantic clinical statuses. Login has a high-contrast deep-teal identity
panel. Dashboard, patient records, diagnostics, wards, finance, employee
management and account pages use the shared surface and action system.

Keyboard focus is made more visible, focus scroll margins account for the
sticky toolbar, record links are recognizable without color, and mobile HR
controls are larger. HR overflow regions now use the existing table labeling
and keyboard access logic. The navigation trap excludes non-tabbable elements;
dismissing a focused notification returns focus to the main landmark. Native
validation, confirmation, unsaved-change safeguards, language directions,
role permissions, database schema, record actions and print rules are retained.
No new dependency or database migration is required. This is a design and HCI
improvement, not a claim of WCAG conformance or clinical certification. Browser
regressions and representative-user testing are required before live use.


## 2026 clinical workstation redesign

The new default appearance replaces the previous light teal workspace with
a navy navigation rail (#15233b), indigo actions (#4053c5), mint identity
accent, white work surfaces and a cool neutral canvas (#f3f5fa). The final
screen-only layer retains the compatibility filename ios-workspace.css
and changes its token system; earlier design descriptions are historical.

The command center now has a two-part greeting and quick-action header,
a real permission-filtered action grid, pill-shaped section links,
larger operational metrics and clearer card hierarchy. All counts, charts
and links still come from the original server data and permission checks.
Metric/category accents do not replace clinical status meanings. Record
lists have clearer search, toolbar and table styling, a native clear-search
control and updated page selection. Forms, finance, HR, bed board, module
directory, user access and patient detail screens inherit the shared
surfaces and controls. Login has a distinct identity panel and a more
focused form, with the evaluation warning still visible on phones.

The change adds no dependencies, database migrations, third-party
requests, patient-data storage or new clinical claims. Print layouts
remain outside the screen-only visual rules. Existing RTL direction,
reduced motion, forced colors and keyboard interaction remain supported.
The browser regression checks test the new header, palette, grid and
mobile layout; they are not a clinical usability or WCAG certification.
