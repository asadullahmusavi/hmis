# Fingerprint attendance

This is a vendor-neutral ingestion and HR review module, not a biometric SDK or fingerprint matcher. Enroll and verify fingerprints on the physical scanner. HMIS never receives images, templates or raw biometric payloads. Use the genuine successful fingerprint event log, not a card/PIN export disguised as fingerprint.

## Upgrade
Back up the local database and APP_KEY, then run `php scripts/upgrade-fingerprint.php --apply`. This creates three tables (devices, mappings, punches) without replacing existing HR tables. Fresh installations include the migration. Open /hr/fingerprint from the attendance page.

## Real terminal workflow
1. Register a terminal in Devices. Reauthenticate and copy the one-time token into the trusted bridge; only its SHA-256 hash is stored. Disable revokes the token; re-enable then rotate to reconnect.
2. Enroll employees on the physical scanner. Link their terminal IDs to staff records. Identifiers are canonical uppercase ASCII, preserving leading zeros. Do not recycle terminal IDs. Revoke incorrect mappings; use a new ID.
3. Import normalized CSV or configure a trusted vendor-specific bridge to send JSON. There is no built-in proprietary ZKTeco/Hikvision/other adapter: the actual model, SDK and network must be known.
4. Review pending IN/OUT events for the same employee and approve a completed shift. Raw seconds are retained; attendance uses existing minute precision. Overnight shifts up to 24 hours are supported. One attendance per employee/day; conflicts never overwrite records. Exclude exceptions with reasons, or resolve previously unmapped identities explicitly.
5. Reviewed records feed the existing attendance, prints and payroll. Mapped pending punches within the payroll month block approval. Late events do not change approved payroll. Manual edits of fingerprint-linked records require a new reason.
6. Leave, holidays, missing scans and other exceptions use the authorized manual workflow. No automatic absence, lateness penalty, overtime pay or salary deduction is inferred.

## Input contract
POST /api/hr/fingerprint/punches with Authorization: Bearer <device token> and Content-Type: application/json. JSON contains only an events array with the exact five string fields:
event_id, terminal_user_id, occurred_at, direction, verification. CSV uses these exact headers in that order. 1–200 events and 256 KiB per batch. Timestamps use seconds and an explicit UTC offset (2026-01-15T08:00:00+04:30). Direction is in or out; verification is fingerprint. Preserve stable event IDs. Identical retries are skipped; conflicting IDs reject the entire batch. If the terminal lacks direction/verification, use a reviewed workflow rather than guessing. Response counts inserted, duplicates, unmapped indicate receipt, not attendance approval.

Remote connections require server-verified TLS. Local PHP development is loopback-only: never expose it to the network. No images, templates, cookies or unspecified data are accepted by the bridge protocol. Configure a real vendor adapter, security controls, employee notice and alternative attendance methods, retention policy and local legal review before production use.
