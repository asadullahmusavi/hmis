# HMIS HCI stage 2

This stage improves navigation, list workflows and shared presentation without modifying the database schema, clinical rules, role permissions, encryption or authentication. It remains a local synthetic-data evaluation build.

- Search only the modules already rendered by role permissions. The mobile drawer supports Escape, focus return, focus containment and a visible close button.
- Patient search remains available on narrow screens. Current module links have an accessible active state.
- Status filters operate on the complete authorized module data, not just the visible page. Appointment lists also support today's Kabul date. Filters persist through pagination; out-of-range pages are clamped.
- Larger text and touch targets, improved focus indicators, scrollable record tables and explicit empty states. Save confirmations remain until dismissed or navigation. Rapid reference search aborts stale requests immediately.
- Dari and Pashto labels were added for the new navigation and list controls; existing incomplete translation remains.

## Verification

The HTTP regression suite includes status-filter, empty-state, invalid-filter and today-filter checks. The existing CI workflow is the regression entry point. No new claims of clinical, Windows/MariaDB, WCAG or browser validation are made by this change. Before clinical deployment, complete all existing production-readiness release gates. No data migration or reseeding is required for this stage.
