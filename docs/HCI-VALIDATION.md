# HMIS HCI review — reference workspace

## Evaluation scope

Source review and synthetic-data browser/HTTP regression coverage. The
assessment uses usability heuristics: visibility of status, match to
real tasks, user control, consistency, error prevention, recognition,
flexibility, minimalist presentation, recovery and accessible help.
Accessibility checks target readable text, focus visibility, semantic
controls, non-color cues, responsive reflow and keyboard navigation.

| Finding | Priority | Implemented correction |
|---|---|---|
| Clinical data follows decorative anatomy on phone layouts | High | Clinical-first reading order; desktop visual arrangement retained |
| Pulse dial can appear to encode clinical risk | High | Neutral decorative dial; actual value, timestamp and observed range retained |
| Fixed anchor offset fails with wrapped header | High | ResizeObserver measures actual sticky header; native scroll padding; short viewport fallback |
| No horizontal overflow feedback on some tables | Medium | Conditional hints, keyboard-region labels and readable native scrollbars |
| Repeated vertical nested scrolling on small screens | Medium | Mobile table height constraints removed; native page scroll retained |
| Hidden navigation can lose keyboard focus | Medium | Inert background, dialog focus containment and return focus |
| Current module unclear outside primary top tabs | Medium | Current-page path and direct health section links |
| Inconsistent status presentation | Medium | Shared semantic color tokens with text labels and contrast checks |
| Reference search can leave old feedback or ambiguous selection | Medium | Sequence guard, pending status, explicit retained-selection message |
| Fixed language and action labels in guest shell | Medium | Correct document direction and localized new controls |
| Appearance choice unavailable | Requested | Two native radio options with immediate browser-local persistence and default fallback |
| Old access test still expected removed CMYK asset | Regression | Check actual reference stylesheet order; retain all access assertions |

## Boundaries

No real patient data, changes to the database or remote assets. This
review does not certify clinical safety, WCAG conformance or exact
pixel equivalence to a third-party mockup. Manual assistive technology
checks, full translation review, clinician task completion/error rates,
print review and production deployment validation are still required.


## Appearance refinement

Three distinct presets and independent element controls are now
implemented. The appearance studio separates account security from visual
preferences, includes native radio/select controls, a noninteractive live
preview, status feedback and a complete default reset. Source contrast
pairs are checked for each preset and regression tests exercise the
effective settings, persistence, mobile fit and table scrolling. Clinical
status colors are independent of accent selection. Representative-user
testing and complete manual assistive-technology checks remain necessary.
