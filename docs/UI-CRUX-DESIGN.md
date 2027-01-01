# Sehat HMIS — UI Crux design system

## Design direction and scope

The previous screen palette and hero/compact/visit overlay styles have been retired.
The new application skin uses a white navigation rail, muted green primary controls,
neutral content surfaces and explicit clinical semantic colors. Existing clinical,
billing, access, recovery and reporting workflows remain server-rendered and
permission-scoped. The tested layout geometry is retained in crux-layout.css;
this is a design replacement, not a rewrite of medical or accounting logic.

## Structure

- `crux-tokens.css`: semantic colors, spacing, typography, radius, elevation,
  sizing, focus and motion tokens.
- `crux-layout.css`: native layout contracts, form and table geometry,
  responsive breakpoints and print fallbacks. Existing module layouts are kept
  here to avoid regression in specialized workflows.
- `crux-components.css`: common shell, buttons, form controls, status indicators,
  cards, tables, tabs, feedback and dialog components.
- `crux-patterns.css`: register toolbars, dashboard overview, visit guidance,
  responsive scrolling, dialog layout, motion and activity indicators.
- `crux-interactions.js`: native quick display-preference dialog and real
  asynchronous reference activity strips.
- `loading.css`: actual button busy-state indicator, also shared by print.
- `printing.css`: isolated print preview; physical paper layout and audit
  behavior remain separate from screen design.

## Interaction rules

Use a 4/8px spacing scale and one dominant primary action. Keep clinical flags,
patient identity and financial totals visible and textual. Do not invent
statistics, fake delays or display skeletons over already available information.
Use native dialogs for secondary tasks, restore keyboard focus, allow Escape,
and do not introduce a modal that bypasses a server confirmation. Use short
120–180ms transitions for feedback only; honor reduced motion. Keep horizontal
scroll inside wide tables, prefer document scrolling on phones and support
full-page table scrolling. Preserve language direction, large text,
keyboard navigation and print-safe content. Physical printer output remains
driver-dependent.

## References

UI Crux foundations, tokens, components and patterns:
https://uicrux.com/naming-conventions/
https://uicrux.com/ui-elements/
https://uicrux.com/css-for-designers/transitions/

Nielsen Norman Group usability heuristics:
https://www.nngroup.com/articles/ten-usability-heuristics/

WCAG 2.2:
https://www.w3.org/TR/WCAG22/

These references inform the design; they do not imply certification or clinical
validation. Verification uses isolated synthetic fixtures and the existing
regression workflow.

## Daylight revision

The revised visual direction uses a light navigation rail, a neutral canvas and a restrained green action color. The dashboard separates actions from operational attention and combines the actual metrics into one divided overview surface. No priority queue is hidden behind horizontal scrolling. The register keeps its compact controls, with lighter segmented navigation and row separators. Login and print preview follow the same restrained palette. The underlying permission, validation, data and printing contracts are unchanged.

## Connected care workflow revision

Appointments can be filtered by date range and clinician, and patient visits by date range, clinician and visit type. An explicit appointment date range overrides the Today preset. Visit dates fall back to recorded creation time only when the actual start is absent. The appointment form previews the estimated end time using the Kabul clock. Patient profiles and arrived appointments offer role-scoped links to begin a visit with the patient preselected. The appointment and visit remain separate records; no appointment is automatically completed or linked merely by opening a form. Patient scope identity is displayed only to users with patient-read permission. Existing clinical authorization, state transition and scheduling checks remain server-side. No schema migration or demo data insertion is included.

## Dashboard comparison and age-entry revision

The former ward-capacity dashboard panel is replaced by the permission-scoped seven-day recorded encounter chart. The actual bed occupancy metric and bed-board destination remain. Primary operational panels use native disclosures, with a bulk collapse/expand control; the work-queue and detailed timeline disclosures start closed. Priority queues remain visible but the redundant jump link to Needs attention is removed. The agenda shows recorded start/end time, patient or procedure, clinician/department or theatre, and semantic status, with a responsive two-column layout on wider screens.

The four main metrics include quiet data-derived background charts. Appointment totals exclude cancelled appointments; collection trends sum integer payment minor units; admission census points use recorded admission/discharge intervals for the previous days and the actual active count today. Bed occupancy compares the actual current bed categories because historic bed-capacity snapshots are not stored. Today's values are partial. The charts animate a slow visual reveal (not simulated data changes) and honor reduced-motion preferences. They update from recorded values on page load, not from an invented live stream.

New registrations default to an Age / Date of birth segmented selector. Age years (0–130) and months (0–11) are optional; age is converted by the server to an estimated calendar birth date, with leap-day/month-end handling. Existing known DOB edits default to DOB and preserve stored accuracy. Both blank age fields mean unknown. Duplicate-review tokens use the same normalization, and changing age invalidates the review. No database columns are added. Patient tables and cards show derived age together with the stored DOB and its estimated marker. Compact action sizing, touch targets, local table scrolling and print behavior are preserved.

## Professional register revision

Rendered synthetic review images exposed arbitrary letter wrapping in status, sex and column headers, plus over-wide action columns and repeated patient identifiers. The register now groups patient name and MRN in one identity cell, uses semantic column types, aligns numeric amounts, preserves short values and status labels, and uses one reusable action group across general and diagnostic registers. Open is a quiet text action, care or collection is a tonal secondary action, and printing is an accessible square icon in table mode. The full action text remains available to assistive technology and tooltips. All actions remain ordinary authorized links. Cards keep their full action labels. Local horizontal scrolling is available when content genuinely needs more width. No data fields or permissions were removed. The dashboard uses separate summary cards with graphs visible immediately and a split schedule/activity/queue composition. No fabricated statistics are used.
