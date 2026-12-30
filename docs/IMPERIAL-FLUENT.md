# Sehat HMIS — Imperial Fluent workspace

This screen-only redesign builds on the existing Windows 11–inspired Fluent light
and workspace refinement layers. The new final local stylesheet is
`public/assets/imperial-fluent.css`, loaded by both authenticated and guest views.
The task-structure and loading-state release is documented in [WORKSPACE-UX.md](WORKSPACE-UX.md).

## Visual system

- Mica-inspired neutral canvas and navigation; selection rail and keyboard focus.
- Light, subtly cyan-tinted command-center header and sign-in story, with accessible CMYK-cyan primary controls and key-black text.
- 16px layered work surfaces, 12px compact status cards, 9px controls.
- Segoe UI Variable/local fallbacks; logical properties and unchanged RTL support.
- Readable opaque records, restrained shadows, contained table scrolling, existing
  density and focus mode, command launcher and permission-aware navigation.
- Existing CMYK dashboard category accents and clinical/finance state labels retain
  their meanings. No animation of clinical values or additional fake metrics.
- Responsive screen rules, reduced motion and forced-colors fallbacks. No external
  fonts, libraries, images or additional tracking requests.

## Scope and verification

No controllers, data sources, routes, authorization rules, clinical logic, database
schema, migrations or print templates are changed. The original evaluation warning
is retained; the login disclosure also remains visible on mobile. The stylesheet
is screen-only and standalone audited print documents do not load it.

HTTP and browser regression expectations are updated to check the new palette,
asset, contrast pairs, header and card geometry while retaining prior responsive,
permission, form, table, print and workflow checks. A visual review of desktop,
mobile and RTL with synthetic records is required before release. Do not treat
this design change as clinical validation or comprehensive accessibility certification.

To roll back the visual treatment, revert the redesign commit; no data migration
is required.
