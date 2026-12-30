# Sehat HMIS — iOS-inspired operational workspace

## UX audit (source review)
The previous anatomy panel consumed the operational dashboard, compressed metrics,
and duplicated clinical context. Automatic icon-only navigation changed sidebar
width and hid grouped destinations between pages. Each PHP navigation recreated
the sidebar without restoring scroll or expanded groups. The schedule timeline
was narrow; operational attention was duplicated. Legacy themes competed for
palette and geometry.

## Implementation
The dashboard now has a stable summary-first hierarchy, four metric cards at
sufficient content width, monitored attention, ward and care queues, a full-width
schedule, work queues, recorded activity and staff distribution. Anatomy and mini
plots remain on the patient Health overview page only.

ios-workspace.css is the final shared screen stylesheet; Clinical Glass is
retired from both shells. Functional legacy module layouts remain. Neutral
grouped canvas, white surfaces, accessible iOS-inspired blue, 16px cards and
10px controls, system fonts and RTL support. No remote dependency. Automatic
compact navigation is removed; focus mode and mobile drawer remain.

sidebar-state.js restores only scroll and expanded group names per browser tab
and desktop/mobile layout. The active server-rendered destination stays visible
without scrolling the main document. Temporary search results do not overwrite
normal state. Logout clears display state. No patient data, search text or
navigation URLs are stored.

No database migrations, authorization, clinical logic or print workflow changes.
HTTP/browser checks cover the new assets, dashboard hierarchy, anatomy location,
sidebar scroll and group restoration, responsive layouts and existing workflows.
A human visual review of individual modules remains recommended.
