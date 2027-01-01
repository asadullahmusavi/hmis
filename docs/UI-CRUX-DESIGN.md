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
