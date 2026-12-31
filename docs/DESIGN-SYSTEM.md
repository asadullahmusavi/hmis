# Sehat HMIS — reference-inspired clinical workstation

## Visual direction

The supplied reference is a pale mint / ice-blue clinical dashboard with a
rounded outer workspace, horizontal pill navigation, softly highlighted
primary actions, anatomical illustration and compact measurement cards.

The former navy, iOS, CMYK, Fluent, Imperial Fluent and clinical-glass
presentation layers are removed from the active application and their
obsolete assets are deleted. The new visual theme is
`public/assets/reference-ui.css`. Existing foundational layout, module
geometry, semantic status styling, loading feedback and paper-print CSS
remain as functional infrastructure rather than being reimplemented from
scratch. This reduces the risk of breaking accounting, permissions,
data entry, bed transfers and print workflows.

## Layout and interaction

- Full-width workstation with top-level native navigation pills,
  permission-checked patient search, language selector, account access,
  sign-out and a complete module drawer at all screen sizes.
- The drawer retains role-scoped links, search, keyboard focus trapping,
  Escape close, scroll/group display preferences and return focus.
  The module directory remains reachable without JavaScript.
- The hospital command center uses real operational counts, queues,
  bed occupancy, scheduled events and authorized quick actions.
- Standard module pages share the glass palette, consistent buttons,
  readable tables, forms, filters and record actions.
- Patient health uses a two-column composition with an original shaded
  digestive-system SVG at left and actual recorded observations,
  observed-value charts and care context at right. The illustration
  supports zoom and a standalone SVG view. It is generic artwork, not a
  scan, diagnostic finding or patient image.
- A pulse dial uses relative position only within the displayed observed
  sample range when the latest observation is included and the range is
  nonzero. It is explicitly not a medical reference range or monitoring
  threshold. Missing data remain missing.
- No fictitious risk score, heart age, HbA1c, cholesterol, lifestyle
  prescriptions or continuous monitoring is introduced.
- Existing RTL direction, keyboard support, reduced motion, permissions,
  request keys, confirmation, native validation and audited print paths
  remain in place.

## Verification boundary

This is an implementation of the reference visual language, not a
pixel-perfect replica of a third-party mockup. The source has different
clinical data, workflows and language requirements and a newly drawn
SVG rather than the original 3D artwork. Browser regression tests check
the navigation, illustration, zoom, observations, role boundaries and
mobile fitting. Human review with representative staff and testing on
the target Windows/XAMPP browser remain required. No database migration,
reseeding or credentials reset is required.
