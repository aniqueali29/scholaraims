<?php

require_once __DIR__ . '/../includes/security_headers.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AttendanceKioskDeviceService.php';
require_once __DIR__ . '/../includes/AttendanceService.php';
require_once __DIR__ . '/../includes/url_helpers.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'POST is required.']);
    exit;
}

$authorization = trim((string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
if ($authorization === '' && !empty($_SERVER['HTTP_X_KIOSK_TOKEN'])) {
    $authorization = 'Bearer ' . trim((string)$_SERVER['HTTP_X_KIOSK_TOKEN']);
}
if (!preg_match('/^Bearer\s+([A-Za-z0-9_-]{43})$/', $authorization, $matches)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Kiosk device authentication is required.']);
    exit;
}

$device = (new AttendanceKioskDeviceService($conn))->authenticate($matches[1]);
if (!$device || (int)$device['institution_id'] <= 0 || (int)$device['session_id'] <= 0) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'This kiosk device is invalid or has been revoked.']);
    exit;
}

$payload = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($payload)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'A valid JSON request is required.']);
    exit;
}

$service = new AttendanceService(
    $conn,
    (int)$device['institution_id'],
    (int)$device['session_id'],
    0,
    '',
    'attendance_kiosk_device'
);
$action = (string)($payload['action'] ?? '');

try {
    if ($action === 'bootstrap') {
        echo json_encode([
            'success' => true,
            'institution_id' => (int)$device['institution_id'],
            'session_id' => (int)$device['session_id'],
            'device_id' => (int)$device['id'],
            'device_name' => (string)$device['device_name'],
            'api_url' => getAbsoluteAppBaseUrl('student_management/attendance_kiosk_api.php'),
            'app_url' => getAbsoluteAppBaseUrl('student_management/offline-attendance/'),
            'time_zone' => date_default_timezone_get(),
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
        $settings = $service->getGlobalAttendanceSettings();
        echo json_encode($service->syncOfflineKioskScans(
            $events,
            $settings,
            '',
            '',
            (int)$device['id']
        ));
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
