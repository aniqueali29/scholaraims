# Offline Gate Attendance

## Scope

ScholarAIMS gate scanning is local-first: every scan is committed to IndexedDB before any server request, even while internet access is available. The implementation adapts the durable IndexedDB queue pattern reviewed in the MIT-licensed `eusibious/Student_Attendance_Managing_System` repository at commit `23d6ce270b434eb5a791c3d9cb2bc7ed99f62f68`. No React, Dexie, Google Sheets connector, backend, or UI code from that project is shipped.

## Current safety boundary

- Local events preserve their captured order and pass through the normal check-in, checkout, and exit-authorization rules when synchronized.
- The device caches only roll number, student name, class, and section. Contact and profile fields are excluded.
- Browser storage is isolated by institution and academic session.
- A standalone kiosk receives a random 256-bit bearer token during one-time online provisioning. MySQL stores only its SHA-256 hash; administrators can list and revoke registered devices.
- The server revalidates tenant, session, active student status, working day, and the applicable check-in window.
- The captured device time must match the attendance date and fall between five minutes in the future and 30 days in the past, allowing recovery from prolonged connectivity outages without accepting unlimited backdating.
- `attendance_kiosk_events` is the server idempotency ledger. Re-uploading the same event UUID returns its stored result and never applies the scan twice.
- SMS/WhatsApp notification staging and audit recording remain server-side and use the existing centralized attendance mutation flow.

## Runtime behavior

1. An administrator opens Card Scanning Attendance online once. The browser is registered and receives the standalone **Open Offline App** link.
2. The standalone PWA caches its static shell and refreshes the minimal roster snapshot while connected.
3. Every scan is written to IndexedDB before the operator is shown a saved result.
4. Pending scans synchronize with the revocable device token on the browser `online` event, when the kiosk becomes visible, and during normal reconciliation.
5. Accepted scans are removed locally. Server-rejected scans remain visible as failed and require an operator retry after the underlying issue is corrected.
6. The standalone kiosk rolls to the institution's current date automatically and refreshes its minimal student roster every five minutes while online, so it can remain open as the normal attendance application.

## Independent PC installation

The attendance PC does not need ScholarAIMS source code, XAMPP, PHP, or MySQL. An administrator opens Card Scanning Attendance on the online ScholarAIMS server, chooses **Set Up Another PC**, and generates a dedicated private setup key. On the new PC, the operator opens the standalone Offline Attendance URL, enters that key once, and installs the PWA from the browser. The device then cold-starts and records scans offline; the online ScholarAIMS API remains the authoritative synchronization endpoint.

After its first online load, the standalone shell can cold-start and continue scanning without internet or an active administrator session. It synchronizes automatically when connectivity returns.

## Verification

- `tests/test_offline_attendance_sync.php`: tenant/session isolation, privacy, captured-time check-in/checkout, event-ledger replay, and future-clock rejection.
- `tests/test_kiosk_fast_scan_response.php`: rapid scan queue, timeout persistence, server locking, cooldown, timing schedules, and attendance regression.
- `tests/test_attendance_lifecycle_and_verification.php`: the eight-case attendance engine lifecycle.
- `tests/test_student_exit_authorizations.php`: live checkout and exit authorization regression.
- `playwright/specs/33a_offline_attendance_storage.spec.js`: Chromium IndexedDB persistence, reconnection cleanup, service-worker cold start, and scanning after reload with the network disconnected.
- `playwright/specs/33_attendance_lifecycle_and_verification.spec.js`: authenticated kiosk offline workflow when the E2E login challenge is available.

## Next phase

Before authorizing multiple independent physical gate devices for the same students, add clock-drift reporting and an explicit cross-device conflict review. Device-data encryption at rest should be added where the deployment platform provides a non-exportable device key.
