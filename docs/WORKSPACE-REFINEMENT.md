# Sehat HMIS workspace refinement

This screen-only enhancement retains the existing Fluent-light palette and the authorized server workflows. It is a design direction, not a claim of a future formal 2030 standard.

- Standardized header, primary actions and panel spacing. Status filters show consistent labels, colored status dots, counts and selected checks without changing their server-side query or clinical meaning.
- Bed directory warning explicitly distinguishes physical status from actual occupancy.
- Patient search and page/action search are separate and have a single focus boundary. Ordinary form fields retain their keyboard focus indicators.
- The language control uses native details with explicit CSRF-protected language POST buttons; works without JavaScript. Escape and outside click dismiss it with JS.
- Command palette has a unified search field, scrollable results, a clear close button and keyboard navigation. HR links are limited to existing permissions and the installed HR schema.
- The evaluation disclaimer remains readable at desktop and mobile sizes. Screen changes do not alter standalone printed documents.

Run the existing source/HTTP and browser regression suites. Browser checks require Chrome and ChromeDriver. No database migration is needed for this UI release.
