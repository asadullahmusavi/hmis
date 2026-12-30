# Sehat HMIS — Fluent Light / CMYK

## Research basis

- Microsoft Windows design principles: https://learn.microsoft.com/en-us/windows/apps/design/design-principles
- Color: https://learn.microsoft.com/en-us/windows/apps/design/style/color
- Geometry: https://learn.microsoft.com/en-au/windows/apps/design/signature-experiences/geometry
- Typography: https://learn.microsoft.com/en-us/windows/apps/design/style/typography
- Mica: https://learn.microsoft.com/en-us/windows/apps/design/style/mica
- NavigationView: https://learn.microsoft.com/windows/apps/design/controls/navigationview
- Responsive design: https://learn.microsoft.com/en-us/windows/apps/design/layout/responsive-design
- WCAG 2.2 contrast: https://www.w3.org/WAI/WCAG22/Understanding/contrast-minimum.html
- WCAG 2.2 non-text contrast: https://www.w3.org/WAI/WCAG22/Understanding/non-text-contrast

## Visual system

A quiet light gray navigation pane and canvas, white work surfaces, one cyan
selection rail, a modest heading hierarchy, restrained card elevation, compact
4px controls and 8px containers/dialogs. Segoe UI Variable is used when installed,
with local Segoe UI, Tahoma and Arial fallbacks. Dari/Pashto remain RTL and
use appropriate local font fallbacks. No fonts or UI assets are fetched remotely.

CMYK category accents use screen approximations (C #00AEEF, M #EC008C,
Y #FFF200, K #231F20). Strong accent colors appear on narrow category strips
and the brand mark, not full-page backgrounds or small body text. Darker
companions provide readable foregrounds. Clinical warnings, released-result
states, bed availability, finance losses and other semantic states retain
their explicit labels and distinct existing status palette. A magenta or yellow
metric accent is not a clinical warning. Primary actions use accessible cyan
#006786 with white text, not white on bright process cyan or yellow.

Mica-like light neutrals are a CSS interpretation; this browser application
does not use the native Windows App SDK or sample the Windows wallpaper.
The final shared stylesheet is loaded after module-specific styles, including
employee management. The older 2030 stylesheet is no longer loaded.
Screen-only overrides do not affect standalone print preview documents.

## Verification

Browser regression tests check the light rail, flat title area, white cards,
accessible cyan actions, all four CMYK dashboard accents, 4px controls,
8px cards, unchanged desktop grid, and existing responsive/RTL behaviors.
HTTP checks verify the final stylesheet and representative contrast pairs.
All print, finance, clinical, access and HR functionality remains intact.
This is design guidance and targeted contrast checking, not a claim of formal
Microsoft certification or complete WCAG conformance.

No database migrations or synthetic seeding are required for this visual update.
