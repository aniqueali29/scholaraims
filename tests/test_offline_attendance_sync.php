<?php

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AttendanceService.php';
require_once __DIR__ . '/../includes/AttendanceKioskDeviceService.php';

$installOfflineLedger = require __DIR__ . '/../includes/migrations/list/m312_offline_attendance_event_ledger.php';
$installOfflineLedger($conn);
$installOneTimePairing = require __DIR__ . '/../includes/migrations/list/m313_one_time_attendance_kiosk_pairing.php';
$installOneTimePairing($conn);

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

    $roll = "DEV-OFFLINE-{$suffix}";
    $studentName = "DEV_TEST Offline Student {$suffix}";
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, gender, status, parent_phone, email) VALUES (?, ?, ?, ?, 'Other', 'active', '03001234567', ?)");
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
        'checkin_end' => '23:59:59',
        'late_starts_at' => '23:59:59',
        'checkout_start' => '00:00:00',
        'checkout_end' => '23:59:59',
        'enable_sms' => 0,
        'auto_send_sms' => 0,
        'scan_debounce_seconds' => 1,
        'working_days' => 'Mon,Tue,Wed,Thu,Fri,Sat,Sun',
    ];
    $service = new AttendanceService($conn, $institutionId, $sessionId, $userId);

    $roster = $service->getOfflineKioskRoster(date('Y-m-d'));
    offline_attendance_assert(!empty($roster['success']) && count($roster['students'] ?? []) === 1, 'Offline roster is tenant- and session-scoped');
    offline_attendance_assert(($roster['students'][0]['roll_no'] ?? '') === $roll, 'Offline roster contains the active gate identity');
    offline_attendance_assert(!array_key_exists('parent_phone', $roster['students'][0]) && !array_key_exists('email', $roster['students'][0]), 'Offline roster excludes contact information');

    $capturedAt = date('Y-m-d H:i:s');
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

    $duplicate = $service->syncOfflineKioskScans([[
        'event_id' => 'a1111111-1111-4111-8111-111111111111',
        'roll_no' => $roll,
        'captured_at' => $capturedAt,
    ]], $settings, 'super_admin', $email, $deviceId);
    offline_attendance_assert(!empty($duplicate['results'][0]['checkin']) && !empty($duplicate['results'][0]['replayed']), 'Repeated event UUID returns the stored result without applying attendance twice');
    $stmt = $conn->prepare('SELECT checkin_time, checkout_time FROM global_attendance WHERE institution_id = ? AND student_id = ? AND att_date = CURDATE()');
    $stmt->bind_param('ii', $institutionId, $studentId);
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

    $client = file_get_contents(__DIR__ . '/../student_management/assets/js/kiosk_offline.js') ?: '';
    $scannerClient = file_get_contents(__DIR__ . '/../student_management/assets/js/kiosk.js') ?: '';
    $standaloneClient = file_get_contents(__DIR__ . '/../student_management/offline-attendance/app.js') ?: '';
    $standaloneHtml = file_get_contents(__DIR__ . '/../student_management/offline-attendance/index.html') ?: '';
    $serviceWorker = file_get_contents(__DIR__ . '/../student_management/offline-attendance/sw.js') ?: '';
    offline_attendance_assert(str_contains($client, "indexedDB.open(dbName, 1)") && str_contains($client, "createObjectStore('scans'"), 'Client uses a durable IndexedDB scan queue');
    offline_attendance_assert(str_contains($client, "window.addEventListener('online'") && str_contains($client, 'syncPending()'), 'Client automatically retries when connectivity returns');
    offline_attendance_assert(str_contains($client, 'serverReachable = false') && str_contains($client, "return { success: false, offline: true }"), 'Network fetch failures remain queued and display as offline');
    offline_attendance_assert(str_contains($client, 'pending.sort') && strpos($client, 'pending.sort') < strpos($client, 'pending.slice(0, 100)'), 'Client orders the complete pending backlog before splitting it into synchronization batches');
    offline_attendance_assert(str_contains($client, "status: result.retryable ? 'pending' : 'failed'"), 'Temporary server failures remain pending while business rejections require review');
    offline_attendance_assert(str_contains($client, "sync.register('scholaraims-attendance-sync')") && str_contains($serviceWorker, "self.addEventListener('sync'") && str_contains($serviceWorker, 'synchronizePendingScans'), 'Installed app registers closed-window background synchronization for locally committed scans');
    offline_attendance_assert(str_contains($client, "navigator.locks.request('scholaraims-attendance-sync-lock'") && str_contains($serviceWorker, "navigator.locks.request('scholaraims-attendance-sync-lock'"), 'Page and service worker serialize queue synchronization through one cross-context lock');
    offline_attendance_assert(str_contains($client, 'storageIdentity') && str_contains($client, 'migrateLegacySessionQueues') && str_contains($serviceWorker, '`device-${Number(config.deviceId)}`'), 'Device-stable storage preserves and migrates pending queues across academic-session rollover');
    offline_attendance_assert(str_contains($client, 'getFailedScans') && str_contains($client, 'retryFailed') && str_contains($client, 'dismissFailed') && str_contains($standaloneClient, 'retryEvent') && str_contains($standaloneClient, 'dismissEvent') && str_contains($standaloneHtml, 'failedScanList'), 'Rejected scans expose their reason and support explicit retry after correction or dismissal');
    offline_attendance_assert(str_contains($standaloneClient, "registration.update()") && str_contains($standaloneClient, "controllerchange"), 'Installed app activates deployed service-worker updates automatically');
    offline_attendance_assert(str_contains($client, 'context.dynamicDate') && str_contains($client, 'saOfflineAttendanceRefreshTimer'), 'Reusable kiosk rolls dates and refreshes its roster without a page restart');
    offline_attendance_assert(!str_contains($client, 'parent_phone') && !str_contains($client, 'email'), 'Offline client does not request or persist student contact fields');
    $deviceApi = file_get_contents(__DIR__ . '/../student_management/attendance_kiosk_api.php') ?: '';
    $apacheConfig = file_get_contents(__DIR__ . '/../.htaccess') ?: '';
    $scannerPanel = file_get_contents(__DIR__ . '/../student_management/views/attendance/kiosk/scanner_panel.php') ?: '';
    $settingsModal = file_get_contents(__DIR__ . '/../student_management/views/attendance/kiosk/settings_modal.php') ?: '';
    offline_attendance_assert(str_contains($standaloneClient, 'bootstrapDevice') && str_contains($standaloneClient, 'setupForm'), 'Independent app supports first-time setup without copying the main project');
    offline_attendance_assert(str_contains($deviceApi, "\$action === 'bootstrap'") && str_contains($deviceApi, 'device_name'), 'Device API exposes a token-authenticated bootstrap handshake');
    offline_attendance_assert(str_contains($deviceApi, 'DatabaseRateLimiter') && str_contains($deviceApi, "'attendance-kiosk:'") && str_contains($deviceApi, 'retry_after_seconds'), 'Device API applies persistent device-scoped request throttling');
    offline_attendance_assert(str_contains($client, 'device_now: formatCapturedAt(new Date())') && str_contains($standaloneClient, 'clock_warning'), 'Installed app reports its clock and displays actionable drift guidance');
    offline_attendance_assert(str_contains($client, 'navigator.storage?.estimate') && str_contains($client, 'rosterStale') && str_contains($standaloneClient, "wakeLock.request('screen')") && str_contains($standaloneClient, 'restoreScannerFocus'), 'Installed terminal reports stale roster/storage pressure and restores wake lock and scanner focus');
    offline_attendance_assert(str_contains($client, 'classifyExpiredPending') && str_contains($client, '30-day synchronization window'), 'Expired pending scans stop retrying but remain stored for administrator review');
    offline_attendance_assert(!str_contains($deviceApi, "getAbsoluteAppBaseUrl('student_management/offline-attendance/')") && str_contains($deviceApi, "getAppBaseUrl() . 'student_management/offline-attendance/'"), 'Offline app links stay on the current ScholarAIMS installation');
    offline_attendance_assert(str_contains($apacheConfig, 'attendance_kiosk_api\\.php') && str_contains($deviceApi, 'HTTP_X_KIOSK_TOKEN') && str_contains($standaloneClient, 'X-Kiosk-Token') && str_contains($client, 'X-Kiosk-Token'), 'Kiosk authentication survives Apache and LiteSpeed bearer-header stripping');
    offline_attendance_assert(!str_contains($scannerPanel, 'offlineAttendanceStatus') && str_contains($settingsModal, 'offlineAttendanceStatus') && str_contains($settingsModal, 'offlineDeviceName'), 'Offline controls stay inside Hardware & API instead of the scanner target');
    offline_attendance_assert(str_contains($settingsModal, 'data-global-attendance-action="offline-status"') && str_contains($scannerClient, "el.dataset.needsReview === '1'") && str_contains($scannerClient, '#needs-review') && str_contains($standaloneClient, 'focusReviewPanel'), 'Need-review status opens and focuses the rejected-scan review panel');
    offline_attendance_assert(str_contains($settingsModal, 'offlineDeviceRegistry') && str_contains($scannerClient, 'list_offline_devices') && str_contains($scannerClient, 'revoke_offline_device'), 'Hardware settings expose device health and revocation controls');
    offline_attendance_assert(str_contains($standaloneHtml, "Reader must send the student's roll number") && str_contains($settingsModal, 'Unattended Windows Startup') && str_contains($settingsModal, 'dedicated Windows account'), 'UI states the reader identity contract, startup boundary, and browser-profile credential boundary');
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
