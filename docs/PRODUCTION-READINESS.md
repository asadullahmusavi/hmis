# Production and clinical release gates

**Current decision: NOT READY for live patient care.** This build must not be represented as JCI-accredited, HIPAA-compliant, ISO-certified, HL7/FHIR-conformant, DICOM-integrated, or legally approved in Afghanistan. International-hospital capability is a program of validated workflows, trained people, operational controls and tested integrations—not a visual style or a module count.

## Hospital governance and local requirements

A hospital must appoint accountable clinical, nursing, laboratory, pharmacy, information-security and operational owners. Confirm applicable Afghan requirements with qualified local professionals; this repository supplies no legal opinion. Define data ownership, retention, access, patient consent, minor/guardian identity, reporting, downtime and incident-response procedures. Validate patient matching, duplicate prevention/merging, uncertain dates and unidentified emergency patients using approved workflows. Review every clinical label and translation in Dari and Pashto.

## Clinical capabilities still missing or incomplete

| Domain | Release gap |
|---|---|
| Emergency/ICU | No validated triage or resuscitation workflow, observation chart, ICU device integration, structured handover or emergency break-glass access. An emergency encounter type is not an ED system. |
| Medication safety | No medication administration record, reconciliation, formulary governance, interaction checking, dose calculations, barcode verification, controlled-drug accounting, partial dispensing, returns or wastage workflow. The application gives no drug advice. |
| Diagnostics | No analyzer integration, specimen accession/barcodes, quality-control program, structured panels, result amendment/versioning, verified critical-result communication or acknowledgement. Manual critical flags do not notify anyone. |
| Imaging | Order/result register only; no DICOM/PACS viewer, modality worklist or image storage. |
| Surgery/anesthesia | Scheduling/consent/checklist register only; no complete perioperative/anesthesia chart, instrument counts, recovery record or operating-room device integration. |
| Maternity/newborn | Register only; no validated antenatal pathway, labor chart/partograph, newborn linkage or emergency obstetric workflow. |
| Blood bank | Inventory only; no recipient verification, compatibility/crossmatch process, reservation/issue/transfusion tracking, cold-chain integration or hemovigilance. Screening status is a manually recorded claim, not a laboratory determination. |
| Finance | No general ledger, insurance claims/contracts, taxation configuration, formal refunds/voids/reversals, cash-drawer reconciliation or audited month-end close. |
| Workforce/operations | Staff directory and equipment/supplier registers only; no payroll, roster, attendance, non-medical warehouse, ambulance dispatch, dietary, laundry, infection surveillance, morgue or complete facilities system. |
| Patient services | No portal, signed consent attachments, secure messaging, online booking/payment, SMS delivery or validated patient education. |
| Interoperability/reporting | No FHIR server, HL7 messaging, national reporting interface, ICD terminology package, integration engine or verified hospital-quality indicator suite. |
| Connectivity | No offline synchronization or conflict-resolution architecture. The local app can operate without Internet when its local server/database are available; that is not an offline mobile system. |

## Security and privacy gates

Conduct an independent security assessment with authorization and defined scope. Add reviewed MFA/SSO and account recovery, enforce patient/team/tenant access boundaries, validate all export and consent controls, secure audit events outside the application database, protect encryption keys, and implement security alerting. Use HTTPS, secure cookies, a restricted service account, encrypted storage and encrypted backups. Ensure public GitHub receives only source and synthetic test fixtures—not `.env`, database dumps, session files, logs, real records or screenshots of real patients.

## Engineering and reliability gates

Run the full suite against the chosen MariaDB/MySQL version. Test real simultaneous requests for bed allocation, transfers, appointment/theatre collisions, dispensing, payment collection and permission revocation. Exercise failures during transactions, network interruption, full disks and power outages. Define recovery objectives; restore encrypted backups into an isolated environment and verify integrity. Benchmark an approved data volume and number of users. Implement monitoring, database readiness, alerting, tested migrations, retention jobs, log rotation, reliable time synchronization, change approval, rollback and emergency support.

The provided native PHP development server and local XAMPP defaults are for evaluation only. A production architecture needs its own reviewed deployment, patching, networking and key-management design. Never expose phpMyAdmin or an unrestricted database service to the Internet.

## Acceptance and sign-off

Document supervised user acceptance for each delivered workflow, including failed and repeated submissions, incorrect patient selection, accessibility, keyboard-only use, language and mobile layouts. Complete a clinical hazard assessment and remediation log. Agree a downtime paper workflow and reconciliation process. Train staff with synthetic cases. Require documented approval by the accountable clinical and technical owners before onboarding genuine patients. A successful installation, green unit tests or a polished dashboard is not that approval.

## Standards references for future engineering work

These are reference points, not implemented integrations or compliance claims:

- HL7 FHIR security and privacy guidance: https://www.hl7.org/fhir/security.html
- PHP built-in web server limitations: https://www.php.net/manual/en/features.commandline.webserver.php
- OWASP Application Security Verification Standard: https://owasp.org/www-project-application-security-verification-standard/
