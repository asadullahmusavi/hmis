# Patient registration and inpatient admission

DHIS2 Tracker Capture provides the design reference, not a dependency or an
interoperability claim:
- https://docs.dhis2.org/en/use/user-guides/dhis-core-version-241/tracking-individual-level-data/capture.html
- https://docs.dhis2.org/en/implement/database-design/tracker-system-design/defining-the-tracked-entity.html

## One person, multiple episodes

Patient identity attributes stay in the existing patients record. Registration
generates a unique MRN once. Each inpatient stay is a separate admissions
record linked to that patient, with a responsible active clinician, reason and
available bed. The facility's current ward/department structure is displayed
rather than inventing a DHIS2 organisation unit or program. Clinical diagnosis,
orders, observations and discharge retain their existing permission boundaries.

## Registration capture

Grouped identity, contact and language/privacy fields are visible without
JavaScript. An explicit check uses a bounded exact name or normalized phone
match. DOB, family name and province help staff distinguish candidates. These
heuristics are not a master-patient-index identity algorithm; spelling changes,
different phone formats/country prefixes and encrypted Tazkira are not resolved.
Review is required for matching new registrations and recorded in the audit
trail. No automatic merge, deletion or diagnosis. The server recomputes the
matches inside a serialized identity-write transaction and validates the
user/form/identity/candidate-version-bound HMAC. A new or changed match requires
new review. Replayed request keys still resolve to the original record.
Only users authorized to read and write the patient registry can review matches.
Unknown dates remain unknown; estimated DOB is explicitly labeled. No national
identifier is exposed in candidates, copied into the URL or retained after a
rejected save. Users with admission write permission can register and open a
prefilled admission, without automatically occupying a bed.

## Admission capture

Patient identification (MRN, DOB and name), responsible clinician and reason,
bed assignment with real ward/department labels, then explicit confirmation.
The preview reveals any active admission and links to it instead of creating
another. New admissions use available beds in active departments. The server
locks and rechecks bed, patient and clinician; the existing unique active
assignment constraints, transfer history, discharge and cleaning workflow
remain authoritative. Snapshot status is informational, not a reservation.
New read-only intake lookups use authenticated CSRF-protected POST and audit
only action and field names. Existing clinical data are not sent to external
services. Native save works without JavaScript; potential duplicates still
require a server-rendered review.

No schema or dependency changes. No production migration, reseed, password
reset, DHIS2 API integration, WHO certification or clinical validation was
performed. Local evaluation only; test with hospital staff and approved
identification policies before live use.
