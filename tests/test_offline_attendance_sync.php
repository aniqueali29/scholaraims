<?php

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AttendanceService.php';
require_once __DIR__ . '/../includes/AttendanceKioskDeviceService.php';

$installOfflineLedger = require __DIR__ . '/../includes/migrations/list/m312_offline_attendance_event_ledger.php';
$installOfflineLedger($conn);
$installOneTimePairing = require __DIR__ . '/../includes/migrations/list/m313_one_time_attendance_kiosk_pairing.php';
$installOneTimePairing($conn);
$installPopupDuration = require __DIR__ . '/../includes/migrations/list/m314_attendance_scan_result_duration.php';
$installPopupDuration($conn);
$installScannerClass = require __DIR__ . '/../includes/migrations/list/m315_attendance_scanner_class_scope.php';
$installScannerClass($conn);
$installScannerMultiClass = require __DIR__ . '/../includes/migrations/list/m316_attendance_scanner_multi_class_scope.php';
$installScannerMultiClass($conn);

function offline_attendance_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$institutionId = 0;
$otherInstitutionId = 0;
$sessionId = 0;
$nextSessionId = 0;
$userId = 0;
$studentId = 0;
$otherStudentId = 0;
$academicClassId = 0;
$secondAcademicClassId = 0;
$deviceId = 0;
$deviceToken = '';

try {
    $suffix = strtoupper(bin2hex(random_bytes(4)));
    $name = "DEV_TEST_OFFLINE_ATTENDANCE_{$suffix}";
    $email = strtolower($name) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $name, $email);
    $stmt->execute();
    $institutionId = (int)$conn->insert_id;
    $otherName = $name . '_OTHER';
    $otherEmail = 'other-' . $email;
    $stmt->bind_param('ss', $otherName, $otherEmail);
    $stmt->execute();
    $otherInstitutionId = (int)$conn->insert_id;
    $stmt->close();

    $sessionName = "DEV_TEST_OFFLINE_SESSION_{$suffix}";
    $stmt = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
    $stmt->bind_param('iss', $institutionId, $sessionName, $sessionName);
    $stmt->execute();
    $sessionId = (int)$conn->insert_id;
    $stmt->close();

    $username = 'dev_offline_' . strtolower($suffix);
    $stmt = $conn->prepare("INSERT INTO users (institution_id, username, email, password, role) VALUES (?, ?, ?, 'hash', 'super_admin')");
    $stmt->bind_param('iss', $institutionId, $username, $email);
    $stmt->execute();
    $userId = (int)$conn->insert_id;
    $stmt->close();

    $deviceService = new AttendanceKioskDeviceService($conn);
    $registered = $deviceService->register($institutionId, $sessionId, $userId, 'DEV_TEST Offline Kiosk');
    $deviceId = (int)($registered['device_id'] ?? 0);
    $setupKey = (string)($registered['setup_key'] ?? '');
    offline_attendance_assert(!empty($registered['success']) && $deviceId > 0 && strlen($setupKey) === 43, 'Administrator can provision a one-time kiosk setup key');
    offline_attendance_assert($deviceService->authenticate($setupKey) === null, 'Setup key cannot authenticate as a reusable kiosk credential');
    $paired = $deviceService->exchangeSetupKey($setupKey);
    $deviceToken = (string)($paired['device_token'] ?? '');
    offline_attendance_assert(strlen($deviceToken) === 43 && $deviceService->exchangeSetupKey($setupKey) === null, 'Setup key exchanges exactly once for a separate device credential');
    $authenticatedDevice = $deviceService->authenticate($deviceToken);
    offline_attendance_assert((int)($authenticatedDevice['institution_id'] ?? 0) === $institutionId && (int)($authenticatedDevice['session_id'] ?? 0) === $sessionId, 'Kiosk token resolves only its tenant and academic session');
    $stmt = $conn->prepare('SELECT token_hash FROM attendance_kiosk_devices WHERE id = ? AND institution_id = ?');
    $stmt->bind_param('ii', $deviceId, $institutionId);
    $stmt->execute();
    $storedToken = (string)($stmt->get_result()->fetch_assoc()['token_hash'] ?? '');
    $stmt->close();
    offline_attendance_assert($storedToken === hash('sha256', $deviceToken) && $storedToken !== $deviceToken, 'Kiosk token is stored only as a SHA-256 hash');
    $healthy = $deviceService->recordSyncHealth($institutionId, $deviceId, [['success' => true]], date('Y-m-d H:i:s'), date_default_timezone_get());
    $skewed = $deviceService->recordSyncHealth($institutionId, $deviceId, [['success' => true]], date('Y-m-d H:i:s', time() + 601), date_default_timezone_get());
    offline_attendance_assert(empty($healthy['clock_warning']) && !empty($skewed['clock_warning']), 'Device health records successful synchronization and detects clock drift over five minutes');

    $stmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, '1st Year', 1, 1, 1)");
    $stmt->bind_param('i', $institutionId);
    $stmt->execute();
    $academicClassId = (int)$conn->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, '2nd Year', 2, 2, 1)");
    $stmt->bind_param('i', $institutionId);
    $stmt->execute();
    $secondAcademicClassId = (int)$conn->insert_id;
    $stmt->close();

    $roll = "DEV-OFFLINE-{$suffix}";
    $studentName = "DEV_TEST Offline Student {$suffix}";
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, gender, status, class_name, parent_phone, email) VALUES (?, ?, ?, ?, 'Other', 'active', '1st Year', '03001234567', ?)");
    $stmt->bind_param('iisss', $institutionId, $sessionId, $roll, $studentName, $email);
    $stmt->execute();
    $studentId = (int)$conn->insert_id;
    $otherRoll = "DEV-OFFLINE-OTHER-{$suffix}";
    $otherStudentName = 'DEV_TEST Other Tenant Student';
    $stmt->bind_param('iisss', $otherInstitutionId, $sessionId, $otherRoll, $otherStudentName, $otherEmail);
    $stmt->execute();
    $otherStudentId = (int)$conn->insert_id;
    $stmt->close();

    $settings = [
        'enable_scanning' => 1,
        'checkin_start' => '00:00:00',
        'checkin_end' => '00:00:01',
        'late_starts_at' => '00:00:01',
        'checkout_start' => '00:00:02',
        'checkout_end' => '23:59:59',
        'enable_sms' => 0,
        'auto_send_sms' => 0,
        'scan_debounce_seconds' => 1,
        'scan_result_popup_seconds' => 7,
        'scanner_class_names' => ['1st Year', '2nd Year'],
        'working_days' => 'Mon,Tue,Wed,Thu,Fri,Sat,Sun',
    ];
    $service = new AttendanceService($conn, $institutionId, $sessionId, $userId);
    $savedSettings = $service->saveGlobalAttendanceSettings($settings, $email);
    $storedSettings = $service->getGlobalAttendanceSettings();
    offline_attendance_assert(!empty($savedSettings['success']) && (int)($storedSettings['scan_result_popup_seconds'] ?? 0) === 7 && ($storedSettings['scanner_class_names'] ?? []) === ['1st Year', '2nd Year'], 'Scan-result popup duration and scanner classes are validated and persisted per institution');

    $roster = $service->getOfflineKioskRoster(date('Y-m-d'));
    offline_attendance_assert(!empty($roster['success']) && count($roster['students'] ?? []) === 1, 'Offline roster is tenant- and session-scoped');
    offline_attendance_assert(($roster['students'][0]['roll_no'] ?? '') === $roll, 'Offline roster contains the active gate identity');
    offline_attendance_assert(($roster['attendance_classes'] ?? []) === ['1st Year', '2nd Year'], 'Offline roster carries every administrator-selected attendance class');
    offline_attendance_assert(($roster['class_counts'] ?? []) === ['1st Year' => 1, '2nd Year' => 0], 'Offline roster reports each selected class student total');
    offline_attendance_assert(!array_key_exists('parent_phone', $roster['students'][0]) && !array_key_exists('email', $roster['students'][0]), 'Offline roster excludes contact information');
    offline_attendance_assert(isset($roster['attendance_policy']['enabled'], $roster['attendance_policy']['working_day'], $roster['attendance_policy']['checkin_start'], $roster['attendance_policy']['checkout_end']), 'Offline roster carries the resolved date-specific attendance policy');

    $capturedAt = date('Y-m-d') . ' 00:00:00';
    $wrongClass = $service->processKioskScan($roll, date('Y-m-d'), array_merge($settings, ['scanner_class_names' => ['2nd Year']]), 'super_admin', $email);
    offline_attendance_assert(empty($wrongClass['success']) && str_contains((string)($wrongClass['message'] ?? ''), 'configured for 2nd Year'), 'Server rejects a scan outside the administrator-selected attendance class');
    $first = $service->syncOfflineKioskScans([[
        'event_id' => 'a1111111-1111-4111-8111-111111111111',
        'roll_no' => $roll,
        'captured_at' => $capturedAt,
    ]], $settings, 'super_admin', $email, $deviceId);
    $firstResult = $first['results'][0] ?? [];
    offline_attendance_assert(!empty($firstResult['success']) && !empty($firstResult['checkin']) && !empty($firstResult['offline_sync']), 'Offline event synchronizes as a captured-time check-in');
    $stmt = $conn->prepare('SELECT device_id FROM attendance_kiosk_events WHERE institution_id = ? AND event_uuid = ?');
    $firstEventId = 'a1111111-1111-4111-8111-111111111111';
    $stmt->bind_param('is', $institutionId, $firstEventId);
    $stmt->execute();
    $eventDeviceId = (int)($stmt->get_result()->fetch_assoc()['device_id'] ?? 0);
    $stmt->close();
    offline_attendance_assert($eventDeviceId === $deviceId, 'Server event ledger records the originating kiosk device');
    $capturedDate = substr($capturedAt, 0, 10);
    $statefulRoster = $service->getOfflineKioskRoster($capturedDate);
    $statefulStudent = $statefulRoster['students'][0] ?? [];
    offline_attendance_assert(
        !empty($statefulStudent['checkin_time'])
        && ($statefulStudent['attendance_status'] ?? '') === 'present'
        && empty($statefulStudent['checkout_time']),
        'Offline roster caches today’s authoritative check-in state for local lifecycle decisions'
    );

    $duplicate = $service->syncOfflineKioskScans([[
        'event_id' => 'a1111111-1111-4111-8111-111111111111',
        'roll_no' => $roll,
        'captured_at' => $capturedAt,
    ]], $settings, 'super_admin', $email, $deviceId);
    offline_attendance_assert(!empty($duplicate['results'][0]['checkin']) && !empty($duplicate['results'][0]['replayed']), 'Repeated event UUID returns the stored result without applying attendance twice');
    $stmt = $conn->prepare('SELECT checkin_time, checkout_time FROM global_attendance WHERE institution_id = ? AND student_id = ? AND att_date = ?');
    $stmt->bind_param('iis', $institutionId, $studentId, $capturedDate);
    $stmt->execute();
    $attendance = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();
    offline_attendance_assert(!empty($attendance['checkin_time']) && $attendance['checkout_time'] === null, 'Replaying the same local event cannot turn a check-in into a checkout');

    $debounced = $service->syncOfflineKioskScans([[
        'event_id' => 'd4444444-4444-4444-8444-444444444444',
        'roll_no' => $roll,
        'captured_at' => $capturedAt,
    ]], $settings, 'super_admin', $email, $deviceId);
    offline_attendance_assert(!empty($debounced['results'][0]['already']) && empty($debounced['results'][0]['checkout']), 'Captured-time debounce ignores a distinct duplicate event without relying on server processing delay');

    $checkout = $service->syncOfflineKioskScans([[
        'event_id' => 'b2222222-2222-4222-8222-222222222222',
        'roll_no' => $roll,
        'captured_at' => date('Y-m-d H:i:s', strtotime($capturedAt) + 2),
    ]], $settings, 'super_admin', $email, $deviceId);
    offline_attendance_assert(!empty($checkout['results'][0]['checkout']), 'A distinct later local event preserves the normal checkout lifecycle');

    $future = $service->syncOfflineKioskScans([[
        'event_id' => 'c3333333-3333-4333-8333-333333333333',
        'roll_no' => $roll,
        'captured_at' => date('Y-m-d H:i:s', time() + 600),
    ]], $settings, 'super_admin', $email, $deviceId);
    offline_attendance_assert(empty($future['results'][0]['success']), 'Server rejects an implausible future device timestamp');
    $stmt = $conn->prepare('DELETE FROM global_attendance WHERE institution_id = ? AND student_id = ?');
    $stmt->bind_param('ii', $institutionId, $studentId);
    $stmt->execute();
    $stmt->close();
    $checkoutOnlySettings = array_merge($settings, [
        'checkin_start' => '00:00:00',
        'checkin_end' => '00:00:01',
        'late_starts_at' => '00:00:00',
        'checkout_start' => '00:00:02',
        'checkout_end' => '23:59:59',
    ]);
    $missingCheckin = $service->syncOfflineKioskScans([[
        'event_id' => 'e5555555-5555-4555-8555-555555555555',
        'roll_no' => $roll,
        'captured_at' => date('Y-m-d H:i:s'),
    ]], $checkoutOnlySettings, 'super_admin', $email, $deviceId);
    $missingCheckinResult = $missingCheckin['results'][0] ?? [];
    offline_attendance_assert(
        empty($missingCheckinResult['success'])
        && !empty($missingCheckinResult['retryable'])
        && ($missingCheckinResult['reason_code'] ?? '') === 'missing_checkin',
        'Checkout queued before its check-in reaches the server remains retryable for cross-device reconciliation'
    );
    $expiredMissingCheckin = $service->syncOfflineKioskScans([[
        'event_id' => 'f6666666-6666-4666-8666-666666666666',
        'roll_no' => $roll,
        'captured_at' => date('Y-m-d H:i:s', time() - 2 * 86400),
    ]], $checkoutOnlySettings, 'super_admin', $email, $deviceId);
    offline_attendance_assert(
        empty($expiredMissingCheckin['results'][0]['success'])
        && empty($expiredMissingCheckin['results'][0]['retryable'])
        && str_contains((string)($expiredMissingCheckin['results'][0]['message'] ?? ''), 'within 24 hours'),
        'An orphan checkout becomes a terminal rejection after its reconciliation window'
    );
    $deviceService->recordSyncHealth($institutionId, $deviceId, [
        ['success' => true],
        ['success' => false, 'retryable' => true, 'message' => 'Temporary failure'],
    ], date('Y-m-d H:i:s'), date_default_timezone_get());
    $stmt = $conn->prepare('SELECT consecutive_sync_failures FROM attendance_kiosk_devices WHERE id = ? AND institution_id = ?');
    $stmt->bind_param('ii', $deviceId, $institutionId);
    $stmt->execute();
    $partialFailures = (int)($stmt->get_result()->fetch_assoc()['consecutive_sync_failures'] ?? 0);
    $stmt->close();
    offline_attendance_assert($partialFailures > 0, 'A partial batch with retryable failures does not reset device failure health');
    $deviceHealth = (new AttendanceKioskDeviceService($conn))->listForInstitution($institutionId);
    $testedDeviceHealth = current(array_filter($deviceHealth, static fn(array $device): bool => (int)$device['id'] === $deviceId)) ?: [];
    offline_attendance_assert((int)($testedDeviceHealth['rejected_event_count'] ?? 0) >= 1 && !empty($testedDeviceHealth['last_rejected_at']), 'Device health surfaces recent server-rejected scans for unattended administrator review');

    $client = file_get_contents(__DIR__ . '/../student_management/assets/js/kiosk_offline.js') ?: '';
    $scannerClient = file_get_contents(__DIR__ . '/../student_management/assets/js/kiosk.js') ?: '';
    $standaloneClient = file_get_contents(__DIR__ . '/../student_management/offline-attendance/app.js') ?: '';
    $standaloneHtml = file_get_contents(__DIR__ . '/../student_management/offline-attendance/index.html') ?: '';
    $serviceWorker = file_get_contents(__DIR__ . '/../student_management/offline-attendance/sw.js') ?: '';
    $attendanceService = file_get_contents(__DIR__ . '/../includes/AttendanceService.php') ?: '';
    offline_attendance_assert(str_contains($client, "indexedDB.open(dbName, 1)") && str_contains($client, "createObjectStore('scans'"), 'Client uses a durable IndexedDB scan queue');
    offline_attendance_assert(str_contains($client, "window.addEventListener('online'") && str_contains($client, 'recoverConnection()'), 'Client actively verifies the server and synchronizes when connectivity returns');
    offline_attendance_assert(str_contains($client, 'serverReachable = false') && str_contains($client, "return { success: false, offline: true }"), 'Network fetch failures remain queued and display as offline');
    offline_attendance_assert(str_contains($client, 'pending.sort') && strpos($client, 'pending.sort') < strpos($client, 'pending.slice(0, 100)'), 'Client orders the complete pending backlog before splitting it into synchronization batches');
    offline_attendance_assert(str_contains($client, 'queued_at_ms: Date.now()') && str_contains($client, 'oldestPendingAgeMs') && str_contains($standaloneClient, 'SYNC DELAYED') && str_contains($scannerClient, 'sync delayed'), 'Both scanner interfaces escalate a pending queue that has been stuck for over ten minutes');
    offline_attendance_assert(str_contains($client, 'result.success || !result.retryable') && str_contains($client, "status: result.success ? 'processed' : 'review'") && str_contains($client, "status: 'pending'"), 'Temporary server failures remain pending while final server results become processed or review receipts');
    offline_attendance_assert(str_contains($client, "sync.register('scholaraims-attendance-sync')") && str_contains($serviceWorker, "self.addEventListener('sync'") && str_contains($serviceWorker, 'synchronizePendingScans'), 'Installed app registers closed-window background synchronization for locally committed scans');
    offline_attendance_assert(str_contains($serviceWorker, 'new AbortController()') && str_contains($serviceWorker, 'controller.abort(), 12000') && str_contains($serviceWorker, 'clearTimeout(timeoutId)'), 'Closed-window synchronization times out stalled network requests so browser retry can recover');
    offline_attendance_assert(str_contains($client, "navigator.locks.request('scholaraims-attendance-sync-lock'") && str_contains($serviceWorker, "navigator.locks.request('scholaraims-attendance-sync-lock'"), 'Page and service worker serialize queue synchronization through one cross-context lock');
    offline_attendance_assert(str_contains($client, 'storageIdentity') && str_contains($client, 'migrateLegacySessionQueues') && str_contains($serviceWorker, '`device-${Number(config.deviceId)}`'), 'Device-stable storage preserves and migrates pending queues across academic-session rollover');
    offline_attendance_assert(str_contains($client, "status: result.success ? 'processed' : 'review'") && str_contains($client, 'getScanRecords') && str_contains($standaloneHtml, 'id="viewReviewCard"') && str_contains($standaloneClient, "'OUT OF TIME'"), 'Resolved scans retain a current-day local receipt and rejected scans remain visible for review');
    offline_attendance_assert(str_contains($standaloneClient, "registration.update()") && str_contains($standaloneClient, "controllerchange"), 'Installed app activates deployed service-worker updates automatically');
    offline_attendance_assert(str_contains($client, 'context.dynamicDate') && str_contains($client, 'saOfflineAttendanceRefreshTimer'), 'Reusable kiosk rolls dates and refreshes its roster without a page restart');
    offline_attendance_assert(str_contains($client, 'rosterDate !== attendanceDate()'), 'Roster health becomes stale immediately when the institution attendance date rolls over');
    offline_attendance_assert(str_contains($client, 'localScanDecision') && str_contains($client, 'attendance_policy: data.attendance_policy || null') && str_contains($client, 'action_hint: decision.action'), 'Terminal uses the cached timing scheme and attendance lifecycle before committing an offline scan');
    offline_attendance_assert(str_contains($client, 'time <= checkinEnd') && str_contains($attendanceService, '$now <= $limit_in'), 'Server and offline terminal enforce the configured check-in cutoff');
    offline_attendance_assert(str_contains($client, 'scholaraims-attendance-roster-lock') && str_contains($client, "getScansByStatus('pending')") && str_contains($client, 'event.action_hint'), 'Roster refresh preserves pending local attendance projections under one scanner lock');
    offline_attendance_assert(str_contains($client, 'saOfflineAttendanceConnectivityTimer') && str_contains($client, '15 * 1000') && str_contains($client, 'connectivityProbe'), 'Terminal probes a failed connection every fifteen seconds without overlapping requests');
    offline_attendance_assert(str_contains($standaloneClient, 'activeForegroundEventId') && str_contains($standaloneClient, 'results.find') && str_contains($standaloneClient, 'if (!foregroundResult) return') && str_contains($scannerClient, 'foregroundEventIds.has') && !str_contains($scannerClient, "accepted++;\n                showScanResult(result);"), 'Both scanner interfaces update background results without opening a modal for an old queued scan');
    offline_attendance_assert(str_contains($standaloneClient, "state: 'SYNC DELAYED'") && str_contains($standaloneClient, 'Saved locally. Synchronization is delayed:') && str_contains($scannerClient, 'Saved on this device. Synchronization is delayed:'), 'A server-side synchronization error reports the locally durable scan truthfully instead of claiming attendance data was lost');
    offline_attendance_assert(str_contains($standaloneClient, 'Boolean(foregroundResult.retryable)') && str_contains($scannerClient, '} else if (result.retryable) {') && str_contains($scannerClient, 'remain saved locally and will retry'), 'Retryable synchronization results are reported as delayed rather than permanently rejected');
    $attendanceController = file_get_contents(__DIR__ . '/../student_management/global_attendance.php') ?: '';
    offline_attendance_assert(strpos($attendanceController, '$isAjax = isset') < strpos($attendanceController, 'requireLogin(') && str_contains($attendanceController, "'code' => 'session_expired'") && str_contains($scannerClient, 'parseAttendanceJson'), 'Expired attendance AJAX sessions return structured JSON instead of an HTML login page');
    offline_attendance_assert(str_contains($standaloneHtml, 'module=global_attendance_records.php') && str_contains($standaloneHtml, 'Attendance records'), 'Terminal links to the protected date-wise attendance records interface');
    offline_attendance_assert(str_contains($standaloneHtml, 'id="viewQueue"') && str_contains($standaloneHtml, 'id="queueModal"') && str_contains($client, 'getScanRecords') && str_contains($standaloneClient, 'openScanRecords') && str_contains($standaloneClient, 'item.action_hint') && str_contains($standaloneClient, 'item.result_message'), 'Terminal exposes pending, review, and processed local records without mixing them into authoritative server attendance records');
    offline_attendance_assert(!str_contains($client, 'parent_phone') && !str_contains($client, 'email'), 'Offline client does not request or persist student contact fields');
    $deviceApi = file_get_contents(__DIR__ . '/../student_management/attendance_kiosk_api.php') ?: '';
    $schema = file_get_contents(__DIR__ . '/../install/schema.sql') ?: '';
    $apacheConfig = file_get_contents(__DIR__ . '/../.htaccess') ?: '';
    $scannerPanel = file_get_contents(__DIR__ . '/../student_management/views/attendance/kiosk/scanner_panel.php') ?: '';
    $settingsModal = file_get_contents(__DIR__ . '/../student_management/views/attendance/kiosk/settings_modal.php') ?: '';
    offline_attendance_assert(str_contains($standaloneClient, 'bootstrapDevice') && str_contains($standaloneClient, 'setupForm'), 'Independent app supports first-time setup without copying the main project');
    offline_attendance_assert(str_contains($deviceApi, "\$action === 'bootstrap'") && str_contains($deviceApi, 'device_name'), 'Device API exposes a token-authenticated bootstrap handshake');
    offline_attendance_assert(str_contains($deviceApi, "'reason_code' => 'clock_drift'") && strpos($deviceApi, 'abs((int)$clockSkew) > 300') < strpos($deviceApi, 'syncOfflineKioskScans(') && str_contains($client, 'assertTrustedClock'), 'Clock drift is blocked before attendance mutation and while a trusted terminal session remains open');
    offline_attendance_assert(str_contains($client, 'parseJsonResponse') && str_contains($standaloneClient, 'response.text()') && str_contains($serviceWorker, 'response.text()') && !str_contains($scannerClient, '.json()'), 'Attendance clients reject HTML error pages without exposing JSON parser errors');
    offline_attendance_assert(str_contains($schema, '`pairing_token_hash` char(64) DEFAULT NULL') && str_contains($schema, '`credential_expires_at` datetime DEFAULT NULL') && str_contains($schema, '`last_sync_attempt_at` datetime DEFAULT NULL') && str_contains($schema, 'uq_attendance_kiosk_pairing_token'), 'Fresh-install schema includes one-time pairing, credential rotation, and unattended device-health fields');
    offline_attendance_assert(str_contains($deviceApi, 'SELECT institution_name, logo_small_path, logo_path, favicon_path FROM institutions') && str_contains($deviceApi, "'institution_name' => \$institutionName") && str_contains($deviceApi, "'institution_logo_url' => \$institutionLogoUrl") && str_contains($deviceApi, "'institution_favicon_url' => \$institutionFaviconUrl") && str_contains($standaloneHtml, 'id="institutionLogo"') && str_contains($standaloneHtml, 'id="institutionFavicon"') && str_contains($standaloneHtml, 'id="institutionName"') && str_contains($standaloneClient, 'config.institutionLogoUrl') && str_contains($standaloneClient, 'config.institutionFaviconUrl'), 'Standalone terminal receives and renders the authenticated institution name, local logo, and browser favicon without requiring an optional timezone column');
    offline_attendance_assert(str_contains($deviceApi, "'server_time' => date(DATE_ATOM)") && str_contains($deviceApi, "'scanner_settings'") && str_contains($standaloneClient, 'scanDebounceSeconds') && str_contains($standaloneClient, 'scanResultPopupSeconds') && str_contains($standaloneClient, 'stripLeadingZeros'), 'Standalone bootstrap supplies server time and applies the configured reader debounce, popup duration, and normalization rules');
    offline_attendance_assert(str_contains($standaloneClient, 'playFeedback') && str_contains($standaloneClient, 'soundTone') && str_contains($standaloneClient, 'not found in the cached roster'), 'Standalone scanner honors configured audio feedback and distinguishes unidentified cached-roster scans');
    offline_attendance_assert(str_contains($standaloneClient, 'terminalOnline = Boolean(detail.online)') && !str_contains($standaloneClient, "state: 'VERIFYING ATTENDANCE'") && str_contains($standaloneClient, "state: queued.localAction === 'checkout'") && str_contains($standaloneClient, 'queued.localMessage'), 'Every scan immediately confirms its durable local check-in or checkout before network synchronization completes');
    offline_attendance_assert(str_contains($client, 'recentRollScans') && str_contains($client, 'context.scanDebounceSeconds') && str_contains($standaloneClient, 'queued.duplicate') && str_contains($scannerClient, 'queued.duplicate'), 'Shared offline storage blocks interleaved repeat cards during the configured debounce window in both scanner interfaces');
    offline_attendance_assert(str_contains($standaloneClient, 'refreshDeviceRegistration') && str_contains($standaloneClient, '12 * 60 * 60 * 1000') && str_contains($client, 'refreshStatus: publishStatus'), 'A continuously running terminal refreshes registration, rotating credentials and settings without a restart');
    offline_attendance_assert(str_contains($standaloneHtml, 'id="viewStudentsCard"') && str_contains($standaloneHtml, 'id="totalStudentCount"') && str_contains($client, 'getRosterStudents') && str_contains($standaloneClient, "showRecords('students')") && str_contains($standaloneClient, 'kiosk_offline.js?v=59'), 'The standalone terminal displays a clickable cached-roster total and opens student attendance details with the matching engine version');
    offline_attendance_assert(str_contains($standaloneHtml, 'id="startupState"') && str_contains($standaloneClient, 'bootstrapDevice(config.deviceToken, 4000)') && str_contains($standaloneClient, 'controller.abort()') && str_contains($standaloneClient, 'serverReachable: startupServerReachable') && str_contains($client, 'context.serverReachable !== false'), 'A connected network without internet falls back promptly to the cached terminal instead of leaving a blank screen');
    offline_attendance_assert(str_contains($standaloneHtml, 'id="timeScheme"') && str_contains($client, 'attendancePolicy: rosterDate === attendanceDate()') && str_contains($standaloneClient, 'renderTimeScheme') && str_contains($standaloneClient, 'formatSchemeTime(policy.checkout_start)'), 'Standalone terminal displays the resolved daily on-time, late, and checkout scheme from the cached server policy');
    offline_attendance_assert(str_contains($settingsModal, 'Effective for') && str_contains($settingsModal, "resolveAttendanceSchedule(\$settings, \$selected_date)") && str_contains($settingsModal, "\$effectiveTiming['checkout_start']") && str_contains($settingsModal, 'data-settings-tab="#cg-tab-schedule-btn"'), 'Timing settings identify the effective selected-date schedule and link custom-day overrides to their editor');
    offline_attendance_assert(str_contains($settingsModal, 'name="scanner_class_names[]"') && str_contains($settingsModal, 'Attendance Classes') && str_contains($deviceApi, "'attendance_classes'") && str_contains($client, 'rosterMeta?.attendance_classes') && str_contains($client, 'not in the cached roster for'), 'General settings centrally configure and enforce multiple scanner classes online and offline');
    offline_attendance_assert(str_contains($deviceApi, 'DatabaseRateLimiter') && str_contains($deviceApi, "'attendance-kiosk:'") && str_contains($deviceApi, 'retry_after_seconds'), 'Device API applies persistent device-scoped request throttling');
    offline_attendance_assert(str_contains($client, 'device_now: formatCapturedAt(new Date())') && str_contains($standaloneClient, 'clock_warning'), 'Installed app reports its clock and displays actionable drift guidance');
    offline_attendance_assert(str_contains($client, 'navigator.storage?.estimate') && str_contains($client, 'rosterStale') && str_contains($standaloneClient, "wakeLock.request('screen')") && str_contains($standaloneClient, 'restoreScannerFocus'), 'Installed terminal reports stale roster/storage pressure and restores wake lock and scanner focus');
    offline_attendance_assert(str_contains($client, 'navigator.storage?.persisted') && str_contains($client, 'storagePersistenceWarning') && str_contains($client, 'Durable local storage is unavailable') && str_contains($standaloneClient, 'STORAGE NOT PROTECTED'), 'Terminal requests persistent storage, reports eviction risk, and refuses to scan when its durable queue is unavailable');
    offline_attendance_assert(str_contains($client, 'authenticationFailed') && str_contains($standaloneClient, 'AUTHORIZATION REQUIRED') && str_contains($standaloneClient, 'input.disabled'), 'Runtime credential rejection blocks additional scans and exposes an actionable authorization state');
    offline_attendance_assert(str_contains($client, 'await storeRoster(data);' . "\n" . '            await publishStatus();') && str_contains($client, 'await storeRoster(data);' . "\n" . '        await publishStatus();'), 'A successful roster refresh immediately clears stale-roster health in the terminal UI');
    offline_attendance_assert(!str_contains($client, 'classifyExpiredPending') && str_contains($client, 'purgeOldScanHistory') && str_contains($client, "['processed', 'review']"), 'Current-day review receipts are preserved while old resolved history is cleaned without touching pending scans');
    offline_attendance_assert(!str_contains($deviceApi, "getAbsoluteAppBaseUrl('student_management/offline-attendance/')") && str_contains($deviceApi, "getAppBaseUrl() . 'student_management/offline-attendance/'"), 'Offline app links stay on the current ScholarAIMS installation');
    offline_attendance_assert(str_contains($apacheConfig, 'attendance_kiosk_api\\.php') && str_contains($deviceApi, 'HTTP_X_KIOSK_TOKEN') && str_contains($standaloneClient, 'X-Kiosk-Token') && str_contains($client, 'X-Kiosk-Token'), 'Kiosk authentication survives Apache and LiteSpeed bearer-header stripping');
    offline_attendance_assert(!str_contains($scannerPanel, 'offlineAttendanceStatus') && str_contains($settingsModal, 'offlineAttendanceStatus') && str_contains($settingsModal, 'offlineDeviceName'), 'Offline controls stay inside Hardware & API instead of the scanner target');
    offline_attendance_assert(str_contains($settingsModal, 'data-global-attendance-action="offline-status"') && !str_contains($scannerClient, 'needsReview') && str_contains($standaloneClient, "showRecords('review')") && str_contains($standaloneClient, "showRecords('processed')"), 'Standalone terminal exposes current-day review and processed receipts without changing the authenticated scanner interface');
    offline_attendance_assert(str_contains($settingsModal, 'offlineDeviceRegistry') && str_contains($scannerClient, 'list_offline_devices') && str_contains($scannerClient, 'revoke_offline_device'), 'Hardware settings expose device health and revocation controls');
    offline_attendance_assert(str_contains($settingsModal, 'name="scan_result_popup_seconds"') && str_contains($settingsModal, 'min="1" max="30"') && str_contains($schema, '`scan_result_popup_seconds` int(11) NOT NULL DEFAULT 3') && str_contains($scannerClient, 'popupSeconds * 1000') && str_contains($standaloneClient, "--scan-result-duration") && str_contains($standaloneClient, 'scanResultDurationMs'), 'Administrators can configure a 1-to-30-second result popup duration for both scanner interfaces');
    offline_attendance_assert(str_contains($scannerClient, 'Rejected (24h)') && str_contains($scannerClient, 'last_error_code') && str_contains($scannerClient, 'rejected_event_count'), 'Device health explains recent rejections and the last synchronization error instead of showing a generic warning');
    offline_attendance_assert(str_contains($settingsModal, 'data-global-attendance-action="toggle-offline-devices"') && str_contains($settingsModal, 'aria-expanded="false">Show devices') && str_contains($scannerClient, 'toggleOfflineDevices') && str_contains($scannerClient, ".filter(device => device.status === 'active')") && !str_contains($scannerClient, "\n    loadOfflineDevices();\n\n})();"), 'Attendance device cards stay hidden until explicitly requested and revoked devices remain excluded');
    offline_attendance_assert(str_contains($standaloneHtml, 'Scan a card or type a roll number and press Enter') && str_contains($settingsModal, '<summary class="cg-setting-label">Unattended Windows Startup</summary>') && str_contains($settingsModal, 'dedicated Windows account'), 'UI states the reader identity contract and keeps startup security guidance collapsed by default');
    offline_attendance_assert(str_contains($standaloneHtml, 'id="terminalClock"') && str_contains($standaloneHtml, 'id="scanForm"') && str_contains($standaloneHtml, 'id="queueSummary"') && str_contains($standaloneHtml, 'id="reviewCount"') && str_contains($standaloneClient, 'setDeviceHealth') && str_contains($standaloneClient, "scanForm.addEventListener('submit'") && !str_contains($standaloneClient, 'confirmDismiss'), 'Standalone scanner exposes terminal health, institutional time, pending work, review items, and processed marks');
    offline_attendance_assert(!str_contains($scannerClient, 'appLink.href = device.appUrl') && str_contains($scannerClient, 'if (appLink) appLink.hidden = false;'), 'Open App keeps the current installation-relative URL instead of a stale cached host');

    $stmt = $conn->prepare('UPDATE attendance_kiosk_devices SET credential_expires_at = DATE_ADD(NOW(), INTERVAL 1 DAY) WHERE id = ? AND institution_id = ?');
    $stmt->bind_param('ii', $deviceId, $institutionId);
    $stmt->execute();
    $stmt->close();
    $rotation = $deviceService->rotateIfDue($institutionId, $deviceId, $deviceToken);
    $rotatedToken = (string)($rotation['device_token'] ?? '');
    offline_attendance_assert(strlen($rotatedToken) === 43 && $deviceService->authenticate($rotatedToken) !== null && $deviceService->authenticate($deviceToken) !== null, 'Credential rotates before expiry with a one-day overlap for an open scanner tab');
    $stmt = $conn->prepare('UPDATE attendance_kiosk_devices SET previous_token_expires_at = DATE_SUB(NOW(), INTERVAL 1 SECOND) WHERE id = ? AND institution_id = ?');
    $stmt->bind_param('ii', $deviceId, $institutionId);
    $stmt->execute();
    $stmt->close();
    offline_attendance_assert($deviceService->authenticate($deviceToken) === null, 'Previous kiosk credential stops authenticating after its overlap expires');
    $deviceToken = $rotatedToken;

    $changedTiming = array_replace($settings, [
        'checkin_start' => '09:00:00', 'late_starts_at' => '09:40:00', 'checkin_end' => '10:00:00',
        'checkout_start' => '13:00:00', 'checkout_end' => '14:00:00',
    ]);
    $saved = $service->saveGlobalAttendanceSettings($changedTiming, $email);
    offline_attendance_assert(!empty($saved['success']), 'New timing is saved with the previous timing archived');
    $oldCapture = date('Y-m-d', strtotime('-1 day')) . ' 00:00:01';
    $replay = $service->syncOfflineKioskScans([[
        'event_id' => 'a7777777-7777-4777-8777-777777777777', 'roll_no' => $roll, 'captured_at' => $oldCapture,
    ]], $service->getGlobalAttendanceSettings(), 'super_admin', $email, $deviceId);
    offline_attendance_assert(($replay['results'][0]['log']['status'] ?? '') === 'late',
        'A queued scan uses the previous timing rules after the administrator changes them');

    $today = date('Y-m-d');
    $stmt = $conn->prepare('INSERT INTO holidays (institution_id, holiday_date) VALUES (?, ?)');
    $stmt->bind_param('is', $institutionId, $today);
    $stmt->execute();
    $stmt->close();
    $holidayRoster = $service->getOfflineKioskRoster($today);
    $holidayScan = $service->processKioskScan($roll, $today, $changedTiming, 'super_admin', $email);
    offline_attendance_assert(empty($holidayRoster['attendance_policy']['working_day'])
        && str_contains($holidayScan['message'] ?? '', 'holiday'), 'Gate scans and offline policy both honor institution holidays');

    $stmt = $conn->prepare('UPDATE academic_sessions SET is_active = 0 WHERE id = ? AND institution_id = ?');
    $stmt->bind_param('ii', $sessionId, $institutionId);
    $stmt->execute();
    $stmt->close();
    $nextSessionName = "DEV_TEST_OFFLINE_NEXT_SESSION_{$suffix}";
    $stmt = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
    $stmt->bind_param('iss', $institutionId, $nextSessionName, $nextSessionName);
    $stmt->execute();
    $nextSessionId = (int)$conn->insert_id;
    $stmt->close();
    $reboundDevice = $deviceService->authenticate($deviceToken);
    offline_attendance_assert((int)($reboundDevice['session_id'] ?? 0) === $nextSessionId, 'Reusable kiosk follows the institution active session without re-pairing');
    $stmt = $conn->prepare("SELECT COUNT(*) AS total FROM audit_events WHERE institution_id = ? AND action_code IN ('ATTENDANCE_KIOSK_CREDENTIAL_ROTATED', 'ATTENDANCE_KIOSK_SESSION_REBOUND')");
    $stmt->bind_param('i', $institutionId);
    $stmt->execute();
    $lifecycleAuditCount = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
    $stmt->close();
    offline_attendance_assert($lifecycleAuditCount === 2, 'Credential rotation and automatic session rollover create canonical audit events');

    $revoked = $deviceService->revoke($institutionId, $deviceId, $userId);
    offline_attendance_assert(!empty($revoked['success']) && $deviceService->authenticate($deviceToken) === null, 'Revoked kiosk token can no longer authenticate');

    echo "Offline attendance sync test completed.\n";
} finally {
    if ($institutionId > 0) {
        $stmt = $conn->prepare('DELETE FROM holidays WHERE institution_id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
        $stmt = $conn->prepare('DELETE FROM global_attendance WHERE institution_id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
        $stmt = $conn->prepare('DELETE FROM audit_events WHERE institution_id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
        $stmt = $conn->prepare('DELETE FROM admin_logs WHERE institution_id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
    if ($studentId > 0 || $otherStudentId > 0) {
        $stmt = $conn->prepare('DELETE FROM students WHERE id IN (?, ?)');
        $stmt->bind_param('ii', $studentId, $otherStudentId);
        $stmt->execute();
        $stmt->close();
    }
    if ($academicClassId > 0) {
        $stmt = $conn->prepare('DELETE FROM academic_classes WHERE id = ?');
        $stmt->bind_param('i', $academicClassId);
        $stmt->execute();
        $stmt->close();
    }
    if ($secondAcademicClassId > 0) {
        $stmt = $conn->prepare('DELETE FROM academic_classes WHERE id = ?');
        $stmt->bind_param('i', $secondAcademicClassId);
        $stmt->execute();
        $stmt->close();
    }
    if ($userId > 0) {
        $stmt = $conn->prepare('DELETE FROM users WHERE id = ?');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $stmt->close();
    }
    if ($sessionId > 0) {
        $stmt = $conn->prepare('DELETE FROM academic_sessions WHERE id IN (?, ?)');
        $stmt->bind_param('ii', $sessionId, $nextSessionId);
        $stmt->execute();
        $stmt->close();
    }
    if ($institutionId > 0 || $otherInstitutionId > 0) {
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id IN (?, ?)');
        $stmt->bind_param('ii', $institutionId, $otherInstitutionId);
        $stmt->execute();
        $stmt->close();
    }
}
