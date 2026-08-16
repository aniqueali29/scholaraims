<?php
/**
 * Global Attendance Controller - ScholarAIMS Architecture
 * 
 * High-speed physical RFID, Barcode & Camera Scanner Kiosk Subsystem
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/AttendanceService.php');
require_once('../includes/sms_helper.php');
require_once('../includes/SecurityHelper.php');
require_once('../includes/security.php');

// 1. Require Authentication
if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

// 2. Require Approved Institution
$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = (int)$institution['id'];
$active_session_id = (int)($institution['active_session_id'] ?? -1);
$user_id = (int)($_SESSION['user_id'] ?? 0);
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

// 3. Permission Check
if (!checkPermission('attendance')) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    } else {
        header("Location: index.php?error=unauthorized");
    }
    exit;
}

// 4. CSRF Token Initialization
generateCSRFToken();
$csrf_token = $_SESSION['csrf_token'];

// 5. Initialize Service Layer
$attendanceService = new AttendanceService($conn, $institution_id, $active_session_id, $user_id);
$settings = $attendanceService->getGlobalAttendanceSettings();

// Pro Addon Safety Check
if ($settings && in_array($settings['messaging_service'] ?? '', ['aisms', 'telerivet', 'smsgate_cloud', 'smsgate_local']) && empty($institution['has_pro_sms_addon'])) {
    $settings['messaging_service'] = 'twilio';
}

// Date Handling
$selected_date = $_REQUEST['date'] ?? date('Y-m-d');
$d_val = DateTime::createFromFormat('Y-m-d', $selected_date);
if (!$d_val || $d_val->format('Y-m-d') !== $selected_date) {
    $selected_date = date('Y-m-d');
}

// Lazy Absentee Automation Trigger (Background)
$is_admin = in_array($_SESSION['role'] ?? '', ['admin', 'super_admin', 'institution_admin']);
$force_cron = ($is_admin && isset($_GET['force_cron']) && $_GET['force_cron'] == 1);
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !$isAjax && !empty($settings['auto_mark_absent'])) {
    if ($attendanceService->triggerAutomatedAbsents($settings, $selected_date, $force_cron)) {
        $settings['last_absence_alert_date'] = $selected_date;
    }
}

// ── 6. AJAX Action Switch ───────────────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // 6.1 Process RFID / Barcode Scan
    if ($action === 'process_scan') {
        header('Content-Type: application/json');
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            echo json_encode(['success' => false, 'message' => 'Security token invalid']);
            exit;
        }

        $roll_no = trim($_POST['roll_no'] ?? '');
        $user_role = $_SESSION['role'] ?? '';
        $res = $attendanceService->processKioskScan($roll_no, $selected_date, $settings, $user_role);
        echo json_encode($res);
        exit;
    }

    // 6.2 Save System Configuration Settings
    if ($action === 'save_settings') {
        header('Content-Type: application/json');
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            echo json_encode(['success' => false, 'message' => 'Security token invalid']);
            exit;
        }

        $en = isset($_POST['enable_scanning']) ? 1 : 0;
        $cs = $_POST['checkin_start'] ?: null;
        $ce = $_POST['checkin_end'] ?: null;
        $ls = $_POST['late_starts_at'] ?: null;
        $os = $_POST['checkout_start'] ?: null;
        $oe = $_POST['checkout_end'] ?: null;
        $auto = isset($_POST['auto_send_sms']) ? 1 : 0;
        $am_absent = isset($_POST['auto_mark_absent']) ? 1 : 0;
        $ap_time = $_POST['absent_process_time'] ?: '18:00:00';
        $wd = isset($_POST['working_days']) ? implode(',', $_POST['working_days']) : '';
        $debounce = max(1, min(30, intval($_POST['scan_debounce_seconds'] ?? 3)));
        $strip_zeros = isset($_POST['usb_strip_leading_zeros']) ? 1 : 0;
        $sound_tone = in_array($_POST['sound_tone'] ?? '', ['crystal_beep', 'pleasant_chime', 'voice_alert', 'muted']) ? $_POST['sound_tone'] : 'crystal_beep';
        $camera_mode = in_array($_POST['camera_facing_mode'] ?? '', ['user', 'environment', 'external']) ? $_POST['camera_facing_mode'] : 'user';

        $stmt = $conn->prepare("INSERT INTO global_attendance_settings (institution_id, enable_scanning, checkin_start, checkin_end, late_starts_at, checkout_start, checkout_end, auto_send_sms, auto_mark_absent, absent_process_time, working_days, scan_debounce_seconds, usb_strip_leading_zeros, sound_tone, camera_facing_mode) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE 
            enable_scanning=VALUES(enable_scanning), checkin_start=VALUES(checkin_start), checkin_end=VALUES(checkin_end), late_starts_at=VALUES(late_starts_at), checkout_start=VALUES(checkout_start), checkout_end=VALUES(checkout_end), auto_send_sms=VALUES(auto_send_sms), auto_mark_absent=VALUES(auto_mark_absent), absent_process_time=VALUES(absent_process_time), working_days=VALUES(working_days), scan_debounce_seconds=VALUES(scan_debounce_seconds), usb_strip_leading_zeros=VALUES(usb_strip_leading_zeros), sound_tone=VALUES(sound_tone), camera_facing_mode=VALUES(camera_facing_mode)");
        
        $stmt->bind_param("iisssssiississs", $institution_id, $en, $cs, $ce, $ls, $os, $oe, $auto, $am_absent, $ap_time, $wd, $debounce, $strip_zeros, $sound_tone, $camera_mode);
        $stmt->execute();
        $stmt->close();

        logAdminAction($conn, $institution_id, $_SESSION['email'] ?? '', "ATTENDANCE_SETTINGS_UPDATE", "Updated global attendance settings (Scanning: " . ($en ? 'ON' : 'OFF') . ", Auto-Absent: " . ($am_absent ? 'ON' : 'OFF') . ")");

        $stmtReset = $conn->prepare("UPDATE global_attendance_settings SET last_absence_alert_date = NULL WHERE institution_id = ?");
        $stmtReset->bind_param("i", $institution_id);
        $stmtReset->execute();
        $stmtReset->close();

        if ($isAjax) {
            echo json_encode(['success' => true, 'message' => 'Settings saved successfully!']);
        } else {
            $_SESSION['flash_success'] = 'Settings saved successfully!';
            header('Location: global_attendance.php?date=' . urlencode($selected_date));
        }
        exit;
    }

    // 6.3 Delete Attendance Log
    if ($action === 'delete_log') {
        header('Content-Type: application/json');
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            echo json_encode(['success' => false, 'message' => 'Security token invalid']);
            exit;
        }

        $log_id = intval($_POST['log_id'] ?? 0);
        $stmt_get = $conn->prepare("SELECT ga.student_id, ga.att_date, s.name, s.roll_no 
                                    FROM global_attendance ga 
                                    JOIN students s ON ga.student_id = s.id 
                                    WHERE ga.id = ? AND ga.institution_id = ?");
        $stmt_get->bind_param("ii", $log_id, $institution_id);
        $stmt_get->execute();
        $log_info = $stmt_get->get_result()->fetch_assoc();
        $stmt_get->close();

        if ($log_info) {
            $sid = $log_info['student_id'];
            $adate = $log_info['att_date'];
            $stmt_sms = $conn->prepare("DELETE FROM sms_queue WHERE institution_id = ? AND student_id = ? AND status = 'pending' AND DATE(created_at) = ?");
            $stmt_sms->bind_param("iis", $institution_id, $sid, $adate);
            $stmt_sms->execute();
            $stmt_sms->close();
        }

        $stmt = $conn->prepare("DELETE FROM global_attendance WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("ii", $log_id, $institution_id);
        $stmt->execute();
        $rows = $stmt->affected_rows;
        $stmt->close();

        if ($rows > 0) {
            $sname = $log_info['name'] ?? 'Unknown Student';
            $sroll = $log_info['roll_no'] ?? 'N/A';
            logAdminAction($conn, $institution_id, $_SESSION['email'] ?? '', "ATTENDANCE_LOG_DELETE", "Deleted attendance log for $sname (Roll: $sroll) on {$log_info['att_date']}");
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Log not found or unauthorized.']);
        }
        exit;
    }

    // 6.4 Search Students for Manual Entry
    if ($action === 'search_students') {
        header('Content-Type: text/html; charset=UTF-8');
        $csrf_header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (empty($csrf_header) || !hash_equals($_SESSION['csrf_token'], $csrf_header)) {
            header('HTTP/1.1 403 Forbidden');
            echo "<li class='list-group-item text-danger small py-3'>Security validation failed (CSRF).</li>";
            exit;
        }

        $q = "%" . ($_POST['query'] ?? '') . "%";
        $query = "SELECT id, name, roll_no, class_name, section, status FROM students WHERE institution_id = ? AND (name LIKE ? OR roll_no LIKE ?)";
        if ($active_session_id != -1) {
            $query .= " AND session_id = ? LIMIT 5";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("issi", $institution_id, $q, $q, $active_session_id);
        } else {
            $query .= " LIMIT 5";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("iss", $institution_id, $q, $q);
        }
        $stmt->execute();
        $students = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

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

    // 6.5 Send Absence Alerts (Bulk Absent Marking)
    if ($action === 'send_absence_alerts') {
        header('Content-Type: application/json');
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            echo json_encode(['success' => false, 'message' => 'Security token invalid']);
            exit;
        }

        $target_date = $_POST['date'] ?? date('Y-m-d');
        $is_today_marking = ($target_date === date('Y-m-d'));
        $day_of_week = date('D', strtotime($target_date));
        $working_days = array_map('trim', explode(',', $settings['working_days'] ?? 'Mon,Tue,Wed,Thu,Fri,Sat'));

        if (!in_array($day_of_week, $working_days)) {
            echo json_encode(['success' => false, 'message' => "Cannot mark absents: $target_date is not a working day ($day_of_week)."]);
            exit;
        }

        $mark_query = "INSERT INTO global_attendance (institution_id, session_id, student_id, department_id, technology_id, att_date, status)
                       SELECT s.institution_id, s.session_id, s.id, s.department_id, s.technology_id, ?, 'absent'
                       FROM students s
                       LEFT JOIN global_attendance ga ON s.id = ga.student_id AND ga.att_date = ?
                       WHERE s.institution_id = ? AND s.status = 'active' AND ga.id IS NULL";
        if ($active_session_id != -1) {
            $mark_query .= " AND s.session_id = ?";
            $stmt_mark = $conn->prepare($mark_query);
            $stmt_mark->bind_param("ssii", $target_date, $target_date, $institution_id, $active_session_id);
        } else {
            $stmt_mark = $conn->prepare($mark_query);
            $stmt_mark->bind_param("ssi", $target_date, $target_date, $institution_id);
        }
        $stmt_mark->execute();
        $marked_count = $stmt_mark->affected_rows;
        $stmt_mark->close();

        if ($is_today_marking) {
            $upd = $conn->prepare("UPDATE global_attendance_settings SET last_absence_alert_date = ? WHERE institution_id = ?");
            $upd->bind_param("si", $target_date, $institution_id);
            $upd->execute();
            $upd->close();
        }

        logAdminAction($conn, $institution_id, $_SESSION['email'] ?? '', "ATTENDANCE_BULK_ABSENT", "Bulk marked $marked_count students as absent for date: $target_date");
        echo json_encode(['success' => true, 'count' => $marked_count, 'message' => "Successfully marked $marked_count students as Absent."]);
        exit;
    }

    // 6.6 Fetch Historical Gate Scanner History
    if ($action === 'get_global_attendance_history') {
        header('Content-Type: application/json');
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            echo json_encode(['success' => false, 'message' => 'Security token invalid']);
            exit;
        }

        $filters = [
            'start_date' => $_POST['start_date'] ?? date('Y-m-d', strtotime('-30 days')),
            'end_date' => $_POST['end_date'] ?? date('Y-m-d'),
            'class_name' => trim($_POST['class_name'] ?? ''),
            'section' => trim($_POST['section'] ?? ''),
            'status' => trim($_POST['status'] ?? '')
        ];

        $res = $attendanceService->getGlobalAttendanceHistory($filters);
        echo json_encode(['success' => true, 'history' => $res['history'], 'stats' => $res['stats']]);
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

        $students = $attendanceService->getGlobalAttendanceDetails($date, $class_name, $section);
        echo json_encode(['success' => true, 'students' => $students]);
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
        $attendanceService->triggerAutomatedAbsents($settings, $target_date);

        $stmt = $conn->prepare("
            SELECT 
                (SELECT COUNT(*) FROM students WHERE institution_id = ? AND status = 'active' AND (session_id = ? OR ? = -1)) as total,
                (SELECT COUNT(*) FROM global_attendance ga JOIN students s ON ga.student_id = s.id WHERE ga.institution_id = ? AND ga.att_date = ? AND s.status = 'active' AND ga.status IN ('present', 'late', 'leave') AND (ga.session_id = ? OR ? = -1)) as present,
                (SELECT COUNT(*) FROM global_attendance ga JOIN students s ON ga.student_id = s.id WHERE ga.institution_id = ? AND ga.att_date = ? AND s.status = 'active' AND ga.checkin_time IS NOT NULL AND ga.checkout_time IS NULL AND ga.status IN ('present', 'late') AND (ga.session_id = ? OR ? = -1)) as in_prem,
                (SELECT COUNT(*) FROM global_attendance ga JOIN students s ON ga.student_id = s.id WHERE ga.institution_id = ? AND ga.att_date = ? AND s.status = 'active' AND ga.status = 'absent' AND (ga.session_id = ? OR ? = -1)) as absent
        ");
        $stmt->bind_param("iiiisiiisiiisii", 
            $institution_id, $active_session_id, $active_session_id, 
            $institution_id, $target_date, $active_session_id, $active_session_id, 
            $institution_id, $target_date, $active_session_id, $active_session_id, 
            $institution_id, $target_date, $active_session_id, $active_session_id
        );
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $stmt_p = $conn->prepare("SELECT COUNT(*) as pending FROM sms_queue WHERE institution_id = ? AND status = 'pending' AND source = 'attendance'");
        $stmt_p->bind_param("i", $institution_id);
        $stmt_p->execute();
        $pending_sms = $stmt_p->get_result()->fetch_assoc()['pending'] ?? 0;
        $stmt_p->close();

        echo json_encode([
            'total' => $res['total'] ?? 0,
            'present' => $res['present'] ?? 0,
            'in_prem' => $res['in_prem'] ?? 0,
            'absent' => $res['absent'] ?? 0,
            'pending_sms' => $pending_sms,
            'auto_send_sms' => ($settings['auto_send_sms'] ?? 0)
        ]);
        exit;
    }
}
?>

<link rel="stylesheet" href="assets/css/kiosk.css?v=<?php echo file_exists('assets/css/kiosk.css') ? filemtime('assets/css/kiosk.css') : time(); ?>">
<meta name="csrf-token" content="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

<script>
    window.kioskSettings = <?php echo json_encode($settings); ?>;
</script>

<div class="container-fluid pt-4 px-4 mb-5">
    <!-- Kiosk Header Partial -->
    <?php include('views/attendance/kiosk/kiosk_header.php'); ?>

    <!-- KPI Stats Dashboard Chips -->
    <?php include('views/attendance/kiosk/stats_chips.php'); ?>

    <div class="row g-4">
        <!-- Live Scanner & Active Windows Panel -->
        <?php include('views/attendance/kiosk/scanner_panel.php'); ?>

        <!-- Live Gate Entry Logs Table -->
        <?php include('views/attendance/kiosk/live_logs_table.php'); ?>
    </div>
</div>

<!-- Configuration & Viewfinder Modals -->
<?php include('views/attendance/kiosk/settings_modal.php'); ?>
<?php include('views/attendance/kiosk/scanner_modals.php'); ?>

<script src="assets/js/kiosk.js?v=<?php echo file_exists('assets/js/kiosk.js') ? filemtime('assets/js/kiosk.js') : time(); ?>"></script>
