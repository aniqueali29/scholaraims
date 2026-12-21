<?php
/**
 * Global Attendance Controller - ScholarAIMS Architecture (Step 48 Refactored)
 * 
 * High-speed physical RFID, Barcode & Camera Scanner Kiosk Subsystem
 * Thin Orchestration Controller delegating presentation shell to views/attendance/kiosk/kiosk_layout.php
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/AttendanceService.php');
require_once('../includes/AttendanceKioskDeviceService.php');
require_once('../includes/url_helpers.php');
require_once('../includes/sms_helper.php');
require_once('../includes/SecurityHelper.php');
require_once('../includes/security.php');

// 1. Require Authentication. AJAX callers must never receive an HTML login page.
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);
requireLogin(
    $_SERVER['REQUEST_URI'] ?? null,
    $isAjax,
    ['success' => false, 'code' => 'session_expired', 'message' => 'Your session has expired. Sign in again.']
);

// 2. Require Approved Institution
$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = (int)$institution['id'];
$active_session_id = (int)($institution['active_session_id'] ?? -1);
$user_id = (int)($_SESSION['user_id'] ?? 0);

// 3. Permission Check
// The records page shares this endpoint only for its two history requests.
$historyRequest = $_SERVER['REQUEST_METHOD'] === 'POST'
    && in_array($_POST['action'] ?? '', ['get_global_attendance_history', 'get_global_attendance_details'], true);
$canScanAttendance = checkPermission('attendance_scanning');
$canViewScanRecords = checkPermission('attendance_scan_records');
if ($historyRequest ? !$canViewScanRecords : !$canScanAttendance) {
    http_response_code(403);
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    } else {
        header("Location: index.php?error=unauthorized");
    }
    exit;
}
$canConfigureAttendance = checkPermission('attendance');
if (!hasInstitutionWideScannerScope()) {
    http_response_code(403);
    if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['success' => false, 'message' => 'Gate scanner access requires institution-wide gate scanner scope.']); }
    else echo 'Gate scanner access requires institution-wide gate scanner scope.';
    exit;
}

// 4. CSRF Token Initialization
generateCSRFToken();
$csrf_token = $_SESSION['csrf_token'];

// 5. Initialize Service Layer
$attendanceService = new AttendanceService($conn, $institution_id, $active_session_id, $user_id, (string)($_SESSION['role'] ?? ''), scannerScope: true);
$settings = $attendanceService->getGlobalAttendanceSettings();

// Pro Addon Safety Check & WhatsApp Mode Enforcement
if ($settings && in_array($settings['messaging_service'] ?? '', ['smsgate_cloud', 'smsgate_local']) && empty($institution['has_pro_sms_addon'])) {
    $settings['messaging_service'] = 'twilio';
}
if ($settings && ($settings['messaging_mode'] ?? 'sms') === 'whatsapp') {
    $settings['messaging_service'] = 'twilio';
}

// Date Handling
$selected_date = $_REQUEST['date'] ?? date('Y-m-d');
$d_val = is_string($selected_date) ? DateTime::createFromFormat('Y-m-d', $selected_date) : false;
if (!$d_val || $d_val->format('Y-m-d') !== $selected_date) {
    $selected_date = date('Y-m-d');
}

// ── 6. AJAX Action Switch ───────────────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // 6.1 Process RFID / Barcode Scan
    if ($action === 'process_scan') {
        header('Content-Type: application/json');
        if (!$canScanAttendance) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You do not have permission to scan attendance.']);
            exit;
        }
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            echo json_encode(['success' => false, 'message' => 'Security token invalid']);
            exit;
        }

        $roll_no = trim($_POST['roll_no'] ?? '');
        $user_role = $_SESSION['role'] ?? '';
        $res = $attendanceService->processKioskScan($roll_no, $selected_date, $settings, $user_role, (string)($_SESSION['email'] ?? ''));
        echo json_encode($res);
        exit;
    }

    // 6.1a Refresh the minimal roster snapshot used by an offline gate device.
    if ($action === 'offline_roster') {
        header('Content-Type: application/json');
        if (!$canScanAttendance) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You do not have permission to scan attendance.']);
            exit;
        }
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Security token invalid']);
            exit;
        }
        try {
            echo json_encode($attendanceService->getOfflineKioskRoster($selected_date));
        } catch (Throwable $e) {
            error_log('Offline attendance roster failed: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'The offline roster could not be prepared.']);
        }
        exit;
    }

    // 6.1b Synchronize durable offline events through the normal captured-time gate lifecycle.
    if ($action === 'sync_offline_scans') {
        header('Content-Type: application/json');
        if (!$canScanAttendance) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You do not have permission to scan attendance.']);
            exit;
        }
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Security token invalid']);
            exit;
        }
        $events = json_decode((string)($_POST['events'] ?? ''), true);
        if (!is_array($events)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Offline scan payload is invalid.']);
            exit;
        }
        $res = $attendanceService->syncOfflineKioskScans(
            $events,
            $settings,
            (string)($_SESSION['role'] ?? ''),
            (string)($_SESSION['email'] ?? '')
        );
        echo json_encode($res);
        exit;
    }

    // 6.1c Provision this browser as a reusable standalone offline kiosk.
    if ($action === 'register_offline_device') {
        header('Content-Type: application/json');
        if (!$canConfigureAttendance) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Attendance configuration permission is required to register a kiosk device.']);
            exit;
        }
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Security token invalid']);
            exit;
        }
        $device = (new AttendanceKioskDeviceService($conn))->register(
            $institution_id,
            $active_session_id,
            $user_id,
            (string)($_POST['device_name'] ?? 'Attendance Kiosk')
        );
        if (!empty($device['success'])) {
            $device['api_url'] = getAppBaseUrl() . 'student_management/attendance_kiosk_api.php';
            $device['app_url'] = getAppBaseUrl() . 'student_management/offline-attendance/';
            $device['institution_id'] = $institution_id;
            $device['session_id'] = $active_session_id;
            $device['time_zone'] = (string)($institution['timezone'] ?? date_default_timezone_get());
        }
        echo json_encode($device);
        exit;
    }

    if ($action === 'list_offline_devices' || $action === 'revoke_offline_device') {
        header('Content-Type: application/json');
        if (!$canConfigureAttendance) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Attendance configuration permission is required.']);
            exit;
        }
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Security token invalid']);
            exit;
        }
        $deviceService = new AttendanceKioskDeviceService($conn);
        if ($action === 'list_offline_devices') {
            echo json_encode(['success' => true, 'devices' => $deviceService->listForInstitution($institution_id)]);
        } else {
            echo json_encode($deviceService->revoke($institution_id, (int)($_POST['device_id'] ?? 0), $user_id));
        }
        exit;
    }

    // 6.2 Save System Configuration Settings
    if ($action === 'save_settings') {
        header('Content-Type: application/json');
        if (!$canConfigureAttendance) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You do not have permission to change attendance settings.']);
            exit;
        }
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            echo json_encode(['success' => false, 'message' => 'Security token invalid']);
            exit;
        }

        try {
            $res = $attendanceService->saveGlobalAttendanceSettings($_POST, $_SESSION['email'] ?? '');
        } catch (Throwable $e) {
            error_log('Attendance settings save failed: ' . $e->getMessage());
            http_response_code(500);
            $res = ['success' => false, 'message' => 'Attendance settings could not be saved. No changes were applied.'];
        }
        if ($isAjax) {
            echo json_encode($res);
        } else {
            if ($res['success']) $_SESSION['flash_success'] = $res['message'];
            header('Location: global_attendance.php?date=' . urlencode($selected_date));
        }
        exit;
    }

    // 6.3 Delete Attendance Log
    if ($action === 'delete_log') {
        header('Content-Type: application/json');
        if (!$canConfigureAttendance) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You do not have permission to manage attendance records.']);
            exit;
        }
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            echo json_encode(['success' => false, 'message' => 'Security token invalid']);
            exit;
        }

        $log_id = intval($_POST['log_id'] ?? 0);
        $res = $attendanceService->deleteAttendanceLog($log_id, $_SESSION['email'] ?? '');
        echo json_encode($res);
        exit;
    }

    // 6.4 Search Students for Manual Entry
    if ($action === 'search_students') {
        header('Content-Type: text/html; charset=UTF-8');
        if (!$canScanAttendance) {
            http_response_code(403);
            echo "<li class='list-group-item text-danger small py-3'>You do not have permission to scan attendance.</li>";
            exit;
        }
        $csrf_header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (empty($csrf_header) || !hash_equals($_SESSION['csrf_token'], $csrf_header)) {
            header('HTTP/1.1 403 Forbidden');
            echo "<li class='list-group-item text-danger small py-3'>Security validation failed (CSRF).</li>";
            exit;
        }

        $query = $_POST['query'] ?? '';
        $students = $attendanceService->searchStudentsForKiosk($query);

        if (empty($students)) {
            echo "<li class='list-group-item text-muted small py-3'>No students found.</li>";
        } else {
            foreach ($students as $s) {
                $class = htmlspecialchars($s['class_name'] . ($s['section'] ? " - " . $s['section'] : ''));
                $status = $s['status'];
                $is_active = ($status === 'active');
                $safe_roll = htmlspecialchars($s['roll_no'], ENT_QUOTES, 'UTF-8');
                $btn_attr = $is_active ? "class='btn btn-sm btn-primary py-0 px-2 js-btn-process-scan' data-roll='{$safe_roll}'" : "class='btn btn-sm btn-secondary py-0 px-2' disabled";
                $btn_label = $is_active ? "<i class='fas fa-check'></i> Mark" : ucfirst($status);
                
                echo "<li class='list-group-item d-flex justify-content-between align-items-center py-2'>
                    <div>
                        <div class='fw-bold' style='font-size:0.85rem;'>" . htmlspecialchars($s['name']) . "</div>
                        <div class='text-muted' style='font-size:0.75rem;'>" . htmlspecialchars($s['roll_no']) . " | $class</div>
                    </div>
                    <button {$btn_attr}>{$btn_label}</button>
                </li>";
            }
        }
        exit;
    }

    if (in_array($action, ['preview_bulk_checkout', 'bulk_checkout'], true)) {
        header('Content-Type: application/json');
        $token = $_POST['csrf_token'] ?? null;
        if (!$canConfigureAttendance || !is_string($token) || !hash_equals($csrf_token, $token)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Bulk checkout is not authorized.']);
            exit;
        }
        foreach (['date', 'time', 'reason', 'fingerprint'] as $field) {
            if (isset($_POST[$field]) && !is_string($_POST[$field])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Invalid bulk checkout input.']);
                exit;
            }
        }
        $targetDate = $_POST['date'] ?? '';
        $result = $action === 'preview_bulk_checkout'
            ? $attendanceService->previewBulkCheckout($targetDate)
            : $attendanceService->bulkCheckout($targetDate, $_POST['time'] ?? '', $_POST['reason'] ?? '', $_POST['fingerprint'] ?? '');
        echo json_encode($result);
        exit;
    }

    // 6.5 Send Absence Alerts (Bulk Absent Marking)
    if ($action === 'send_absence_alerts') {
        header('Content-Type: application/json');
        if (!$canConfigureAttendance) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You do not have permission to run absence automation.']);
            exit;
        }
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            echo json_encode(['success' => false, 'message' => 'Security token invalid']);
            exit;
        }

        $target_date = $_POST['date'] ?? date('Y-m-d');
        $res = $attendanceService->bulkMarkAbsentsForDate($target_date, $_SESSION['email'] ?? '', $settings);
        echo json_encode($res);
        exit;
    }

    // 6.6 Fetch Historical Gate Scanner History
    if (in_array($action, ['get_global_attendance_history', 'get_global_attendance_details'], true) && !$canViewScanRecords) {
        http_response_code(403);
        exit(json_encode(['success' => false, 'message' => 'Scan records permission required.']));
    }
    if ($action === 'get_global_attendance_history') {
        header('Content-Type: application/json');
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            echo json_encode(['success' => false, 'message' => 'Security token invalid']);
            exit;
        }

        $filters = [
            'search' => trim($_POST['search'] ?? ''),
            'sort' => $_POST['sort'] ?? 'date',
            'direction' => $_POST['direction'] ?? 'desc',
            'start_date' => $_POST['start_date'] ?? date('Y-m-d', strtotime('-30 days')),
            'end_date' => $_POST['end_date'] ?? date('Y-m-d'),
            'class_name' => trim($_POST['class_name'] ?? ''),
            'section' => trim($_POST['section'] ?? ''),
            'status' => trim($_POST['status'] ?? ''),
            'technology_id' => intval($_POST['technology_id'] ?? 0),
            'student_id' => intval($_POST['student_id'] ?? 0),
            'page' => intval($_POST['page'] ?? 1),
            'limit' => intval($_POST['limit'] ?? 50)
        ];

        try {
            $res = $attendanceService->getGlobalAttendanceHistory($filters);
        } catch (DomainException $e) {
            echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
            exit;
        }
        echo json_encode(['success' => true, 'history' => $res['history'], 'stats' => $res['stats'], 'pagination' => $res['pagination']]);
        exit;
    }

    // 6.7 Fetch Historical Gate Scanner Details for Specific Date & Class
    if ($action === 'get_global_attendance_details') {
        header('Content-Type: application/json');
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            echo json_encode(['success' => false, 'message' => 'Security token invalid']);
            exit;
        }

        $date = $_POST['date'] ?? date('Y-m-d');
        $class_name = trim($_POST['class_name'] ?? '');
        $section = trim($_POST['section'] ?? '');

        $res = $attendanceService->getGlobalAttendanceDetails($date, $class_name, $section, (int)($_POST['technology_id'] ?? 0), (int)($_POST['student_id'] ?? 0));
        echo json_encode([
            'success'  => true,
            'students' => $res['students'] ?? $res,
            'summary'  => $res['summary'] ?? []
        ]);
        exit;
    }
}

// ── 7. GET API Endpoints ───────────────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action'])) {
    $action = $_GET['action'];

    // 7.1 Fetch Live Gate Scan Logs
    if ($action === 'fetch_logs') {
        header('Content-Type: application/json');
        $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (empty($csrf) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
            echo json_encode(['success' => false, 'message' => 'Security token invalid']);
            exit;
        }

        $target_date = $_GET['date'] ?? date('Y-m-d');
        $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
        $search = trim($_GET['q'] ?? '');
        $limit = 100;

        $logsData = $attendanceService->fetchScanLogs($target_date, $page, $limit, $search);
        echo json_encode($logsData);
        exit;
    }

    // 7.2 Fetch Current Statistics Chips
    if ($action === 'fetch_stats') {
        header('Content-Type: application/json');
        $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (empty($csrf) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
            echo json_encode(['success' => false, 'message' => 'Security token invalid']);
            exit;
        }

        $target_date = $_GET['date'] ?? date('Y-m-d');
        $stats = $attendanceService->getKioskDashboardStats($target_date, $settings);
        echo json_encode($stats);
        exit;
    }
}

// ── 8. Render Kiosk Presentation Layout ──────────────────────────────────
$initial_stats = $attendanceService->getKioskDashboardStats($selected_date, $settings);
$classes = $attendanceService->getClasses();
require __DIR__ . '/views/attendance/kiosk/kiosk_layout.php';
