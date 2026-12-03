<?php

require_once __DIR__ . '/../includes/security_headers.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AttendanceKioskDeviceService.php';
require_once __DIR__ . '/../includes/AttendanceService.php';
require_once __DIR__ . '/../includes/url_helpers.php';
require_once __DIR__ . '/../includes/database_rate_limiter.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'POST is required.']);
    exit;
}

$payload = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($payload)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'A valid JSON request is required.']);
    exit;
}
$action = (string)($payload['action'] ?? '');
$authorization = trim((string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
if ($authorization === '' && !empty($_SERVER['HTTP_X_KIOSK_TOKEN'])) {
    $authorization = 'Bearer ' . trim((string)$_SERVER['HTTP_X_KIOSK_TOKEN']);
}
if (!preg_match('/^Bearer\s+([A-Za-z0-9_-]{43})$/', $authorization, $matches)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Kiosk device authentication is required.']);
    exit;
}

$deviceService = new AttendanceKioskDeviceService($conn);
$device = $deviceService->authenticate($matches[1]);
$issuedDeviceToken = null;
if (!$device && $action === 'bootstrap') {
    $device = $deviceService->exchangeSetupKey($matches[1]);
    $issuedDeviceToken = $device['device_token'] ?? null;
}
if (!$device || (int)$device['institution_id'] <= 0 || (int)$device['session_id'] <= 0) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'This kiosk device is invalid, expired, or has been revoked.']);
    exit;
}
if ($action === 'bootstrap' && $issuedDeviceToken === null) {
    $rotation = $deviceService->rotateIfDue((int)$device['institution_id'], (int)$device['id'], $matches[1]);
    $issuedDeviceToken = $rotation['device_token'] ?? null;
}
$limits = ['bootstrap' => 30, 'roster' => 60, 'sync' => 600];
$rateLimit = (new DatabaseRateLimiter($conn))->check(
    'attendance-kiosk:' . (int)$device['id'],
    'attendance_kiosk_' . ($action !== '' ? $action : 'unknown'),
    $limits[$action] ?? 30,
    60
);
if (empty($rateLimit['allowed'])) {
    $retryAfter = max(1, (int)($rateLimit['reset_in'] ?? 60));
    header('Retry-After: ' . $retryAfter);
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'This attendance device is sending requests too quickly.', 'retry_after_seconds' => $retryAfter]);
    exit;
}
$timeZone = 'Asia/Karachi';
$institutionName = 'ScholarAIMS';
$institutionLogoUrl = '';
$institutionFaviconUrl = '';
$timeZoneStmt = $conn->prepare('SELECT institution_name, logo_small_path, logo_path, favicon_path FROM institutions WHERE id = ? LIMIT 1');
if ($timeZoneStmt) {
    $institutionId = (int)$device['institution_id'];
    $timeZoneStmt->bind_param('i', $institutionId);
    $timeZoneStmt->execute();
    $institution = $timeZoneStmt->get_result()->fetch_assoc() ?: [];
    $timeZoneStmt->close();
    $institutionName = trim((string)($institution['institution_name'] ?? '')) ?: 'ScholarAIMS';
    $resolveLocalBrandAsset = static function (string $path): string {
        $relativePath = ltrim(str_replace('\\', '/', trim($path)), '/');
        if ($relativePath === '' || str_contains($relativePath, '..') || preg_match('#^[a-z][a-z0-9+.-]*:#i', $relativePath)) return '';
        $assetFile = realpath(__DIR__ . '/../' . $relativePath);
        $appRoot = realpath(__DIR__ . '/..');
        return $assetFile !== false && $appRoot !== false && str_starts_with($assetFile, $appRoot . DIRECTORY_SEPARATOR) && is_file($assetFile)
            ? getAppBaseUrl() . $relativePath
            : '';
    };
    foreach (['logo_small_path', 'logo_path'] as $logoField) {
        $institutionLogoUrl = $resolveLocalBrandAsset((string)($institution[$logoField] ?? ''));
        if ($institutionLogoUrl !== '') break;
    }
    $institutionFaviconUrl = $resolveLocalBrandAsset((string)($institution['favicon_path'] ?? ''));
    $timezoneColumn = $conn->query("SHOW COLUMNS FROM institutions LIKE 'timezone'");
    if ($timezoneColumn && $timezoneColumn->num_rows > 0) {
        $timezoneStmt = $conn->prepare('SELECT timezone FROM institutions WHERE id = ? LIMIT 1');
        if ($timezoneStmt) {
            $timezoneStmt->bind_param('i', $institutionId);
            $timezoneStmt->execute();
            $configuredTimeZone = trim((string)($timezoneStmt->get_result()->fetch_assoc()['timezone'] ?? ''));
            $timezoneStmt->close();
            try {
                if ($configuredTimeZone !== '') $timeZone = (new DateTimeZone($configuredTimeZone))->getName();
            } catch (Throwable) {
                $timeZone = 'Asia/Karachi';
            }
        }
    }
}
date_default_timezone_set($timeZone);

$service = new AttendanceService(
    $conn,
    (int)$device['institution_id'],
    (int)$device['session_id'],
    0,
    '',
    'attendance_kiosk_device'
);
$service->syncTimezone($timeZone);
try {
    if ($action === 'bootstrap') {
        $settings = $service->getGlobalAttendanceSettings();
        $soundTone = (string)($settings['sound_tone'] ?? 'crystal_beep');
        if (!in_array($soundTone, ['crystal_beep', 'pleasant_chime', 'voice_alert', 'muted'], true)) {
            $soundTone = 'crystal_beep';
        }
        echo json_encode([
            'success' => true,
            'institution_id' => (int)$device['institution_id'],
            'session_id' => (int)$device['session_id'],
            'device_id' => (int)$device['id'],
            'device_name' => (string)$device['device_name'],
            'institution_name' => $institutionName,
            'institution_logo_url' => $institutionLogoUrl,
            'institution_favicon_url' => $institutionFaviconUrl,
            'api_url' => getAppBaseUrl() . 'student_management/attendance_kiosk_api.php',
            'app_url' => getAppBaseUrl() . 'student_management/offline-attendance/',
            'time_zone' => $timeZone,
            'server_time' => date(DATE_ATOM),
            'scanner_settings' => [
                'scan_debounce_seconds' => max(1, min(10, (int)($settings['scan_debounce_seconds'] ?? 3))),
                'scan_result_popup_seconds' => max(1, min(30, (int)($settings['scan_result_popup_seconds'] ?? 3))),
                'usb_strip_leading_zeros' => !empty($settings['usb_strip_leading_zeros']),
                'sound_tone' => $soundTone,
                'attendance_class' => implode(', ', (array)($settings['scanner_class_names'] ?? [])),
                'attendance_classes' => (array)($settings['scanner_class_names'] ?? []),
            ],
            'device_token' => $issuedDeviceToken,
        ]);
        exit;
    }
    if ($action === 'roster') {
        $date = (string)($payload['date'] ?? date('Y-m-d'));
        echo json_encode($service->getOfflineKioskRoster($date));
        exit;
    }
    if ($action === 'sync') {
        $events = $payload['events'] ?? null;
        if (!is_array($events)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Offline scan events are required.']);
            exit;
        }
        if (count($events) > 100) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'A maximum of 100 offline scans can be synchronized at once.']);
            exit;
        }
        $deviceNow = trim((string)($payload['device_now'] ?? ''));
        $deviceTime = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $deviceNow, new DateTimeZone($timeZone));
        $clockErrors = DateTimeImmutable::getLastErrors();
        $clockInvalid = !$deviceTime
            || ($clockErrors !== false && (($clockErrors['warning_count'] ?? 0) > 0 || ($clockErrors['error_count'] ?? 0) > 0))
            || $deviceTime->format('Y-m-d H:i:s') !== $deviceNow;
        $clockSkew = $clockInvalid ? null : $deviceTime->getTimestamp() - (new DateTimeImmutable('now', new DateTimeZone($timeZone)))->getTimestamp();
        if ($clockInvalid || abs((int)$clockSkew) > 300) {
            $message = $clockInvalid
                ? 'The attendance terminal clock could not be verified. Correct the Windows date and time.'
                : 'The attendance terminal clock differs from the server by more than five minutes. Correct the Windows date and time.';
            $clockResults = array_map(static fn(array $event): array => [
                'event_id' => (string)($event['event_id'] ?? ''),
                'success' => false,
                'retryable' => true,
                'reason_code' => 'clock_drift',
                'message' => $message,
            ], $events);
            $health = $deviceService->recordSyncHealth(
                (int)$device['institution_id'],
                (int)$device['id'],
                $clockResults,
                $deviceNow,
                $timeZone
            );
            $health['clock_warning'] = true;
            echo json_encode(['success' => true, 'results' => $clockResults, 'device_health' => $health]);
            exit;
        }
        $settings = $service->getGlobalAttendanceSettings();
        $syncResult = $service->syncOfflineKioskScans(
            $events,
            $settings,
            '',
            '',
            (int)$device['id']
        );
        $syncResult['device_health'] = $deviceService->recordSyncHealth(
            (int)$device['institution_id'],
            (int)$device['id'],
            is_array($syncResult['results'] ?? null) ? $syncResult['results'] : [],
            $deviceNow,
            $timeZone
        );
        echo json_encode($syncResult);
        exit;
    }
} catch (Throwable $e) {
    error_log('Attendance kiosk device API failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'The kiosk request could not be completed.']);
    exit;
}

http_response_code(404);
echo json_encode(['success' => false, 'message' => 'Unknown kiosk action.']);
