# Sehat HMIS — Fluent workspace UX

This release builds directly on the latest main branch's unified search, language
menu, command palette and status cards. It retains Windows 11-inspired light
surfaces and CMYK accents (cyan, magenta, yellow and key black). It changes
information architecture, not clinical or accounting logic.

- Sidebar destinations are grouped into overview, patient care, diagnostics and
  pharmacy, management, additional modules and system. All existing role-gated
  destinations remain available; filtering hides empty group headings.
- Dashboard section navigation jumps to actual summary, attention, operations,
  queues and activity. Registration and admission are separate authorized actions.
- Records retain status dots, selected checks, table/card choice, search and print
  actions; shorter status cards and numbered pagination improve scanning.
- Long forms have a desktop section rail with required-field progress, and a
  stacked mobile layout. All required fields and existing review steps remain
  in one native form; no information is silently saved or skipped.
- Patient identity is distinct from linked care details; finance overview has
  direct section jumps, and HR places the current workflow action at the top.
- In-button progress rings reflect native POST submissions, selected read-only
  filters/searches, duplicate-patient lookup and audited print requests. Named
  native submitters retain their values. Validation/cancelled actions do not
  start a spinner; async completion/failure and pageshow clear the busy state.
  Existing authorization, CSRF, idempotency, audit, and confirmation checks
  remain authoritative. Reduced-motion users receive a static progress ring.
  Normal navigation, downloads, and ordinary client-side controls are not locked.
- No database migrations, external UI libraries or remote assets.

Regression tests verify grouped navigation, jump destinations, desktop form
structure, busy state restoration, duplicate submit rejection, named submitter
values, and existing security, finance, print, responsive and HR behavior.
