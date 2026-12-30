# Clinical Glass reference redesign

The two supplied medical-dashboard references establish the pale icy-blue canvas,
rounded floating navigation, blue circular selection, pill search, three-column
medical workspace, central X-ray-style anatomy art, clinician rows and blue action card.

The dashboard shows existing authorized hospital metrics and today's recorded
appointments. The patient health screen shows the actual selected patient's
latest recorded vitals, documented care context and links to permitted patient
modules. No sample names, fabricated measurements, false emergency buttons,
diagnostic hotspots, invented doctor availability or simulated vital traces
are used. Existing history charts, exact records, period controls, workflow
queues, scheduling, permissions, multilingual navigation and print remain.

The new SVG is a locally authored stylized anatomical illustration, not a
photorealistic 3D rendering, medical image or validated anatomy model.
The original screenshot itself is not embedded. All assets are local, using
native CSS grid/container queries, SVG and a small vanilla JavaScript rail
toggle; no package installation or remote requests. The compact rail expands
on demand; at phone sizes the existing full mobile navigation remains.
The three-column clinical stage stacks on small screens. Existing evaluation
warnings remain mandatory. Test with synthetic records only.

Files: clinical-glass.css, clinical-glass.js, care-anatomy.svg, new clinical
partials, shared shell and dashboard/health views. The health controller reuses
the existing permission-filtered patient context service. No database changes.
HTTP and browser regressions cover the new assets and layout while retaining
existing functional checks. A real visual/clinical accessibility review remains
necessary before use; this is not clinical validation.

The clinical stage includes a compact patient identity card and per-vital mini
point plots. The plots use only recorded numeric samples in the selected period,
label systolic pressure separately, and show an honest empty state; the existing
full charts and exact observations table remain available.
