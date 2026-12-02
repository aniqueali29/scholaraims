<?php

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AttendanceService.php';
require_once __DIR__ . '/../includes/AttendanceKioskDeviceService.php';

$installOfflineLedger = require __DIR__ . '/../includes/migrations/list/m312_offline_attendance_event_ledger.php';
$installOfflineLedger($conn);

function offline_attendance_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$institutionId = 0;
$otherInstitutionId = 0;
$sessionId = 0;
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
    $deviceToken = (string)($registered['device_token'] ?? '');
    offline_attendance_assert(!empty($registered['success']) && $deviceId > 0 && strlen($deviceToken) === 43, 'Administrator can provision a reusable kiosk token');
    $authenticatedDevice = $deviceService->authenticate($deviceToken);
    offline_attendance_assert((int)($authenticatedDevice['institution_id'] ?? 0) === $institutionId && (int)($authenticatedDevice['session_id'] ?? 0) === $sessionId, 'Kiosk token resolves only its tenant and academic session');
    $stmt = $conn->prepare('SELECT token_hash FROM attendance_kiosk_devices WHERE id = ? AND institution_id = ?');
    $stmt->bind_param('ii', $deviceId, $institutionId);
    $stmt->execute();
    $storedToken = (string)($stmt->get_result()->fetch_assoc()['token_hash'] ?? '');
    $stmt->close();
    offline_attendance_assert($storedToken === hash('sha256', $deviceToken) && $storedToken !== $deviceToken, 'Kiosk token is stored only as a SHA-256 hash');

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

    sleep(1);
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

    sleep(1);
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
    offline_attendance_assert(str_contains($client, "indexedDB.open(dbName, 1)") && str_contains($client, "createObjectStore('scans'"), 'Client uses a durable IndexedDB scan queue');
    offline_attendance_assert(str_contains($client, "window.addEventListener('online'") && str_contains($client, 'syncPending()'), 'Client automatically retries when connectivity returns');
    offline_attendance_assert(str_contains($client, 'serverReachable = false') && str_contains($client, "return { success: false, offline: true }"), 'Network fetch failures remain queued and display as offline');
    offline_attendance_assert(str_contains($client, 'getFailedScans') && str_contains($client, 'dismissFailed') && str_contains($standaloneClient, 'dismissEvent') && str_contains($standaloneHtml, 'failedScanList'), 'Rejected scans expose their reason and can be dismissed after review');
    offline_attendance_assert(!str_contains($client, 'retryFailed'), 'Permanent server rejections cannot be placed back into the automatic sync queue');
    offline_attendance_assert(str_contains($standaloneClient, "registration.update()") && str_contains($standaloneClient, "controllerchange"), 'Installed app activates deployed service-worker updates automatically');
    offline_attendance_assert(str_contains($client, 'context.dynamicDate') && str_contains($client, 'saOfflineAttendanceRefreshTimer'), 'Reusable kiosk rolls dates and refreshes its roster without a page restart');
    offline_attendance_assert(!str_contains($client, 'parent_phone') && !str_contains($client, 'email'), 'Offline client does not request or persist student contact fields');
    $deviceApi = file_get_contents(__DIR__ . '/../student_management/attendance_kiosk_api.php') ?: '';
    $apacheConfig = file_get_contents(__DIR__ . '/../.htaccess') ?: '';
    $scannerPanel = file_get_contents(__DIR__ . '/../student_management/views/attendance/kiosk/scanner_panel.php') ?: '';
    $settingsModal = file_get_contents(__DIR__ . '/../student_management/views/attendance/kiosk/settings_modal.php') ?: '';
    offline_attendance_assert(str_contains($standaloneClient, 'bootstrapDevice') && str_contains($standaloneClient, 'setupForm'), 'Independent app supports first-time setup without copying the main project');
    offline_attendance_assert(str_contains($deviceApi, "\$action === 'bootstrap'") && str_contains($deviceApi, 'device_name'), 'Device API exposes a token-authenticated bootstrap handshake');
    offline_attendance_assert(!str_contains($deviceApi, "getAbsoluteAppBaseUrl('student_management/offline-attendance/')") && str_contains($deviceApi, "getAppBaseUrl() . 'student_management/offline-attendance/'"), 'Offline app links stay on the current ScholarAIMS installation');
    offline_attendance_assert(str_contains($apacheConfig, 'attendance_kiosk_api\\.php') && str_contains($deviceApi, 'HTTP_X_KIOSK_TOKEN') && str_contains($standaloneClient, 'X-Kiosk-Token') && str_contains($client, 'X-Kiosk-Token'), 'Kiosk authentication survives Apache and LiteSpeed bearer-header stripping');
    offline_attendance_assert(!str_contains($scannerPanel, 'offlineAttendanceStatus') && str_contains($settingsModal, 'offlineAttendanceStatus') && str_contains($settingsModal, 'offlineDeviceName'), 'Offline controls stay inside Hardware & API instead of the scanner target');
    offline_attendance_assert(!str_contains($scannerClient, 'appLink.href = device.appUrl') && str_contains($scannerClient, 'if (appLink) appLink.hidden = false;'), 'Open App keeps the current installation-relative URL instead of a stale cached host');

    $revoked = $deviceService->revoke($institutionId, $deviceId, $userId);
    offline_attendance_assert(!empty($revoked['success']) && $deviceService->authenticate($deviceToken) === null, 'Revoked kiosk token can no longer authenticate');

    echo "Offline attendance sync test completed.\n";
} finally {
    if ($institutionId > 0) {
        $stmt = $conn->prepare('DELETE FROM global_attendance WHERE institution_id = ?');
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
        $stmt = $conn->prepare('DELETE FROM academic_sessions WHERE id = ?');
        $stmt->bind_param('i', $sessionId);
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
