# Sehat HMIS — light command center

The supplied visual reference drives this release: a compact white sidebar,
white record surfaces, a restrained blue primary accent, thin borders and
small, consistent controls. The old dark workspace palette was removed.

## Design rules

- Background #f8f9fb (white on the command center), surface #ffffff, primary
  #34588d, main text #192735, secondary text #5a6879, border #e1e6ed.
- One type scale: 27px page titles, 16px panel titles, 14px body, 12–13px
  labels and compact metadata. A 4/8/12/16/20/24/32px spacing scale.
- One shared component layer, workspace.css, loaded on authenticated pages
  and sign-in. The earlier app.css remains the base and print fallback.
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
