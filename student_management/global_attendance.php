<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');

if (!isset($_SESSION['user_id'])) {
    header("location: ../auth/login.php");
    exit;
}

$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = $institution['id'];
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);
require_once('../includes/sms_helper.php');
require_once('../includes/SecurityHelper.php');
require_once('../includes/security.php');

if (!checkPermission('attendance')) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    } else {
        header("location: index.php?error=unauthorized");
    }
    exit;
}

/**
 * Shared logic to mark absents automatically based on time trigger.
 */
function triggerAutomatedAbsents($conn, $institution_id, $settings, $selected_date, $force = false) {
    $now_time = date('H:i:s');
    $is_today = ($selected_date === date('Y-m-d'));
    
    // 1. Resolve Working Days
    $day_of_week = date('D', strtotime($selected_date));
    $working_days_str = $settings['working_days'] ?? 'Mon,Tue,Wed,Thu,Fri,Sat';
    $working_days = array_map('trim', explode(',', $working_days_str));
    
    // 2. Check if today is a working day
    $is_working_day = in_array($day_of_week, $working_days);
    
    // 3. Optional: Check global holidays table if it exists
    $is_holiday = false;
    $check_holiday = $conn->query("SHOW TABLES LIKE 'holidays'");
    if ($check_holiday && $check_holiday->num_rows > 0) {
        $h_stmt = $conn->prepare("SELECT id FROM holidays WHERE holiday_date = ? AND (institution_id = ? OR institution_id = 0) LIMIT 1");
        $h_stmt->bind_param("si", $selected_date, $institution_id);
        $h_stmt->execute();
        if ($h_stmt->get_result()->num_rows > 0) {
            $is_holiday = true;
        }
        $h_stmt->close();
    }

    // If it's not a working day or it's a holiday, and not forced, stop here.
    if ((!$is_working_day || $is_holiday) && !$force) {
        return false; 
    }

    // If automation is enabled
    if ($is_today && ($settings['auto_mark_absent'] ?? 0)) {
        $target_time = $settings['absent_process_time'] ?? '18:00:00';
        $last_run = $settings['last_absence_alert_date'] ?? '';

        if ($force || ($now_time >= $target_time && $last_run !== $selected_date)) {
            // Mark as absent for everyone who hasn't scanned
            $mark_query = "INSERT INTO global_attendance (institution_id, session_id, student_id, department_id, technology_id, att_date, status)
                           SELECT s.institution_id, s.session_id, s.id, s.department_id, s.technology_id, ?, 'absent'
                           FROM students s
                           LEFT JOIN global_attendance ga ON s.id = ga.student_id AND ga.att_date = ?
                           WHERE s.institution_id = ? AND s.status = 'active' AND ga.id IS NULL";
            
            $stmt = $conn->prepare($mark_query);
            $stmt->bind_param("ssi", $selected_date, $selected_date, $institution_id);
            $stmt->execute();
            $count = $stmt->affected_rows;
            $stmt->close();

            // Update last run date to prevent multiple runs
            $update_stmt = $conn->prepare("UPDATE global_attendance_settings SET last_absence_alert_date = ? WHERE institution_id = ?");
            $update_stmt->bind_param("si", $selected_date, $institution_id);
            $update_stmt->execute();
            $update_stmt->close();

            return $count;
        }
    }
    return false;
}

if (!function_exists('normalize_phone')) {
    function normalize_phone($phone) {
        if (empty($phone)) return '';
        
        // Remove all non-numeric characters except +
        $phone = preg_replace('/[^+0-9]/', '', $phone);
        
        // Handle Pakistan local format (03xx...) -> +923xx...
        if (strlen($phone) >= 10 && $phone[0] === '0' && $phone[1] === '3') {
            $phone = '+92' . substr($phone, 1);
        }
        
        // If it's a 10-digit number starting with 3 (e.g. 316...), assume it's Pakistan without the zero
        if (strlen($phone) === 10 && $phone[0] === '3') {
            $phone = '+92' . $phone;
        }
        
        // Final check: Ensure it has a + prefix for international gateways
        if (strlen($phone) > 0 && $phone[0] !== '+') {
            $phone = '+' . $phone;
        }
        
        return $phone;
    }
}

// Settings Initialization and Default Generation
$settings = null;
$stmt = $conn->prepare("SELECT * FROM global_attendance_settings WHERE institution_id = ?");
$stmt->bind_param("i", $institution_id);
$stmt->execute();
$res = $stmt->get_result();
$settings = $res->fetch_assoc();
$stmt->close();

if (!$settings || empty($settings)) {
    // Generate secure defaults if no settings record exists
    $stmt = $conn->prepare("INSERT IGNORE INTO global_attendance_settings (institution_id, enable_scanning, checkin_start, checkin_end, late_starts_at, checkout_start, checkout_end, auto_send_sms, working_days) VALUES (?, 1, '07:00:00', '10:00:00', '08:00:00', '13:00:00', '18:00:00', 0, 'Mon,Tue,Wed,Thu,Fri,Sat')");
    $stmt->bind_param("i", $institution_id);
    $stmt->execute();
    $stmt->close();
    
    // Fallback array for immediate use
    $settings = [
        'institution_id' => $institution_id,
        'enable_scanning' => 1,
        'checkin_start' => '07:00:00',
        'checkin_end' => '10:00:00',
        'late_starts_at' => '08:00:00',
        'checkout_start' => '13:00:00',
        'checkout_end' => '18:00:00',
        'enable_sms' => 0,
        'messaging_service' => 'twilio',
        'messaging_mode' => 'sms',
        'auto_send_sms' => 0,
        'auto_mark_absent' => 0,
        'absent_process_time' => '18:00:00',
        'working_days' => 'Mon,Tue,Wed,Thu,Fri,Sat'
    ];
}

// Pro Addon Safety Check
if ($settings && in_array($settings['messaging_service'] ?? '', ['aisms', 'telerivet', 'smsgate_cloud', 'smsgate_local']) && empty($institution['has_pro_sms_addon'])) {
    $settings['messaging_service'] = 'twilio';
}



// CSRF Initialization
generateCSRFToken();

// Date Handling
$selected_date = $_REQUEST['date'] ?? date('Y-m-d');
// Validate date
$d_val = DateTime::createFromFormat('Y-m-d', $selected_date);
if (!$d_val || $d_val->format('Y-m-d') !== $selected_date) {
    $selected_date = date('Y-m-d');
}
$is_today = ($selected_date === date('Y-m-d'));
$now_time = date('H:i:s');

// [FIX 5, 12] Security hardened Automated Absent Marking (Lazy Cron)
$is_admin = in_array($_SESSION['role'] ?? '', ['admin', 'super_admin', 'institution_admin']);
$force_cron = ($is_admin && isset($_GET['force_cron']) && $_GET['force_cron'] == 1);

if ($_SERVER['REQUEST_METHOD'] === 'GET' && !$isAjax && ($settings['auto_mark_absent'] ?? 0)) {
    if (triggerAutomatedAbsents($conn, $institution_id, $settings, $selected_date, $force_cron)) {
        $settings['last_absence_alert_date'] = $selected_date;
    }
}

// Process AJAX Scan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'process_scan') {
    header('Content-Type: application/json');
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        echo json_encode(['success' => false, 'message' => 'Security token invalid']);
        exit;
    }
    
    $ip = $_SERVER['REMOTE_ADDR'];
    $roll_no = $_POST['roll_no'] ?? '';
    
    // [FIX 11] Prunable Rate Limiter
    if (!isset($_SESSION['scan_rates'])) $_SESSION['scan_rates'] = [];
    if (count($_SESSION['scan_rates']) > 100) array_shift($_SESSION['scan_rates']); // Prune old entries
    
    $rate_key = md5($ip . $roll_no);
    if (isset($_SESSION['scan_rates'][$rate_key]) && (microtime(true) - $_SESSION['scan_rates'][$rate_key] < 0.8)) {
        echo json_encode(['success' => false, 'message' => 'Scanning too fast. Wait a moment.']);
        exit;
    }
    $_SESSION['scan_rates'][$rate_key] = microtime(true);


    
    if (!$settings['enable_scanning']) {
        echo json_encode(['success' => false, 'message' => 'Scanning is currently Disabled. Check Settings.']);
        exit;
    }

    $roll_no = trim($_POST['roll_no'] ?? '');
    if (empty($roll_no)) {
        echo json_encode(['success' => false, 'message' => 'Empty roll number']);
        exit;
    }

    $now = date('H:i:s');
    $target_date = $selected_date; 
    
    $is_checkin = false;
    $is_checkout = false;

    if ($target_date !== date('Y-m-d')) {
        if (!checkPermission('edit_past_attendance') && $_SESSION['role'] !== 'institution_admin') {
            echo json_encode(['success' => false, 'message' => 'Unauthorized: Higher privileges required to mark historical attendance.']);
            exit;
        }
        $is_checkin = true;
        $is_checkout = true;
        $now = '09:00:00'; 
    } else {
        $limit_in = (!empty($settings['checkin_end']) && $settings['checkin_end'] !== '00:00:00') ? $settings['checkin_end'] : ($settings['checkout_start'] ?? '13:00:00');
        
        $effective_limit_in = $limit_in;
        if (!empty($settings['late_starts_at']) && $settings['late_starts_at'] > $limit_in) {
            $effective_limit_in = $settings['late_starts_at'];
        }

        if ($settings['checkin_start'] && $now >= $settings['checkin_start'] && $now < $effective_limit_in) {
            $is_checkin = true;
        }
        
        // Checkout Window: Strictly adheres to set times
        if ($settings['checkout_start'] && $settings['checkout_end'] && $now >= $settings['checkout_start'] && $now <= $settings['checkout_end']) {
            $is_checkout = true;
        }

        $att_status = 'present';
        $punctuality_threshold = (!empty($settings['late_starts_at'])) ? $settings['late_starts_at'] : $limit_in;
        
        if (!empty($settings['late_starts_at']) && $settings['late_starts_at'] > $limit_in && $limit_in !== '00:00:00') {
            $punctuality_threshold = $limit_in;
        }

        if ($is_checkin && $now > $punctuality_threshold) {
            $att_status = 'late';
        }
        
        if (!$is_checkin && !$is_checkout) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => "Out of Time Window. Current Time: $now", "roll" => htmlspecialchars($roll_no)]); // nosemgrep

            exit;
        }
    }
    
    $stmt = $conn->prepare("SELECT id, name, roll_no, status, class_name, section, session_id, department_id, technology_id, parent_phone, email 
        FROM students 
        WHERE institution_id = ? AND roll_no = ?");
    $stmt->bind_param("is", $institution_id, $roll_no);
    $stmt->execute();
    $student = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$student) {
        // nosemgrep
        echo json_encode(['success' => false, 'message' => "Student NOT Found (Roll: " . htmlspecialchars($roll_no) . ")"]);
        exit;
    }

    if ($student['status'] === 'suspended') {
        // nosemgrep
        echo json_encode(['success' => false, 'message' => "Attendance DENIED: Student is currently SUSPENDED.", "roll" => htmlspecialchars($roll_no)]);
        exit;
    }
    
    if ($student['status'] !== 'active') {
        // nosemgrep
        echo json_encode(['success' => false, 'message' => "Attendance DENIED: Student status is " . ucfirst($student['status']), "roll" => htmlspecialchars($roll_no)]);
        exit;
    }

    // [SESSION ISOLATION] Block scanning for students belonging to a different session
    $active_sess = $institution['active_session_id'] ?? 0;
    if ($active_sess > 0 && !empty($student['session_id']) && intval($student['session_id']) !== intval($active_sess)) {
        // nosemgrep
        echo json_encode(['success' => false, 'message' => "Restricted: Student belongs to another academic session.", "roll" => htmlspecialchars($roll_no)]);
        exit;
    }


    $stmt = $conn->prepare("SELECT * FROM global_attendance WHERE institution_id = ? AND student_id = ? AND att_date = ?");
    $stmt->bind_param("iis", $institution_id, $student['id'], $target_date);
    $stmt->execute();
    $att = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    $sName = htmlspecialchars($student['name']);
    $sClass = htmlspecialchars($student['class_name'] . ($student['section'] ? ' - ' . $student['section'] : ''));

    // SMS Trigger Logic Generator
    $trigger_sms = function($type, $time_str) use ($conn, $institution_id, $student, $settings) {
        $target_contact = ($student['parent_phone'] ?? '');
        if (empty($target_contact)) return;
        
        $template = ($type === 'checkin') ? ($settings['sms_template_checkin'] ?? '') : ($settings['sms_template_checkout'] ?? '');
        if (empty(trim($template))) return;
        
        $s_class = ($student['class_name'] ?? '') . (!empty($student['section']) ? ' ('.$student['section'].')' : '');
        $msg = str_ireplace(
            ['[Student Name]', '[Student Class/Year]', '[Roll No]', '[Time]', '[Date]'],
            [$student['name'], $s_class, $student['roll_no'] ?? '', date('h:i A', strtotime($time_str)), date('d M Y')], 
            $template
        );
        
        $mode = ($settings['messaging_mode'] ?? 'sms');
        $target_contact = normalize_phone($target_contact);
        $stmt = $conn->prepare("INSERT INTO sms_queue (institution_id, student_id, source, phone_number, message, messaging_mode) VALUES (?, ?, ?, ?, ?, ?)");
        $source = 'attendance';
        $stmt->bind_param("iissss", $institution_id, $student['id'], $source, $target_contact, $msg, $mode);
        $stmt->execute();
        $stmt->close();
    };

    if ($is_checkin && !$is_checkout) {
        if ($att && $att['checkin_time']) {
            echo json_encode(['success' => true, 'already' => true, 'name' => $sName, 'message' => "Already Checked In at {$att['checkin_time']}"]);
            exit;
        } else if ($att) {
            $stmt = $conn->prepare("UPDATE global_attendance SET checkin_time = ?, status = ? WHERE id = ?");
            $stmt->bind_param("ssi", $now, $att_status, $att['id']);
            $stmt->execute();
            $stmt->close();
        } else {
            $stmt = $conn->prepare("INSERT INTO global_attendance (institution_id, session_id, student_id, department_id, technology_id, att_date, checkin_time, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("iiiiisss", $institution_id, $student['session_id'], $student['id'], $student['department_id'], $student['technology_id'], $target_date, $now, $att_status);
            $stmt->execute();
            $stmt->close();
        }
        $trigger_sms('checkin', $now);
        $resp = ['success' => true, 'checkin' => true, 'name' => $sName, 'class' => $sClass, 'time' => $now, 'message' => "CHECKED IN successfully!"];

        echo json_encode($resp);
        exit;
    }



    if ($is_checkout && !$is_checkin) {
        if (!$att || empty($att['checkin_time'])) {
            // nosemgrep
            echo json_encode(['success' => false, 'message' => "Checkout DENIED: No Check-in record found for today.", "roll" => htmlspecialchars($roll_no)]);
            exit;
        }


        // Record exists and has checkin_time, proceed to update checkout
        $stmt = $conn->prepare("UPDATE global_attendance SET checkout_time = ? WHERE id = ?");
        $stmt->bind_param("si", $now, $att['id']);
        $stmt->execute();
        $stmt->close();
        
        if (!$att['checkout_time']) { $trigger_sms('checkout', $now); }
        $msg = $att['checkout_time'] ? "Checkout Time UPDATED" : "CHECKED OUT successfully!";
        $resp = ['success' => true, 'checkout' => true, 'name' => $sName, 'class' => $sClass, 'time' => $now, 'message' => $msg];

        echo json_encode($resp);
        exit;
    }

    // Overlapping Windows - Handle Smartly (Logic: If hasn't checked in, it's check-in. Else check-out).
    if ($is_checkin && $is_checkout) {
        if ($att && $att['checkin_time'] && !$att['checkout_time']) {
            // Already checked in, now checking out
            $stmt = $conn->prepare("UPDATE global_attendance SET checkout_time = ? WHERE id = ?");
            $stmt->bind_param("si", $now, $att['id']);
            $stmt->execute();
            $stmt->close(); // [FIX 6]
            $trigger_sms('checkout', $now);
            $resp = ['success' => true, 'checkout' => true, 'name' => $sName, 'class' => $sClass, 'time' => $now, 'message' => "CHECKED OUT successfully!"];
    
            echo json_encode($resp);
            exit; // [FIX 14]

        } else if (!$att || !$att['checkin_time']) {
            // Checking in
            if ($att) {
                $stmt = $conn->prepare("UPDATE global_attendance SET checkin_time = ?, status = ? WHERE id = ?");
                $stmt->bind_param("ssi", $now, $att_status, $att['id']);
                $stmt->execute();
                $stmt->close(); // [FIX 6]
            } else {
                $stmt = $conn->prepare("INSERT INTO global_attendance (institution_id, session_id, student_id, department_id, technology_id, att_date, checkin_time, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("iiiiisss", $institution_id, $student['session_id'], $student['id'], $student['department_id'], $student['technology_id'], $target_date, $now, $att_status);
                $stmt->execute();
                $stmt->close(); // [FIX 6]
            }
            $trigger_sms('checkin', $now);
            echo json_encode(['success' => true, 'checkin' => true, 'name' => $sName, 'class' => $sClass, 'time' => $now, 'message' => "CHECKED IN successfully!"]);
            exit; // [FIX 14]

        } else {
            // Both Check-in and out exist, just update checkout
            $stmt = $conn->prepare("UPDATE global_attendance SET checkout_time = ? WHERE id = ?");
            $stmt->bind_param("si", $now, $att['id']);
            $stmt->execute();
            $stmt->close(); // [FIX 6]
            echo json_encode(['success' => true, 'checkout' => true, 'name' => $sName, 'class' => $sClass, 'time' => $now, 'message' => "Checkout UPDATED"]);
        }
        exit;
    }

}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'fetch_logs') {
    header('Content-Type: application/json');
    
    // CSRF Protection for fetch_logs
    // [FIX 11] Header-only CSRF for data hygiene
    $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (empty($csrf) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
        echo json_encode(['success' => false, 'message' => 'Security token invalid']);
        exit;
    }
    $target_date = $_GET['date'] ?? date('Y-m-d');
    
    // [FIX 7] Date Validation
    $d_check = DateTime::createFromFormat('Y-m-d', $target_date);
    if (!$d_check || $d_check->format('Y-m-d') !== $target_date) {
        $target_date = date('Y-m-d');
    }

    $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
    $limit = 100;
    $offset = ($page - 1) * $limit;
    $search = trim($_GET['q'] ?? '');

    $active_sess = $institution['active_session_id'] ?? -1;
    $where_clause = "ga.institution_id = ? AND ga.att_date = ?";
    $params = [$institution_id, $target_date];
    $types = "is";

    if ($active_sess != -1) {
        $where_clause .= " AND ga.session_id = ?";
        $params[] = $active_sess;
        $types .= "i";
    }

    if (!empty($search)) {
        $where_clause .= " AND (s.name LIKE ? OR s.roll_no LIKE ?)";
        $search_param = "%$search%";
        $params[] = $search_param;
        $params[] = $search_param;
        $types .= "ss";
    }

    // Count total records for today
    $count_query = "SELECT COUNT(*) as total FROM global_attendance ga JOIN students s ON ga.student_id = s.id WHERE $where_clause";
    $c_stmt = $conn->prepare($count_query);
    $c_stmt->bind_param($types, ...$params);
    $c_stmt->execute();
    $total_records = $c_stmt->get_result()->fetch_assoc()['total'];
    $total_pages = ceil($total_records / $limit);
    $c_stmt->close();

    $query = "SELECT ga.id, ga.student_id, ga.att_date, ga.status, ga.checkin_time, ga.checkout_time, s.name, s.roll_no, s.class_name, t.name as program_name
              FROM global_attendance ga
              JOIN students s ON ga.student_id = s.id
              LEFT JOIN technologies t ON s.technology_id = t.id
              WHERE $where_clause
              ORDER BY GREATEST(IFNULL(ga.checkout_time, '00:00:00'), IFNULL(ga.checkin_time, '00:00:00')) DESC LIMIT ? OFFSET ?";

    $stmt = $conn->prepare($query);
    $bind_params = array_merge($params, [$limit, $offset]);
    $stmt->bind_param($types . "ii", ...$bind_params);
    $stmt->execute();
    $logs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    echo json_encode([
        'success' => true, 
        'data' => $logs,
        'pagination' => [
            'total_records' => $total_records,
            'total_pages' => $total_pages,
            'current_page' => $page,
            'limit' => $limit,
            'offset' => $offset
        ]
    ]);
    exit;
}

// Fetch Global History for Reporting Page
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'fetch_global_history') {
    header('Content-Type: application/json');
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        echo json_encode(['success' => false, 'message' => 'Security token invalid']);
        exit;
    }

    $start = !empty($_POST['start_date']) ? $_POST['start_date'] : date('Y-m-01');
    $end = !empty($_POST['end_date']) ? $_POST['end_date'] : date('Y-m-d');

    // Strict Date Validation
    $d1 = DateTime::createFromFormat('Y-m-d', $start);
    $d2 = DateTime::createFromFormat('Y-m-d', $end);
    if (!$d1 || $d1->format('Y-m-d') !== $start || !$d2 || $d2->format('Y-m-d') !== $end) {
        echo json_encode(['success' => false, 'message' => 'Invalid date format']);
        exit;
    }
    if ($start < '2020-01-01' || $end > date('Y-m-d', strtotime('+1 year'))) {
        echo json_encode(['success' => false, 'message' => 'Date out of valid range']);
        exit;
    }
    $tech_id = intval($_POST['tech_id'] ?? 0);
    $class_name = $_POST['class_name'] ?? '';
    $section = $_POST['section'] ?? '';
    $status = $_POST['status'] ?? '';

    // $status Enum Validation
    $allowed_statuses = ['present', 'absent', 'late', 'leave'];
    if (!empty($status) && !in_array($status, $allowed_statuses)) {
        $status = '';
    }

    // Pagination Support
    $page = isset($_POST['page']) ? max(1, intval($_POST['page'])) : 1;
    $limit = 100;
    $offset = ($page - 1) * $limit;

    $active_sess = $institution['active_session_id'] ?? -1;
    $where = "ga.institution_id = ? AND ga.att_date BETWEEN ? AND ?";
    $params = [$institution_id, $start, $end];
    $types = "iss";

    if ($active_sess != -1) {
        $where .= " AND ga.session_id = ?";
        $params[] = $active_sess;
        $types .= "i";
    }

    if ($tech_id > 0) {
        $where .= " AND ga.technology_id = ?";
        $params[] = $tech_id;
        $types .= "i";
    }
    if (!empty($class_name)) {
        $where .= " AND s.class_name = ?";
        $params[] = $class_name;
        $types .= "s";
    }
    if (!empty($section)) {
        $where .= " AND s.section = ?";
        $params[] = $section;
        $types .= "s";
    }
    if (!empty($status)) {
        $where .= " AND ga.status = ?";
        $params[] = $status;
        $types .= "s";
    }

    // Individual Logs fetching
    $log_query = "SELECT ga.id, ga.student_id, ga.att_date, ga.checkin_time, ga.checkout_time, ga.status, ga.session_id, ga.department_id, ga.technology_id, 
                         s.name, s.roll_no, d.name as dept_name, t.name as tech_name 
                  FROM global_attendance ga 
                  JOIN students s ON ga.student_id = s.id
                  LEFT JOIN departments d ON ga.department_id = d.id
                  LEFT JOIN technologies t ON ga.technology_id = t.id
                  WHERE $where
                  ORDER BY ga.att_date DESC, ga.checkin_time DESC LIMIT 2000";

    $stmt = $conn->prepare($log_query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $logs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Grouped Summary fetching (to match UI)
    $group_query = "SELECT 
                        ga.att_date as date, 
                        s.class_name, 
                        s.section,
                        SUM(CASE WHEN ga.status = 'present' THEN 1 ELSE 0 END) as present,
                        SUM(CASE WHEN ga.status = 'absent' THEN 1 ELSE 0 END) as absent,
                        SUM(CASE WHEN ga.status = 'late' THEN 1 ELSE 0 END) as late,
                        TIME_FORMAT(MIN(ga.checkin_time), '%h:%i %p') as time,
                        'System' as creator
                    FROM global_attendance ga
                    JOIN students s ON ga.student_id = s.id
                    WHERE $where
                    GROUP BY ga.att_date, s.class_name, s.section
                    ORDER BY ga.att_date DESC, MIN(ga.checkin_time) DESC";

    $group_query .= " LIMIT ?, ?";
    $types .= "ii";
    $params[] = $offset;
    $params[] = $limit;
    
    $stmt = $conn->prepare($group_query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $history_res = $stmt->get_result();
    $history = [];
    while ($row = $history_res->fetch_assoc()) $history[] = $row;
    $stmt->close();

    // Proper Count for Pagination
    $count_history_query = "SELECT COUNT(*) as total FROM (
                                SELECT ga.att_date, s.class_name, s.section
                                FROM global_attendance ga
                                JOIN students s ON ga.student_id = s.id
                                WHERE $where
                                GROUP BY ga.att_date, s.class_name, s.section
                            ) as t";
    $stmt_c = $conn->prepare($count_history_query);
    $sliced_types = substr($types, 0, -2);
    $sliced_params = array_slice($params, 0, -2);
    $stmt_c->bind_param($sliced_types, ...$sliced_params);
    $stmt_c->execute();
    $total_history_logs = $stmt_c->get_result()->fetch_assoc()['total'] ?? 0;
    $total_pages = ceil($total_history_logs / $limit);
    $stmt_c->close();

    // Stats calculation
    $stats_query = "SELECT 
                        COUNT(*) as total_records,
                        SUM(CASE WHEN ga.status = 'present' THEN 1 ELSE 0 END) as total_present,
                        SUM(CASE WHEN ga.status = 'late' THEN 1 ELSE 0 END) as total_late
                    FROM global_attendance ga
                    JOIN students s ON ga.student_id = s.id
                    WHERE $where";
    $stmt = $conn->prepare($stats_query);
    $sliced_types = substr($types, 0, -2);
    $sliced_params = array_slice($params, 0, -2);
    $stmt->bind_param($sliced_types, ...$sliced_params);
    $stmt->execute();
    $stats_row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $avg_attendance = $stats_row['total_records'] > 0 ? round(($stats_row['total_present'] / $stats_row['total_records']) * 100) : 0;
    $punctuality = ($stats_row['total_present'] + $stats_row['total_late']) > 0 ? round(($stats_row['total_present'] / ($stats_row['total_present'] + $stats_row['total_late'])) * 100) : 0;
    $at_risk_query = "SELECT COUNT(*) as risk_count FROM (
                        SELECT student_id FROM global_attendance ga 
                        JOIN students s ON ga.student_id = s.id
                        WHERE $where AND ga.status = 'absent'
                        GROUP BY student_id HAVING COUNT(*) > 3
                      ) as t";
    $stmt_risk = $conn->prepare($at_risk_query);
    $sliced_types = substr($types, 0, -2);
    $sliced_params = array_slice($params, 0, -2);
    $stmt_risk->bind_param($sliced_types, ...$sliced_params);
    $stmt_risk->execute();
    $at_risk = $stmt_risk->get_result()->fetch_assoc()['risk_count'] ?? 0;
    $stmt_risk->close();

    echo json_encode([
        'success' => true, 
        'data' => $logs,
        'is_truncated' => (count($logs) >= 2000),
        'history' => $history,
        'stats' => [
            'avg_attendance' => $avg_attendance,
            'total_sessions' => $total_history_logs,
            'punctuality' => $punctuality,
            'at_risk' => $at_risk
        ],
        'pagination' => [
            'current_page' => $page,
            'total_pages' => $total_pages,
            'total_records' => $total_history_logs,
            'limit' => $limit,
            'offset' => $offset
        ]
    ]);
    exit;
}

// Fetch Global Details for Modal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'get_global_attendance_details') {
    header('Content-Type: application/json');
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        echo json_encode(['success' => false, 'message' => 'Security token invalid']);
        exit;
    }

    $date = $_POST['date'] ?? '';
    // [BUG 6] Date format validation
    $d_val = DateTime::createFromFormat('Y-m-d', $date);
    if (!$d_val || $d_val->format('Y-m-d') !== $date) {
        echo json_encode(['success' => false, 'message' => 'Invalid date format provided']);
        exit;
    }

    $class_name = $_POST['class_name'] ?? '';
    $section = $_POST['section'] ?? '';

    $query = "SELECT ga.*, s.name, s.roll_no, s.class_name, d.name as dept_name, t.name as tech_name
              FROM global_attendance ga
              JOIN students s ON ga.student_id = s.id
              LEFT JOIN departments d ON ga.department_id = d.id
              LEFT JOIN technologies t ON ga.technology_id = t.id
              WHERE ga.institution_id = ? AND ga.att_date = ? AND s.class_name = ? AND s.section = ?
              ORDER BY ga.checkin_time ASC";

    $stmt = $conn->prepare($query);
    $stmt->bind_param("isss", $institution_id, $date, $class_name, $section);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    echo json_encode(['success' => true, 'students' => $data]);
    exit;
}

// Global Attendance CSV Export [FIX 2: Switch to POST for CSRF and Params]
if (isset($_GET['export']) && $_GET['export'] == '1') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        die("Invalid Request Method for Export.");
    }
    $csrf = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $csrf)) {
        die("Unauthorized Export Access.");
    }

    $start = !empty($_POST['start_date']) ? $_POST['start_date'] : date('Y-m-01');
    $end = !empty($_POST['end_date']) ? $_POST['end_date'] : date('Y-m-d');

    $d1 = DateTime::createFromFormat('Y-m-d', $start);
    $d2 = DateTime::createFromFormat('Y-m-d', $end);
    if (!$d1 || $d1->format('Y-m-d') !== $start || !$d2 || $d2->format('Y-m-d') !== $end) {
        die("Invalid date format or range.");
    }
    if ($start < '2020-01-01' || $end > date('Y-m-d', strtotime('+1 year'))) {
        die("Date range exceeds permitted boundaries.");
    }

    $tech_id = intval($_POST['tech_id'] ?? 0);
    $class_name = $_POST['class_name'] ?? '';
    $section = $_POST['section'] ?? '';
    $status = $_POST['status'] ?? '';

    $allowed_statuses = ['present', 'absent', 'late', 'leave'];
    if (!empty($status) && !in_array($status, $allowed_statuses)) {
        $status = '';
    }

    $active_sess = $institution['active_session_id'] ?? -1;
    $where = "ga.institution_id = ? AND ga.att_date BETWEEN ? AND ?";
    $params = [$institution_id, $start, $end];
    $types = "iss";

    if ($active_sess != -1) {
        $where .= " AND ga.session_id = ?";
        $params[] = $active_sess;
        $types .= "i";
    }

    if ($tech_id > 0) { $where .= " AND ga.technology_id = ?"; $params[] = $tech_id; $types .= "i"; }
    if (!empty($class_name)) { $where .= " AND s.class_name = ?"; $params[] = $class_name; $types .= "s"; }
    if (!empty($section)) { $where .= " AND s.section = ?"; $params[] = $section; $types .= "s"; }
    if (!empty($status)) { $where .= " AND ga.status = ?"; $params[] = $status; $types .= "s"; }

    $query = "SELECT ga.att_date, s.roll_no, s.name, s.class_name, d.name as dept_name, t.name as tech_name, ga.checkin_time, ga.checkout_time, ga.status
              FROM global_attendance ga
              JOIN students s ON ga.student_id = s.id
              LEFT JOIN departments d ON ga.department_id = d.id
              LEFT JOIN technologies t ON ga.technology_id = t.id
              WHERE $where ORDER BY ga.att_date DESC, ga.checkin_time DESC";

    // [FIX 16] Safety limit for large exports
    $query .= " LIMIT 5000";

    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    $filename = "global_attendance_" . date('Y-m-d') . ".csv";
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'Roll No', 'Student Name', 'Class', 'Department', 'Program', 'Check-in', 'Check-out', 'Status']);
    
    while ($row = $res->fetch_assoc()) {
        fputcsv($out, [$row['att_date'], $row['roll_no'], $row['name'], $row['class_name'], $row['dept_name'], $row['tech_name'], $row['checkin_time'], $row['checkout_time'], ucfirst($row['status'])]);
    }
    fclose($out);
    exit;
}


// Save Settings Form process
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_settings') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        header('Content-Type: application/json');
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

    $stmt = $conn->prepare("INSERT INTO global_attendance_settings (institution_id, enable_scanning, checkin_start, checkin_end, late_starts_at, checkout_start, checkout_end, auto_send_sms, auto_mark_absent, absent_process_time, working_days) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE 
        enable_scanning=VALUES(enable_scanning), checkin_start=VALUES(checkin_start), checkin_end=VALUES(checkin_end), late_starts_at=VALUES(late_starts_at), checkout_start=VALUES(checkout_start), checkout_end=VALUES(checkout_end), auto_send_sms=VALUES(auto_send_sms), auto_mark_absent=VALUES(auto_mark_absent), absent_process_time=VALUES(absent_process_time), working_days=VALUES(working_days)");
    
    $stmt->bind_param("iisssssiiss", $institution_id, $en, $cs, $ce, $ls, $os, $oe, $auto, $am_absent, $ap_time, $wd);
    $stmt->execute();
    $stmt->close();

    logAdminAction($conn, $institution_id, $_SESSION['email'], "ATTENDANCE_SETTINGS_UPDATE", "Updated global attendance settings (Scanning: " . ($en ? 'ON' : 'OFF') . ", Auto-Absent: " . ($am_absent ? 'ON' : 'OFF') . ")");

    $stmtReset = $conn->prepare("UPDATE global_attendance_settings SET last_absence_alert_date = NULL WHERE institution_id = ?");
    $stmtReset->bind_param("i", $institution_id);
    $stmtReset->execute();
    $stmtReset->close();
    
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'message' => 'Settings Updated! Automation lock reset for testing.']);
    exit;
}

// Log Deletion Action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_log') {
    header('Content-Type: application/json');
    if (!checkPermission('attendance')) {
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        echo json_encode(['success' => false, 'message' => 'Security token invalid']);
        exit;
    }

    $log_id = intval($_POST['log_id'] ?? 0);
    
    // First, get student details and date for cleanup and logging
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
        
        // Delete pending SMS for this student on this day (prevents sending deleted attendance SMS)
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

    if ($rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Log not found or unauthorized.']);
    } else {
        $sname = $log_info['name'] ?? 'Unknown Student';
        $sroll = $log_info['roll_no'] ?? 'N/A';
        logAdminAction($conn, $institution_id, $_SESSION['email'], "ATTENDANCE_LOG_DELETE", "Deleted attendance log for $sname (Roll: $sroll) on {$log_info['att_date']}");
        echo json_encode(['success' => true]);
    }
    exit;
}


// Fetch Current Stats
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'fetch_stats') {
    header('Content-Type: application/json');
    $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (empty($csrf) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
        echo json_encode(['success' => false, 'message' => 'Security token invalid']);
        exit;
    }
    $target_date = $_GET['date'] ?? date('Y-m-d');
    
    // Background automation trigger during stats refresh
    triggerAutomatedAbsents($conn, $institution_id, $settings, $target_date);
    
    $d_check = DateTime::createFromFormat('Y-m-d', $target_date);
    if (!$d_check || $d_check->format('Y-m-d') !== $target_date) {
        $target_date = date('Y-m-d');
    }
    
    $active_sess = intval($institution['active_session_id'] ?? -1);
    
    // [FIX 1] Secure SQL Parameterization for session_id
    $stmt = $conn->prepare("
        SELECT 
            (SELECT COUNT(*) FROM students WHERE institution_id = ? AND status = 'active' AND (session_id = ? OR ? = -1)) as total,
            (SELECT COUNT(*) FROM global_attendance ga JOIN students s ON ga.student_id = s.id WHERE ga.institution_id = ? AND ga.att_date = ? AND s.status = 'active' AND ga.status IN ('present', 'late', 'leave') AND (ga.session_id = ? OR ? = -1)) as present,
            (SELECT COUNT(*) FROM global_attendance ga JOIN students s ON ga.student_id = s.id WHERE ga.institution_id = ? AND ga.att_date = ? AND s.status = 'active' AND ga.checkin_time IS NOT NULL AND ga.checkout_time IS NULL AND ga.status IN ('present', 'late') AND (ga.session_id = ? OR ? = -1)) as in_prem,
            (SELECT COUNT(*) FROM global_attendance ga JOIN students s ON ga.student_id = s.id WHERE ga.institution_id = ? AND ga.att_date = ? AND s.status = 'active' AND ga.status = 'absent' AND (ga.session_id = ? OR ? = -1)) as absent
    ");
    $stmt->bind_param("iiiisiiisiiisii", 
        $institution_id, $active_sess, $active_sess, 
        $institution_id, $target_date, $active_sess, $active_sess, 
        $institution_id, $target_date, $active_sess, $active_sess, 
        $institution_id, $target_date, $active_sess, $active_sess
    );
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $total = $res['total'] ?? 0;
    $present = $res['present'] ?? 0;
    $in_prem = $res['in_prem'] ?? 0;
    $absent = $res['absent'] ?? 0;
    $stmt_p = $conn->prepare("SELECT COUNT(*) as pending FROM sms_queue WHERE institution_id = ? AND status = 'pending' AND source = 'attendance'");
    $stmt_p->bind_param("i", $institution_id);
    $stmt_p->execute();
    $pending_sms = $stmt_p->get_result()->fetch_assoc()['pending'] ?? 0;
    $stmt_p->close();
    
    echo json_encode([
        'total' => $total, 
        'present' => $present, 
        'in_prem' => $in_prem, 
        'absent' => $absent, 
        'pending_sms' => $pending_sms,
        'auto_send_sms' => ($settings['auto_send_sms'] ?? 0)
    ]);
    exit;
}

// Search Students for Manual Entry
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'search_students') {
    header('Content-Type: text/html; charset=UTF-8');
    
    $csrf_header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (empty($csrf_header) || !hash_equals($_SESSION['csrf_token'], $csrf_header)) {
        header('HTTP/1.1 403 Forbidden');
        echo "<li class='list-group-item text-danger small py-3'>Security validation failed (CSRF).</li>";
        exit;
    }

    $q = "%" . ($_POST['query'] ?? '') . "%";
    $active_sess = $institution['active_session_id'] ?? -1;
    
    $query = "SELECT id, name, roll_no, class_name, section, status FROM students WHERE institution_id = ? AND (name LIKE ? OR roll_no LIKE ?)";
    
    if ($active_sess != -1) {
        $query .= " AND session_id = ? LIMIT 5";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("issi", $institution_id, $q, $q, $active_sess);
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
            
            $safe_roll_attr = htmlspecialchars($s['roll_no'], ENT_QUOTES, 'UTF-8');
            $btn_attr = $is_active ? "class='btn btn-sm btn-primary py-0 px-2 js-btn-process-scan' data-roll='{$safe_roll_attr}'" : "class='btn btn-sm btn-secondary py-0 px-2' disabled";
            $btn_label = $is_active ? "<i class='fas fa-check'></i> Mark" : ucfirst($status);
            
            echo "<li class='list-group-item d-flex justify-content-between align-items-center py-2'>
                <div>
                    <div class='fw-bold' style='font-size:0.85rem;'>".htmlspecialchars($s['name'])."</div>
                    <div class='text-muted' style='font-size:0.75rem;'>".htmlspecialchars($s['roll_no'])." | $class</div>
                </div>
                <button {$btn_attr}>{$btn_label}</button>
            </li>";
        }
    }
    exit;
}

// Bulk Send Absence Alerts
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'send_absence_alerts') {
    header('Content-Type: application/json');

    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        echo json_encode(['success' => false, 'message' => 'Security token invalid']);
        exit;
    }

    if (!checkPermission('attendance')) {
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }

    $target_date = $_POST['date'] ?? date('Y-m-d');
    $is_today_marking = ($target_date === date('Y-m-d'));
    
    $day_of_week = date('D', strtotime($target_date));
    $working_days_str = $settings['working_days'] ?? 'Mon,Tue,Wed,Thu,Fri,Sat';
    $working_days = array_map('trim', explode(',', $working_days_str));
    
    // Check holiday table
    $is_holiday = false;
    $check_holiday = $conn->query("SHOW TABLES LIKE 'holidays'");
    if ($check_holiday && $check_holiday->num_rows > 0) {
        $h_stmt = $conn->prepare("SELECT id FROM holidays WHERE holiday_date = ? AND (institution_id = ? OR institution_id = 0) LIMIT 1");
        $h_stmt->bind_param("si", $target_date, $institution_id);
        $h_stmt->execute();
        if ($h_stmt->get_result()->num_rows > 0) { $is_holiday = true; }
        $h_stmt->close();
    }

    if (!in_array($day_of_week, $working_days) || $is_holiday) {
        $reason = $is_holiday ? "a marked holiday" : "not a working day ($day_of_week)";
        echo json_encode(['success' => false, 'message' => "Cannot mark absents: $target_date is $reason in your configuration."]);
        exit;
    }

    $stmt_check = $conn->prepare("SELECT COUNT(*) as sent_count FROM global_attendance_sms_logs WHERE institution_id = ? AND CAST(sent_at AS DATE) = ? AND check_type = 'absence'");
    $stmt_check->bind_param("is", $institution_id, $target_date);
    $stmt_check->execute();
    $sent_count = $stmt_check->get_result()->fetch_assoc()['sent_count'] ?? 0;
    $stmt_check->close();

    if ($sent_count > 0) {
        echo json_encode(['success' => false, 'message' => 'Absence alerts for this date have already been sent.']);
        exit;
    }

    $active_sess = $institution['active_session_id'] ?? -1;
    $mark_query = "INSERT INTO global_attendance (institution_id, session_id, student_id, department_id, technology_id, att_date, status)
                   SELECT s.institution_id, s.session_id, s.id, s.department_id, s.technology_id, ?, 'absent'
                   FROM students s
                   LEFT JOIN global_attendance ga ON s.id = ga.student_id AND ga.att_date = ?
                   WHERE s.institution_id = ? AND s.status = 'active' AND ga.id IS NULL";
    if ($active_sess != -1) {
        $mark_query .= " AND s.session_id = ?";
        $stmt_mark = $conn->prepare($mark_query);
        $stmt_mark->bind_param("ssii", $target_date, $target_date, $institution_id, $active_sess);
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

    logAdminAction($conn, $institution_id, $_SESSION['email'], "ATTENDANCE_BULK_ABSENT", "Bulk marked $marked_count students as absent for date: $target_date");

    echo json_encode(['success' => true, 'count' => $marked_count, 'message' => "Successfully marked $marked_count students as Absent."]);
    exit;
}

// Process SMS Queue Action (Can be called in chunks from frontend)
// SMS Processing Handler has been moved to central sms_worker.php for architectural decoupling.
?>

<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Card Scanning Attendance</title>
    <meta name="csrf-token" content="<?= $_SESSION['csrf_token'] ?>">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');
        body { font-family: 'Inter', sans-serif !important; }
    </style>
<?php endif; ?>

<style>
    .scanner-view {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        min-height: 240px;
        background: linear-gradient(135deg, #f8fafc 0%, #ffffff 100%);
        border: 2px dashed #cbd5e1;
        border-radius: 20px;
        transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        position: relative;
        overflow: hidden;
    }
    .scanner-view.focus-active {
        border-color: #3b82f6;
        background: linear-gradient(135deg, #eff6ff 0%, #ffffff 100%);
        box-shadow: 0 0 0 8px rgba(59, 130, 246, 0.08);
    }
    
    .scanner-input {
        width: 1px;
        height: 1px;
        opacity: 0;
        position: absolute;
        bottom: 0;
        left: 50%;
    }

    .pulse-ring {
        width: 120px;
        height: 120px;
        border-radius: 50%;
        background: rgba(59, 130, 246, 0.08);
        position: absolute;
        animation: pulse 2.5s infinite cubic-bezier(0.4, 0, 0.6, 1);
        z-index: 1;
        display: none;
    }

    .scanner-view.focus-active .pulse-ring { display: block; }

    @keyframes pulse {
        0% { transform: scale(0.5); opacity: 1; }
        100% { transform: scale(3.5); opacity: 0; }
    }

    .scanner-icon-box {
        width: 70px;
        height: 70px;
        border-radius: 20px;
        background: #ffffff;
        box-shadow: 0 10px 20px rgba(59, 130, 246, 0.1);
        display: flex;
        align-items: center;
        justify-content: center;
        position: relative;
        margin-bottom: 15px;
        border: 1px solid rgba(59, 130, 246, 0.08);
        overflow: hidden;
        z-index: 2;
    }

    .scanner-laser {
        position: absolute;
        width: 100%;
        height: 3px;
        background: #3b82f6;
        box-shadow: 0 0 20px 4px rgba(59, 130, 246, 0.6);
        top: 0;
        left: 0;
        animation: scan-laser 2.5s infinite linear;
        border-radius: 50%;
    }

    @keyframes scan-laser {
        0% { top: -10%; opacity: 0; }
        15% { opacity: 1; }
        85% { opacity: 1; }
        100% { top: 110%; opacity: 0; }
    }

    /* Live Indicator */
    .live-indicator {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        background: #ecfdf5;
        border: 1px solid #a7f3d0;
        padding: 6px 16px;
        border-radius: 50px;
        z-index: 2;
    }
    
    .blob.green {
        background: #10b981;
        box-shadow: 0 0 0 0 rgba(16, 185, 129, 1);
        animation: pulse-green 2s infinite;
        height: 10px;
        width: 10px;
        border-radius: 50%;
    }
    
    @keyframes pulse-green {
        0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
        70% { transform: scale(1); box-shadow: 0 0 0 6px rgba(16, 185, 129, 0); }
        100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
    }

    .tracking-wider { letter-spacing: 0.05em; }

    /* Success / Error overlays */
    #scanResultOverlay {
        position: absolute;
        top: 0; left: 0; width: 100%; height: 100%;
        background: rgba(255,255,255,0.95);
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        z-index: 10;
        opacity: 0;
        pointer-events: none;
        transition: opacity 0.2s;
        border-radius: 24px;
        backdrop-filter: blur(5px);
    }

    #scanResultOverlay.show {
        opacity: 1;
        pointer-events: auto;
    }

    #scanResultIcon { font-size: 5rem; margin-bottom: 20px; }
    #scanResultName { font-size: 1.75rem; font-weight: 800; color: #1e293b; text-align: center; line-height: 1.2;}
    #scanResultMsg { font-size: 1.1rem; color: #64748b; margin-top: 8px; text-align: center; font-weight: 500;}

    /* Header Action Buttons */
    .action-btn-header {
        width: 46px;
        height: 46px;
        border-radius: 50%;
        font-size: 1.1rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        border: 1.5px solid transparent;
        cursor: pointer;
        text-decoration: none;
        padding: 0;
    }
    
    .btn-mark-absences {
        border-color: #fecaca;
        background: #fef2f2;
        color: #dc2626;
    }
    .btn-mark-absences:hover {
        background: #fee2e2;
        border-color: #fca5a5;
        transform: translateY(-2px);
        color: #b91c1c;
    }
    
    .btn-history {
        border-color: #bfdbfe;
        background: #eff6ff;
        color: #2563eb;
    }
    .btn-history:hover {
        background: #dbeafe;
        border-color: #93c5fd;
        transform: translateY(-3px);
        color: #1d4ed8;
        box-shadow: 0 4px 12px rgba(37, 99, 235, 0.15);
    }
    
    .btn-config {
        border-color: #e2e8f0;
        background: #f8fafc;
        color: #64748b;
    }
    .btn-config:hover {
        background: #f1f5f9;
        border-color: #cbd5e1;
        transform: translateY(-3px);
        color: #334155;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    }

    .action-btn-header:hover {
        transform: translateY(-3px);
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    }

    /* Date Controller Styling */
    .pro-date-box {
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 50px;
        padding-left: 15px;
        padding-right: 5px;
        height: 46px;
        display: flex;
        align-items: center;
        gap: 10px;
        box-shadow: 0 1px 2px rgba(0,0,0,0.05);
    }
    .pro-date-box input[type="date"] {
        border: none;
        background: transparent;
        font-weight: normal;
        color: #1e293b;
        font-size: 0.9rem;
        padding: 0;
        cursor: pointer;
    }
    .pro-date-box input[type="date"]:focus {
        outline: none;
    }
    .date-nav-btn {
        width: 34px;
        height: 34px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.2s;
        border: 1px solid #f1f5f9;
        color: #64748b;
        background: #f8fafc;
    }
    .date-nav-btn:hover {
        background: #2563eb;
        color: #fff;
        border-color: #2563eb;
    }

    /* Small Search Box for Logs */
    .simple-search-logs {
        max-width: 180px;
        position: relative;
    }
    .simple-search-logs input {
        height: 32px;
        padding-left: 32px;
        padding-right: 12px;
        border-radius: 50px;
        border: 1.5px solid #e2e8f0;
        font-size: 0.75rem;
        font-weight: 500;
        transition: all 0.2s;
        background: #f8fafc;
    }
    .simple-search-logs input:focus {
        border-color: #3b82f6;
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        background: #fff;
        outline: none;
        max-width: 220px;
    }
    .simple-search-logs .fa-search {
        position: absolute;
        left: 12px;
        top: 50%;
        transform: translateY(-50%);
        font-size: 0.8rem;
        color: #94a3b8;
    }
    .simple-search-logs .clear-logs-icon {
        position: absolute;
        right: 12px;
        top: 50%;
        transform: translateY(-50%);
        font-size: 0.9rem;
        color: #94a3b8;
        cursor: pointer;
        display: none;
        transition: all 0.2s;
        z-index: 5;
    }
    .simple-search-logs .clear-logs-icon:hover {
        color: #ef4444;
        transform: translateY(-50%) scale(1.1);
    }
    .simple-search-logs input:not(:placeholder-shown) ~ .clear-logs-icon {
        display: block;
    }

    .scrollable-logs {
        max-height: 600px;
        overflow-y: auto;
    }
    
    .logs-table th {
        white-space: nowrap;
        font-size: 0.85rem;
    }
    .logs-table td {
        vertical-align: middle;
        font-size: 0.85rem;
        white-space: nowrap;
    }

    @media (max-width: 767.98px) {
        /* No aggressive table shrinking; rely on table-responsive scroll wrapper */
    }

    .stat-card {
        border: none;
        border-radius: 12px;
        transition: transform 0.2s;
    }
    .stat-card .card-body {
        padding: 12px !important;
    }
    .stat-card:hover { transform: translateY(-5px); }
    .stat-icon {
        width: 32px;
        height: 32px;
        border-radius: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.9rem;
    }
    .stat-card h3 {
        font-size: 1.25rem !important;
        margin-top: 4px;
    }
    .stat-card .text-muted {
        font-size: 0.75rem !important;
        line-height: 1.1;
    }
    
    #manualSearchList .list-group-item:hover { background-color: #f8fafc; cursor: pointer; }
    #cameraScannerContainer { position: relative; width: 100%; max-width: 400px; margin: 0 auto; border-radius: 15px; overflow: hidden; background: #000; }
</style>

<div class="container-fluid pt-4 px-4 mb-5">
    
    <div class="d-flex justify-content-between align-items-center mb-5 flex-wrap gap-4">
        <div>
            <h2 class="head-header d-flex align-items-center gap-3 mb-1">
                <i class="fas fa-id-card text-primary" style="font-size: 2rem;"></i>
                Global Attendance Scanning
            </h2>
            <p class="text-muted mb-0">Fast, automated check-in and check-out via QR/Barcode cards.</p>
        </div>
        <div class="mt-3 mt-sm-0 d-flex flex-wrap justify-content-center justify-content-sm-end align-items-center gap-3 flex-grow-1 flex-sm-grow-0">
             <!-- Date Changer Implementation -->
             <div class="pro-date-box">
                <i class="fas fa-calendar-alt text-primary"></i>
                <a href="#" class="date-nav-btn-prev date-nav-btn" data-global-attendance-action="nav-date" data-days="-1"><i class="fas fa-chevron-left fa-xs"></i></a>
                <input type="date" id="selectedDate" value="<?= $selected_date ?>" max="<?= date('Y-m-d') ?>" data-global-attendance-change="change-date">
                <a href="#" class="date-nav-btn-next date-nav-btn" data-global-attendance-action="nav-date" data-days="1"><i class="fas fa-chevron-right fa-xs"></i></a>
             </div>

             <div class="d-flex justify-content-center align-items-center gap-2 mt-2 mt-sm-0">
                 <button type="button" class="action-btn-header btn-mark-absences flex-shrink-0" id="btnMarkAbsences" data-global-attendance-action="send-absence-alerts" title="Mark Absences">
                    <i class="fas fa-user-slash"></i>
                 </button>

                 <button type="button" class="action-btn-header btn-history flex-shrink-0" data-global-attendance-action="load-module" data-module="global_attendance_records.php" title="History View">
                    <i class="fas fa-history"></i>
                 </button>

                 <button class="action-btn-header btn-config flex-shrink-0" data-bs-toggle="modal" data-bs-target="#settingsModal" title="Settings Config">
                    <i class="fas fa-cog"></i>
                 </button>
             </div>
        </div>
    </div>

    <!-- Status Alert if disabled -->
    <?php if(!$settings['enable_scanning']): ?>
        <div class="alert alert-warning border-0 rounded-4 shadow-sm mb-3 py-2 px-3 d-flex align-items-center">
            <i class="fas fa-exclamation-triangle text-warning me-2"></i>
            <span class="small fw-bold">Scanning is Paused</span>
        </div>
    <?php endif; ?>
    
    <!-- Stats Dashboard - Completely Remade into Compact Chips -->
    <div class="row g-2 mb-4" id="statsRow">
        <div class="col-6 col-md-3">
            <div class="bg-white rounded-3 shadow-sm border py-2 px-3 py-lg-3 px-lg-4 d-flex align-items-center justify-content-between h-100">
                <div class="d-flex align-items-center gap-2 overflow-hidden">
                    <div class="rounded-3 bg-primary bg-opacity-10 d-flex flex-shrink-0 align-items-center justify-content-center" style="width:28px; height:28px;">
                        <i class="fas fa-users text-primary small"></i>
                    </div>
                    <span class="small fw-bold text-secondary text-truncate" style="font-size: 0.75rem;">Total</span>
                </div>
                <span class="fs-5 fw-bolder text-dark ms-2" id="stat-total">--</span>
            </div>
        </div>
        
        <div class="col-6 col-md-3">
            <div class="bg-white rounded-3 shadow-sm border py-2 px-3 py-lg-3 px-lg-4 d-flex align-items-center justify-content-between h-100">
                <div class="d-flex align-items-center gap-2 overflow-hidden">
                    <div class="rounded-3 bg-success bg-opacity-10 d-flex flex-shrink-0 align-items-center justify-content-center" style="width:28px; height:28px;">
                        <i class="fas fa-user-check text-success small"></i>
                    </div>
                    <span class="small fw-bold text-secondary text-truncate" style="font-size: 0.75rem;">Present</span>
                </div>
                <span class="fs-5 fw-bolder text-dark ms-2" id="stat-present">--</span>
            </div>
        </div>
        
        <div class="col-6 col-md-3">
            <div class="bg-white rounded-3 shadow-sm border py-2 px-3 py-lg-3 px-lg-4 d-flex align-items-center justify-content-between h-100">
                <div class="d-flex align-items-center gap-2 overflow-hidden">
                    <div class="rounded-3 bg-info bg-opacity-10 d-flex flex-shrink-0 align-items-center justify-content-center" style="width:28px; height:28px;">
                        <i class="fas fa-door-open text-info small"></i>
                    </div>
                    <span class="small fw-bold text-secondary text-truncate" style="font-size: 0.75rem;">In-Prem</span>
                </div>
                <span class="fs-5 fw-bolder text-dark ms-2" id="stat-inprem">--</span>
            </div>
        </div>
        
        <div class="col-6 col-md-3">
            <div class="bg-white rounded-3 shadow-sm border py-2 px-3 py-lg-3 px-lg-4 d-flex align-items-center justify-content-between h-100">
                <div class="d-flex align-items-center gap-2 overflow-hidden">
                    <div class="rounded-3 bg-danger bg-opacity-10 d-flex flex-shrink-0 align-items-center justify-content-center" style="width:28px; height:28px;">
                        <i class="fas fa-user-slash text-danger small"></i>
                    </div>
                    <span class="small fw-bold text-secondary text-truncate" style="font-size: 0.75rem;">Absent</span>
                </div>
                <span class="fs-5 fw-bolder text-dark ms-2" id="stat-absent">--</span>
            </div>
        </div>

        <!-- SMS Queue Card (Dynamic) -->
        <div class="col-12" id="smsQueueCol" style="display:none;">
            <div class="bg-white rounded-3 shadow-sm border py-2 px-3 py-lg-3 px-lg-4 d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-2">
                    <div class="rounded-3 bg-warning bg-opacity-10 d-flex flex-shrink-0 align-items-center justify-content-center" style="width:28px; height:28px;">
                        <i class="fas fa-paper-plane text-warning small"></i>
                    </div>
                    <span class="small fw-bold text-secondary" style="font-size: 0.75rem;">
                        Pending SMS: <span id="stat-pending-sms" class="text-dark fs-6 fw-bold ms-1">0</span>
                        <span id="autoSendBadge" class="ms-2 badge rounded-pill bg-success bg-opacity-10 text-success p-1 px-2 border border-success" style="display:none; font-size:0.6rem;">
                            <i class="fas fa-robot me-1"></i> Auto
                        </span>
                    </span>
                </div>
                <button type="button" class="btn btn-sm btn-warning rounded-pill py-1 px-3 fw-bold text-white shadow-sm" data-global-attendance-action="process-sms-queue" id="btnProcessSms">
                    <i class="fas fa-play small me-1"></i> Send
                </button>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <!-- Live Scanner Panel -->
        <div class="col-lg-5">
            <div class="card shadow-sm border-0 rounded-4 mb-4">
                <div class="card-body p-4 text-center">
                    
                    <div id="scannerWrapper" class="scanner-view focus-active" data-global-attendance-action="focus-scanner">
                        <div class="pulse-ring"></div>
                        
                        <div class="live-indicator mb-3 position-relative z-2">
                            <span class="blob green"></span>
                            <span class="text-success fw-bold small text-uppercase tracking-wider" style="font-size: 0.65rem;">System Live</span>
                        </div>

                        <div class="scanner-icon-box mb-3" style="width: 70px; height: 70px;">
                            <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="text-primary opacity-75">
                                <rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
                                <rect x="7" y="7" width="3" height="3"></rect>
                                <rect x="14" y="7" width="3" height="3"></rect>
                                <rect x="7" y="14" width="3" height="3"></rect>
                                <rect x="14" y="14" width="3" height="3"></rect>
                            </svg>
                            <div class="scanner-laser"></div>
                        </div>
                        
                        <h6 class="fw-bolder text-dark mb-1 position-relative z-2">Awaiting Scan</h6>
                        <p class="text-secondary small mb-2 px-3 position-relative z-2" style="font-size: 0.75rem;">Show student ID card.</p>
                        
                        <input type="text" id="qrInput" class="scanner-input" autocomplete="off" autofocus>
                        
                        <!-- Result Overlay Animation -->
                        <div id="scanResultOverlay">
                            <i id="scanResultIcon" class="fas fa-check-circle text-success" style="font-size: 4rem;"></i>
                            <div id="scanResultName" style="font-size: 1.4rem;">Student Name</div>
                            <div id="scanResultMsg" style="font-size: 0.9rem;">Checked In</div>
                        </div>
                    </div>
                        
                    <div class="mt-3 d-flex gap-2 justify-content-center">
                        <button type="button" class="btn btn-light border btn-sm rounded-pill fw-bold shadow-sm px-3" data-global-attendance-action="focus-scanner">
                            <i class="fas fa-keyboard me-2"></i> Ready
                        </button>
                        <button class="btn btn-white border btn-sm rounded-pill fw-bold shadow-sm px-3" data-bs-toggle="modal" data-bs-target="#cameraModal">
                            <i class="fas fa-camera me-2 text-primary"></i> Camera
                        </button>
                        <button class="btn btn-white border btn-sm rounded-pill fw-bold shadow-sm px-3" data-bs-toggle="modal" data-bs-target="#manualSearchModal">
                            <i class="fas fa-search me-2 text-success"></i> Manual
                        </button>
                    </div>
                </div>
            </div>
            
            <div class="card shadow-sm border-0 rounded-4">
                 <div class="card-body p-4">
                     <h6 class="fw-bold mb-3"><i class="far fa-clock text-primary me-2"></i> Active Windows</h6>
                     <div class="d-flex flex-column flex-sm-row justify-content-sm-between align-items-start align-items-sm-center gap-1 mb-2 px-3 py-2 bg-light rounded-3">
                         <span class="text-muted fw-bold small text-nowrap">Entry Window</span>
                         <span class="text-dark fw-bold px-2 bg-white rounded border small text-nowrap">
                             <?= $settings['checkin_start'] ? date('h:i A', strtotime($settings['checkin_start'])) . ' - ' . date('h:i A', strtotime($settings['checkin_end'])) : 'Disabled' ?>
                         </span>
                     </div>
                     <div class="d-flex flex-column flex-sm-row justify-content-sm-between align-items-start align-items-sm-center gap-1 mb-2 px-3 py-2 bg-warning bg-opacity-10 rounded-3">
                         <span class="text-muted fw-bold small text-nowrap">Late Threshold</span>
                         <span class="text-dark fw-bold px-2 bg-white rounded border small text-nowrap">
                             <?= !empty($settings['late_starts_at']) ? date('h:i A', strtotime($settings['late_starts_at'])) : '--:--' ?>
                         </span>
                     </div>
                     <div class="d-flex flex-column flex-sm-row justify-content-sm-between align-items-start align-items-sm-center gap-1 px-3 py-2 bg-light rounded-3">
                         <span class="text-muted fw-bold small text-nowrap">Exit Time</span>
                         <span class="text-dark fw-bold px-2 bg-white rounded border small text-nowrap">
                             <?= $settings['checkout_start'] ? date('h:i A', strtotime($settings['checkout_start'])) . ' - ' . date('h:i A', strtotime($settings['checkout_end'])) : 'Disabled' ?>
                         </span>
                     </div>
                 </div>
            </div>
        </div>

        <!-- Live Logs Panel -->
        <div class="col-lg-7">
            <div class="card shadow-sm border-0 rounded-4 h-100">
                <div class="card-header bg-white border-bottom-0 pt-4 pb-0 px-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h5 class="fw-bold text-dark mb-0"><?= $is_today ? "Today's" : date('M j, Y', strtotime($selected_date)) ?> Live Scans</h5>
                    <div class="d-flex align-items-center gap-2">
                        <div class="simple-search-logs">
                            <i class="fas fa-search"></i>
                            <input type="text" id="logSearchInput" class="form-control shadow-none" placeholder="Search logs..." data-global-attendance-keyup="log-search">
                            <i class="fas fa-times-circle clear-logs-icon" data-global-attendance-action="clear-log-search" title="Clear search"></i>
                        </div>
                        <button type="button" class="btn btn-sm btn-light text-primary fw-bold rounded-pill" data-global-attendance-action="refresh-logs">
                            <i class="fas fa-sync-alt me-1"></i> Refresh
                        </button>
                    </div>
                </div>
                <div class="card-body p-0 mt-3">
                    <div class="table-responsive scrollable-logs">
                        <table class="table logs-table mb-0">
                            <thead>
                                <tr>
                                    <th>Student</th>
                                    <th>Class / Program</th>
                                    <th>Check In</th>
                                    <th>Check Out</th>
                                    <th><i class="fas fa-tools"></i></th>
                                </tr>
                            </thead>
                            <tbody id="logsTableBody">
                                <tr><td colspan="5" class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin"></i> Loading...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <!-- Pagination Container -->
                <div id="logsPagination" class="px-4 py-3 border-top bg-light d-flex justify-content-between align-items-center" style="display: none !important; border-bottom-left-radius: 16px; border-bottom-right-radius: 16px;">
                    <!-- JS populated -->
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Settings Modal -->
<div class="modal fade" id="settingsModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form id="settingsForm" action="" method="POST" class="modal-content border-0 shadow-lg rounded-4 overflow-hidden" style="background: #f4f6f9;">

            <div class="modal-header bg-white border-bottom px-4 py-3">
                <div class="d-flex align-items-center">
                    <div class="bg-primary bg-opacity-10 p-2 rounded-circle me-3 d-flex align-items-center justify-content-center" style="width: 45px; height: 45px;">
                        <i class="fas fa-sliders-h text-primary fs-5"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold mb-0 text-dark">System Configuration</h5>
                        <p class="small text-muted mb-0">Manage global scanning and Twilio messaging rules</p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            
            <div class="modal-body p-4">
                <input type="hidden" name="action" value="save_settings">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                
                <!-- Master Toggle -->
                <div class="card border-0 shadow-sm rounded-4 mb-4">
                    <div class="card-body d-flex align-items-center justify-content-between p-3">
                        <div class="d-flex align-items-center">
                            <div class="bg-success bg-opacity-10 p-2 rounded-circle me-3 d-flex align-items-center justify-content-center" style="width: 42px; height: 42px;">
                                <i class="fas fa-qrcode text-success fs-5"></i>
                            </div>
                            <div>
                                <h6 class="fw-bold text-dark mb-0">Global Attendance Scanning</h6>
                                <span class="small text-muted">Turn on to allow students to scan their cards at the gate.</span>
                            </div>
                        </div>
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input fs-4" style="cursor:pointer;" type="checkbox" role="switch" id="enableScanning" name="enable_scanning" <?= $settings['enable_scanning'] ? 'checked' : '' ?>>
                        </div>
                    </div>
                </div>
                <!-- Weekly Calendar / Class Days -->
                <div class="card border-0 shadow-sm rounded-4 mb-4">
                    <div class="card-body p-4">
                        <div class="d-flex align-items-center mb-3">
                            <div class="bg-primary bg-opacity-10 p-2 rounded-circle me-3 d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
                                <i class="fas fa-calendar-week text-primary"></i>
                            </div>
                            <div>
                                <h6 class="fw-bold text-dark mb-0">Weekly Class Calendar</h6>
                                <span class="small text-muted">Select days that count as working/class days for attendance & auto-absents.</span>
                            </div>
                        </div>
                        
                        <div class="d-flex flex-wrap gap-2">
                            <?php 
                            $days = ['Mon' => 'Monday', 'Tue' => 'Tuesday', 'Wed' => 'Wednesday', 'Thu' => 'Thursday', 'Fri' => 'Friday', 'Sat' => 'Saturday', 'Sun' => 'Sunday'];
                            $current_working_days = explode(',', ($settings['working_days'] ?? 'Mon,Tue,Wed,Thu,Fri,Sat'));
                            foreach($days as $key => $name): 
                                $checked = in_array($key, $current_working_days) ? 'checked' : '';
                            ?>
                                <label class="flex-fill" style="min-width: 80px;">
                                    <input type="checkbox" name="working_days[]" value="<?= $key ?>" class="btn-check" id="day_<?= $key ?>" <?= $checked ?>>
                                    <label class="btn btn-outline-primary w-100 rounded-3 py-2 fw-bold small d-flex flex-column align-items-center justify-content-center shadow-sm" for="day_<?= $key ?>" style="height: 60px; transition: all 0.2s;">
                                        <span class="mb-1 d-block" style="font-size: 0.6rem; opacity: 0.8;"><?= $name ?></span>
                                        <span class="fs-6"><?= $key ?></span>
                                    </label>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="row g-4">
                    <!-- Left Column: Scanning Windows -->
                    <div class="col-md-5">
                        <div class="card border-0 shadow-sm rounded-4 h-100">
                            <div class="card-body p-4">
                                <h6 class="fw-bold text-dark mb-4"><i class="far fa-clock text-primary me-2"></i>Timing Windows</h6>
                                
                                <div class="mb-4">
                                    <label class="small fw-bold text-dark mb-2 d-block border-bottom pb-1"><i class="fas fa-sign-in-alt text-success me-1"></i> Check-in Allowed</label>
                                    <div class="row g-2">
                                        <div class="col-6">
                                            <label class="small text-muted fw-bold mb-1" style="font-size: 0.70rem; text-transform: uppercase;">From</label>
                                            <input type="time" name="checkin_start" class="form-control form-control-sm bg-light border-0 py-2" value="<?= $settings['checkin_start'] ?>">
                                        </div>
                                        <div class="col-6">
                                            <label class="small text-muted fw-bold mb-1" style="font-size: 0.70rem; text-transform: uppercase;">To</label>
                                            <input type="time" name="checkin_end" class="form-control form-control-sm bg-light border-0 py-2" value="<?= $settings['checkin_end'] ?>">
                                        </div>
                                    </div>
                                    <div class="mt-2">
                                        <label class="small text-muted fw-bold mb-1" style="font-size: 0.70rem; text-transform: uppercase;"><i class="fas fa-clock text-warning me-1"></i> Late Starts From</label>
                                        <input type="time" name="late_starts_at" class="form-control form-control-sm bg-warning bg-opacity-10 border-0 py-2" value="<?= $settings['late_starts_at'] ?? '08:30:00' ?>">
                                        <div class="form-text mt-1" style="font-size: 0.65rem;">Scans after this time will be marked as <b>Late</b>.</div>
                                    </div>
                                </div>

                                <div>
                                    <label class="small fw-bold text-dark mb-2 d-block border-bottom pb-1"><i class="fas fa-sign-out-alt text-danger me-1"></i> Check-out Allowed</label>
                                    <div class="row g-2">
                                        <div class="col-6">
                                            <label class="small text-muted fw-bold mb-1" style="font-size: 0.70rem; text-transform: uppercase;">From</label>
                                            <input type="time" name="checkout_start" class="form-control form-control-sm bg-light border-0 py-2" value="<?= $settings['checkout_start'] ?>">
                                        </div>
                                        <div class="col-6">
                                            <label class="small text-muted fw-bold mb-1" style="font-size: 0.70rem; text-transform: uppercase;">To</label>
                                            <input type="time" name="checkout_end" class="form-control form-control-sm bg-light border-0 py-2" value="<?= $settings['checkout_end'] ?>">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Right Column: Info/Hint -->
                    <div class="col-md-7">
                        <div class="card border-0 shadow-sm rounded-4 h-100">
                            <div class="card-body p-4">
                                <h6 class="fw-bold text-dark mb-4"><i class="fas fa-paper-plane text-primary me-2"></i>Messaging Rules</h6>
                                
                                <div class="card border bg-light bg-opacity-10 rounded-3 mb-3">
                                    <div class="card-body d-flex align-items-center justify-content-between p-3">
                                        <div>
                                            <h6 class="fw-bold text-dark mb-0 small">Auto-Mark Absent</h6>
                                            <span class="text-muted" style="font-size: 0.7rem;">Mark non-present students as absent automatically.</span>
                                        </div>
                                        <div class="form-check form-switch mb-0">
                                            <input class="form-check-input fs-5" style="cursor:pointer;" type="checkbox" role="switch" name="auto_mark_absent" <?= ($settings['auto_mark_absent'] ?? 0) ? 'checked' : '' ?>>
                                        </div>
                                    </div>
                                    <div class="px-3 pb-3">
                                        <label class="small text-muted fw-bold mb-1" style="font-size: 0.65rem; text-transform: uppercase;">Run Automation At</label>
                                        <input type="time" name="absent_process_time" class="form-control form-control-sm border-0 bg-white" value="<?= $settings['absent_process_time'] ?? '18:00:00' ?>">
                                    </div>
                                </div>

                                <div class="card border bg-light bg-opacity-10 rounded-3 mb-3">
                                    <div class="card-body d-flex align-items-center justify-content-between p-3">
                                        <div>
                                            <h6 class="fw-bold text-dark mb-0 small">Auto-Send SMS</h6>
                                            <span class="text-muted" style="font-size: 0.7rem;">Automatically process queue in background.</span>
                                        </div>
                                        <div class="form-check form-switch mb-0">
                                            <input class="form-check-input fs-5" style="cursor:pointer;" type="checkbox" role="switch" name="auto_send_sms" <?= ($settings['auto_send_sms'] ?? 0) ? 'checked' : '' ?>>
                                        </div>
                                    </div>
                                </div>

                                <div class="text-center p-3 border rounded-3 bg-white">
                                    <div class="mb-2 text-primary" style="font-size: 1.5rem; opacity: 0.5;">
                                        <i class="fas fa-key"></i>
                                    </div>
                                    <h6 class="fw-bold text-dark small mb-1">Centralized API Credentials</h6>
                                    <p class="small text-muted mb-0" style="font-size: 0.7rem;">Secrets are managed in the Institution Profile.</p>
                                    <a href="#" class="btn btn-link btn-sm p-0 mt-2 text-decoration-none fw-bold" data-global-attendance-action="load-module" data-module="institution_profile.php" style="font-size: 0.7rem;">
                                        Manage API Profile <i class="fas fa-external-link-alt ms-1"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="modal-footer bg-white border-top px-4 py-3">
                <button type="button" class="btn btn-light px-4 rounded-3 fw-bold" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary px-4 rounded-3 fw-bold shadow-sm"><i class="fas fa-check-circle me-2"></i>Save Configuration</button>
            </div>
        </form>
    </div>
</div>

<!-- Manual Search Modal -->
<div class="modal fade" id="manualSearchModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header border-0 pb-0">
                <h6 class="fw-bold mb-0">Manual Student Search</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="input-group mb-3 shadow-sm rounded-3 overflow-hidden border">
                    <span class="input-group-text bg-white border-0"><i class="fas fa-search text-muted"></i></span>
                    <input type="text" id="manualSearchInput" class="form-control border-0" placeholder="Type name or roll no..." data-global-attendance-keyup="manual-search">
                </div>
                <ul class="list-group list-group-flush rounded-3 border" id="manualSearchList">
                    <li class="list-group-item text-muted small py-3">Wait for typing...</li>
                </ul>
            </div>
        </div>
    </div>
</div>

<!-- Camera Modal -->
<div class="modal fade" id="cameraModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header border-0 pb-0">
                <h6 class="fw-bold mb-0">Camera Scanner</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" data-global-attendance-action="stop-camera"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <div id="cameraScannerContainer" class="mb-3">
                    <div id="reader"></div>
                </div>
                <p class="small text-muted mb-0">Point the QR code at the camera</p>
            </div>
        </div>
    </div>
</div>

<script>
    // Scanner Logic
    var qrInput = document.getElementById('qrInput');
    var scannerWrapper = document.getElementById('scannerWrapper');
    var scanTimeout;
    var isProcessing = false;

    if (!window.globalAttendanceDelegatedEventsBound) {
        window.globalAttendanceDelegatedEventsBound = true;

        document.addEventListener('click', function(e) {
            const el = e.target.closest('[data-global-attendance-action]');
            if (!el) return;

            const action = el.dataset.globalAttendanceAction;
            if (action === 'nav-date') {
                e.preventDefault();
                navDate(parseInt(el.dataset.days || '0', 10));
            }
            if (action === 'load-module') {
                e.preventDefault();
                loadModule(el.dataset.module || 'global_attendance.php', el);
            }
            if (action === 'send-absence-alerts') sendAbsenceAlerts(e);
            if (action === 'process-sms-queue') processSmsQueue(e);
            if (action === 'focus-scanner') document.getElementById('qrInput')?.focus();
            if (action === 'clear-log-search') clearLogSearch();
            if (action === 'refresh-logs') refreshLogs();
            if (action === 'delete-entry') deleteEntry(el.dataset.id);
            if (action === 'refresh-logs-page') {
                e.preventDefault();
                refreshLogs(parseInt(el.dataset.page || '1', 10));
            }
            if (action === 'stop-camera') stopCamera();
        });

        document.addEventListener('change', function(e) {
            const el = e.target.closest('[data-global-attendance-change]');
            if (!el) return;

            if (el.dataset.globalAttendanceChange === 'change-date') changeDate(el.value);
        });

        document.addEventListener('keyup', function(e) {
            const el = e.target.closest('[data-global-attendance-keyup]');
            if (!el) return;

            if (el.dataset.globalAttendanceKeyup === 'log-search') handleLogSearch(e);
            if (el.dataset.globalAttendanceKeyup === 'manual-search') searchStudents(el.value);
        });
    }

    document.addEventListener('click', function(e) {
        const scanBtn = e.target.closest('.js-btn-process-scan[data-roll]');
        if (scanBtn) {
            const rollNo = scanBtn.dataset.roll;
            if (rollNo && typeof processScan === 'function') processScan(rollNo);
        }
    });

    // Keep focus mechanically
    document.body.addEventListener('click', function(e){
        // Only regain focus if clicking outside inputs or modals
        if(!e.target.closest('input') && !e.target.closest('textarea') && !e.target.closest('.modal')) {
             if(qrInput && scannerWrapper) qrInput.focus();
        }
    });

    if(qrInput) {
        // Focus styles
        qrInput.addEventListener('focus', () => scannerWrapper.classList.add('focus-active'));
        qrInput.addEventListener('blur', () => scannerWrapper.classList.remove('focus-active'));
        
        // Ensure focus initially
        setTimeout(() => qrInput.focus(), 500);

        qrInput.addEventListener('keyup', function(e) {
            // Scanner acts like a fast typist hitting Enter at the end.
            if(e.key === 'Enter') {
                const scannedVal = this.value.trim();
                this.value = ''; // Reset immediately
                
                if(scannedVal && !isProcessing) {
                    processScan(scannedVal);
                }
            }
        });
    }

    function processScan(rollNo) {
        if (!rollNo) return;
        
        // [FIX] Add a per-roll cooldown to prevent accidental double-scanning within the same camera session
        if (window.lastProcessedRoll === rollNo && (Date.now() - (window.lastProcessedTime || 0) < 1500)) {
            return;
        }
        window.lastProcessedRoll = rollNo;
        window.lastProcessedTime = Date.now();

        isProcessing = true;

        var msModal = document.getElementById('manualSearchModal');
        if (msModal) {
            var inst = bootstrap.Modal.getInstance(msModal);
            if (inst) inst.hide();
        }



        const fd = new FormData();
        fd.append('action', 'process_scan');
        fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]').content);
        fd.append('roll_no', rollNo);
        fd.append('date', selectedDate);
        fd.append('ajax', '1');

        fetch('global_attendance.php', {
            method: 'POST',
            body: fd
        })
        .then(async res => {
            const text = await res.text();
            try {
                return JSON.parse(text);
            } catch(e) {
                console.error("Malformed Response:", text);
                return { success: false, message: "Server Error: Malformed response from system." };
            }
        })
        .then(data => {
            showScanResult(data);
            if(data.success) {
                refreshLogs();
                refreshStats();
            }
        })
        .catch(err => {
            console.error(err);
            showScanResult({ success: false, message: 'Network or Server Error' });
        })
        .finally(() => {
            isProcessing = false;
        });
    }

    function showScanResult(data) {
        const overlay = document.getElementById('scanResultOverlay');
        const icon = document.getElementById('scanResultIcon');
        const nameEl = document.getElementById('scanResultName');
        const msgEl = document.getElementById('scanResultMsg');

        // Play Sound
        try {
            const context = new (window.AudioContext || window.webkitAudioContext)();
            const osc = context.createOscillator();
            const gainNode = context.createGain();
            osc.connect(gainNode);
            gainNode.connect(context.destination);
            
            if (data.success) {
                if (data.already) {
                    osc.frequency.value = 400; // Warning beep
                    osc.type = 'triangle';
                } else {
                    osc.frequency.value = 800; // Success beep
                    osc.type = 'sine';
                }
                
                // Beep length
                gainNode.gain.setValueAtTime(0.5, context.currentTime);
                gainNode.gain.exponentialRampToValueAtTime(0.01, context.currentTime + 0.1);
                
                osc.start(context.currentTime);
                osc.stop(context.currentTime + 0.1);

                 if (data.success && !data.already) {
                    // Quick double beep for complete success
                    setTimeout(() => {
                        const osc2 = context.createOscillator();
                        const gain2 = context.createGain();
                        osc2.connect(gain2);
                        gain2.connect(context.destination);
                        osc2.frequency.value = 1000;
                        gain2.gain.setValueAtTime(0.5, context.currentTime);
                        gain2.gain.exponentialRampToValueAtTime(0.01, context.currentTime + 0.15);
                        osc2.start(context.currentTime);
                        osc2.stop(context.currentTime + 0.15);
                    }, 120);
                }

            } else {
                osc.frequency.value = 200; // Error Low tone
                osc.type = 'sawtooth';
                gainNode.gain.setValueAtTime(0.5, context.currentTime);
                gainNode.gain.linearRampToValueAtTime(0.5, context.currentTime + 0.3);
                gainNode.gain.exponentialRampToValueAtTime(0.01, context.currentTime + 0.4);
                
                osc.start(context.currentTime);
                osc.stop(context.currentTime + 0.4);
            }
        } catch(e) {}

        // UI Updates
        if(data.success) {
            if(data.already) {
               icon.className = 'fas fa-info-circle text-warning';
            } else {
               icon.className = 'fas fa-check-circle text-success';
            }
            nameEl.innerText = data.name || 'Success';
            nameEl.className = 'text-dark';
        } else {
            icon.className = 'fas fa-times-circle text-danger';
            nameEl.innerText = 'Scan Failed';
            nameEl.className = 'text-danger';
        }
        
        msgEl.innerText = data.message || '';
        
        // Show Overlay
        overlay.classList.add('show');
        
        // Hide after 2s
        clearTimeout(scanTimeout);
        scanTimeout = setTimeout(() => {
            overlay.classList.remove('show');
        }, 2000);
    }

    var currentLogPage = 1;
    var logSearchTimer;
    var selectedDate = '<?= $selected_date ?>';

    function changeDate(newDate) {
        selectedDate = newDate; // [FIX 15] Update global variable before load
        if (typeof loadModule === 'function') {
            loadModule(`global_attendance.php?date=${newDate}`);
        } else {
            window.location.href = `global_attendance.php?date=${newDate}`;
        }
    }

    function navDate(days) {
        // [FIX 14, 15] Timezone-safe local date construction
        const getLocalISO = (dateObj) => {
            const y = dateObj.getFullYear();
            const m = String(dateObj.getMonth() + 1).padStart(2, '0');
            const d = String(dateObj.getDate()).padStart(2, '0');
            return `${y}-${m}-${d}`;
        };

        const parts = selectedDate.split('-').map(Number);
        const d = new Date(parts[0], parts[1] - 1, parts[2]);
        d.setDate(d.getDate() + days);
        const newDateStr = getLocalISO(d);
        
        // Prevent future date navigation
        const todayStr = getLocalISO(new Date());
        if (newDateStr > todayStr) return;
        
        changeDate(newDateStr);
    }

    function handleLogSearch(event) {
        clearTimeout(logSearchTimer);
        logSearchTimer = setTimeout(() => {
            currentLogPage = 1;
            refreshLogs();
        }, 500);
    }

    function clearLogSearch() {
        const input = document.getElementById('logSearchInput');
        if (input) {
            input.value = '';
            currentLogPage = 1;
            refreshLogs();
            input.focus();
        }
    }

    function refreshLogs(pageNum = null) {
        if (pageNum !== null) currentLogPage = pageNum;
        const tbody = document.getElementById('logsTableBody');
        const query = document.getElementById('logSearchInput')?.value || '';
        const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
        
        fetch(`global_attendance.php?ajax=1&action=fetch_logs&page=${currentLogPage}&q=${encodeURIComponent(query)}&date=${selectedDate}`, {
            method: 'GET',
            headers: { 'X-CSRF-Token': csrfToken }
        })
        .then(res => res.json())
        .then(res => {
             if (res.success && res.data) {
                 if (res.data.length === 0 && currentLogPage === 1) {
                     const emptyMsg = query ? `No matches found for "${escapeHtml(query)}"` : 'No scans recorded today.';
                     tbody.innerHTML = `<tr><td colspan="5" class="text-center py-4 text-muted">${emptyMsg}</td></tr>`;
                     document.getElementById('logsPagination').style.setProperty('display', 'none', 'important');
                     return;
                 }
                 let html = '';
                 res.data.forEach(log => {
                     const cTime = log.checkin_time ? formatTime(log.checkin_time) : '--';
                     const oTime = log.checkout_time ? formatTime(log.checkout_time) : '--';
                     let classInfo = escapeHtml(log.class_name);
                     if (log.program_name) classInfo += " / " + escapeHtml(log.program_name);
                     
                     let checkinBadge = `<span class='text-muted'>${cTime}</span>`;
                     if (cTime !== '--') {
                         if (log.status === 'late') {
                             checkinBadge = `<span class='badge bg-warning bg-opacity-10 text-warning fw-bold p-1 px-2 border border-warning border-opacity-25'><i class='fas fa-clock me-1'></i> ${cTime} (Late)</span>`;
                         } else {
                             checkinBadge = `<span class='badge bg-success bg-opacity-10 text-success fw-bold p-1 px-2'><i class='fas fa-sign-in-alt me-1'></i> ${cTime}</span>`;
                         }
                     }
                     
                     html += `<tr>
                        <td class="text-nowrap"><span class='fw-bold'>${escapeHtml(log.log_student_name || log.name)}</span><br><small class='text-muted'>${escapeHtml(log.log_roll_no || log.roll_no)}</small></td>
                        <td class="text-nowrap">
                            ${escapeHtml(log.class_name)}
                            ${log.program_name ? `<span class="text-muted"> / ${escapeHtml(log.program_name)}</span>` : ''}
                        </td>
                        <td class="text-nowrap">${checkinBadge}</td>
                        <td class="text-nowrap">${oTime !== '--' ? `<span class='badge bg-primary bg-opacity-10 text-primary fw-bold p-1 px-2'><i class='fas fa-sign-out-alt me-1'></i> ${oTime}</span>` : `<span class='text-muted'>${oTime}</span>`}</td>
                        <td><button type='button' class='btn btn-sm text-danger border-0 bg-transparent' data-global-attendance-action='delete-entry' data-id='${log.id}'><i class='fas fa-trash-alt'></i></button></td>
                     </tr>`;
                 });
                 if(tbody) tbody.innerHTML = html;
                 
                 // Render Pagination
                 if (res.pagination) {
                     renderLogsPagination(res.pagination);
                 }
             } else {
                 tbody.innerHTML = `<tr><td colspan="5" class="text-center py-4 text-danger">Error: ${res.message || 'Unauthorized'}</td></tr>`;
             }
        })
        .catch(err => {
            console.error(err);
            tbody.innerHTML = `<tr><td colspan="5" class="text-center py-4 text-danger">Network Error</td></tr>`;
        });
    }

    function renderLogsPagination(p) {
        const pagin = document.getElementById('logsPagination');
        if (!pagin) return;

        if (p.total_pages <= 1) {
            pagin.style.setProperty('display', 'none', 'important');
            return;
        }

        pagin.style.setProperty('display', 'flex', 'important');

        let startRange = p.offset + 1;
        let endRange = Math.min(p.offset + p.limit, p.total_records);

        let html = `
            <div class="text-muted small">
                Showing <b>${startRange}</b> to <b>${endRange}</b> of <b>${p.total_records}</b> entries
            </div>
            <nav>
                <ul class="pagination pagination-sm mb-0 gap-1">
                    <li class="page-item ${p.current_page <= 1 ? 'disabled' : ''}">
                        <a class="page-link rounded-2 border-0 shadow-none bg-white text-dark" href="#" data-global-attendance-action="refresh-logs-page" data-page="${p.current_page - 1}">
                            <i class="fas fa-chevron-left small"></i>
                        </a>
                    </li>`;

        let start_page = Math.max(1, p.current_page - 2);
        let end_page = Math.min(p.total_pages, p.current_page + 2);

        for (let i = start_page; i <= end_page; i++) {
            html += `
                <li class="page-item ${p.current_page == i ? 'active' : ''}">
                    <a class="page-link rounded-2 border-0 shadow-none ${p.current_page == i ? 'text-white' : 'bg-white text-dark'}" 
                       style="${p.current_page == i ? 'background-color: #0056b3 !important;' : ''}" 
                       href="#" data-global-attendance-action="refresh-logs-page" data-page="${i}">${i}</a>
                </li>`;
        }

        html += `
                    <li class="page-item ${p.current_page >= p.total_pages ? 'disabled' : ''}">
                        <a class="page-link rounded-2 border-0 shadow-none bg-white text-dark" href="#" data-global-attendance-action="refresh-logs-page" data-page="${p.current_page + 1}">
                            <i class="fas fa-chevron-right small"></i>
                        </a>
                    </li>
                </ul>
            </nav>`;

        pagin.innerHTML = html;
    }

    function formatTime(timeStr) {
        const [h, m] = timeStr.split(':');
        const hh = parseInt(h);
        const ampm = hh >= 12 ? 'PM' : 'AM';
        const h12 = hh % 12 || 12;
        return `${h12}:${m} ${ampm}`;
    }

    function escapeHtml(text) {
        if (!text) return '';
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }


    function deleteEntry(logId) {
        window.smartConfirm('Delete Record', 'Are you sure you want to delete this attendance log?', function() {
            executeDelete(logId);
        });
    }

    function executeDelete(logId) {
        const fd = new FormData();

        fd.append('action', 'delete_log');
        fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]').content);
        fd.append('log_id', logId);


        fetch('global_attendance.php?ajax=1', {
            method: 'POST',
            body: fd
        })
        .then(res => res.json())
        .then(data => {
            if(data.success) {
                if (typeof showToast !== 'undefined') showToast('Record deleted successfully.', 'success');
                refreshLogs();
                refreshStats(); // [FIX] Update cards immediately
            } else {
                if (typeof showToast !== 'undefined') showToast(data.message || 'Error deleting record.', 'danger');
            }
        });
    }
    
    var isProcessingQueue = false;
    var autoSendActive = <?= ($settings['auto_send_sms'] ?? 0) ?>;


    // Init Logs & Stats
    refreshLogs();
    refreshStats();
    
    // [FIX] Prevent multiple background loops when loadModule re-runs script
    if (window.globalScannerLogInterval) {
        clearInterval(window.globalScannerLogInterval);
    }
    if (window.smsBatchTimeout) {
        clearTimeout(window.smsBatchTimeout);
    }
    
    // Hard reset of global state on load to prevent orphan locks
    window.isSMSProcessing = false; 
    window.lastSmsSuccessToast = window.lastSmsSuccessToast || 0;
    window.lastSmsQueueFinish = window.lastSmsQueueFinish || 0;
    window.lastSmsActivity = Date.now();

    // Watchdog: If stuck for 30s, reset lock
    setInterval(() => {
        if (window.isSMSProcessing && (Date.now() - window.lastSmsActivity > 30000)) {
            console.warn("SMS Queue Watchdog: Resetting stuck lock.");
            window.isSMSProcessing = false;
        }
    }, 5000);

    window.globalScannerLogInterval = setInterval(() => {
        if(document.getElementById('logsTableBody')) {
            refreshLogs();
            refreshStats();
        } else {
            clearInterval(window.globalScannerLogInterval);
        }
    }, 10000);

    // [MODERN] Immediate Rescue Scan on load
    setTimeout(() => {
        console.log("Global Attendance: Performing initial sync check...");
        refreshStats();
    }, 1000);

    function refreshStats() {
        const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
        fetch(`global_attendance.php?ajax=1&action=fetch_stats&date=${selectedDate}`, {
            headers: { 'X-CSRF-Token': csrfToken }
        })
        .then(res => res.json())
        .then(data => {
            if (data.total !== undefined) {
                document.getElementById('stat-total').innerText = data.total;
                document.getElementById('stat-present').innerText = data.present;
                document.getElementById('stat-inprem').innerText = data.in_prem;
                document.getElementById('stat-absent').innerText = data.absent;

                if (document.getElementById('stat-pending-sms')) {
                    document.getElementById('stat-pending-sms').innerText = data.pending_sms || 0;
                    
                    // Update Auto Status Badge
                    const isAutoMode = (parseInt(data.auto_send_sms) === 1);
                    const badge = document.getElementById('autoSendBadge');
                    if(badge) badge.style.display = isAutoMode ? 'inline-block' : 'none';

                    if (data.pending_sms > 0) {
                        document.getElementById('smsQueueCol').style.setProperty('display', 'block', 'important');
                        
                        // Auto Trigger Logic: Added cooldown period after last finish to prevent race conditions
                        const diff = Date.now() - (window.lastSmsQueueFinish || 0);
                        const cooldownActive = (diff < 3000);
                        
                        if (isAutoMode && !window.isSMSProcessing && !cooldownActive) {
                            triggerAutoSms();
                        }
                    } else {
                        document.getElementById('smsQueueCol').style.setProperty('display', 'none', 'important');
                    }
                }
            }
        })
        .catch(err => {
            console.error(err);
            ['stat-total', 'stat-present', 'stat-inprem', 'stat-absent', 'stat-pending-sms'].forEach(id => {
                const el = document.getElementById(id);
                if (el) el.innerText = '!!';
            });
        });
    }

    function triggerAutoSms() {
        if (window.isSMSProcessing) return;
        window.isSMSProcessing = true;
        window.lastSmsActivity = Date.now();
        
        const btn = document.getElementById('btnProcessSms');
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin small me-1"></i> Auto-Sending...';
        }
        processSmsBatch(btn, true);
    }

    function processSmsQueue(event) {
        const msg = 'This will start processing pending messages in batches. It might take some time. Stay on this page until it completes. Continue?';
        window.smartConfirm('Broadcasting Start', msg, function() {
            executeSmsQueue(event);
        });
    }

    function executeSmsQueue(event) {
        if (window.isSMSProcessing) return;
        window.isSMSProcessing = true;
        window.lastSmsActivity = Date.now();
        const btn = event ? event.target.closest('button') : document.getElementById('btnProcessSms');
        
        // Initial feedback
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin small me-1"></i> Preparing...';
        }
        processSmsBatch(btn, false);
    }

    function processSmsBatch(btn, isAuto = false) {
        if (!document.getElementById('logsTableBody') && !document.getElementById('stat-pending-sms')) {
            console.log("Global Attendance: Background worker stopped - Module no longer active.");
            window.isSMSProcessing = false;
            return;
        }

        window.lastSmsActivity = Date.now();
        const fd = new FormData();
        fd.append('action', 'process_sms_queue');
        fd.append('source', 'attendance');
        const batchSize = <?php echo intval($settings['sms_batch_size'] ?? 10); ?>;
        fd.append('limit', batchSize);
        fd.append('csrf_token', window.currentCsrfToken || document.querySelector('meta[name="csrf-token"]').content);

        const remainingEl = document.getElementById('stat-pending-sms');
        
        if (btn && !isAuto) {
            btn.innerHTML = `<i class="fas fa-spinner fa-spin small me-1"></i> Sending (Batch of ${batchSize})...`;
        }

        fetch('sms_worker.php', {
            method: 'POST',
            body: fd
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                if (data.remaining > 0) {
                    if (remainingEl) remainingEl.innerText = data.remaining;
                    // Recursive batch: Reduced delay to 500ms (Issue: Sluggish batching feel)
                    window.smsBatchTimeout = setTimeout(() => processSmsBatch(btn, isAuto), <?php echo intval($settings['sms_batch_delay'] ?? 500); ?>);
                } else {
                    // [BUG FIX] Only show toast and reset lock if this instance is still valid
                    if (window.isSMSProcessing) {
                        const canToast = (data.processed > 0 || data.failed > 0) && (Date.now() - window.lastSmsSuccessToast > 5000);
                        if (canToast && typeof showToast !== 'undefined') {
                            showToast('All pending messages processed successfully!', 'success');
                            window.lastSmsSuccessToast = Date.now();
                        }
                        
                        window.isSMSProcessing = false;
                        window.lastSmsQueueFinish = Date.now();
                    }

                    if (btn) {
                        btn.disabled = false;
                        btn.innerHTML = '<i class="fas fa-play small me-1"></i> Send Now';
                    }

                    // Navigate to SMS debug page after manual send completes
                    // [CRITICAL FIX] Only redirect if the user is STILL on the attendance page.
                    if (!isAuto && typeof loadModule === 'function' && document.getElementById('logsTableBody')) {
                        loadModule('sms_debug.php', null, true);
                    } else if (document.getElementById('logsTableBody')) {
                        refreshStats();
                    }
                }
            } else {
                if (typeof showToast !== 'undefined') showToast('Error: ' + data.message, 'danger');
                window.isSMSProcessing = false;
                window.lastSmsQueueFinish = Date.now();
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-play small me-1"></i> Send Now';
                }
            }
        })
        .catch(err => {
            console.error(err);
            if (typeof showToast !== 'undefined') showToast('Network Error processing SMS queue.', 'danger');
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-play small me-1"></i> Send Now';
            }
            window.isSMSProcessing = false;
            window.lastSmsQueueFinish = Date.now();
        });
    }

    function searchStudents(query) {
        if(query.length < 1) {
            document.getElementById('manualSearchList').innerHTML = '<li class="list-group-item text-muted small py-3">Wait for typing...</li>';
            return;
        }
        // [FIX 9] Use Meta tag and POST to avoid GET exposure
        const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
        const fd = new FormData();
        fd.append('action', 'search_students');
        fd.append('query', query);
        
        fetch('global_attendance.php?ajax=1', {
            method: 'POST',
            body: fd,
            headers: { 'X-CSRF-Token': csrfToken }
        })
        .then(res => res.text())
        .then(html => {
            document.getElementById('manualSearchList').innerHTML = html;
        });
    }

    function sendAbsenceAlerts(event) {
        const absentCount = document.getElementById('stat-absent')?.innerText || '0';
        const msg = `This will bulk-mark <b>${absentCount}</b> remaining students as absent and send alerts. Proceed?`;
        window.smartConfirm('Mark Absences', msg, function() {
            executeAbsenceAlerts(event);
        });
    }

    function executeAbsenceAlerts(event) {

        const btn = event ? event.target.closest('button') : document.getElementById('btnMarkAbsences');

        const originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Sending...';

        const fd = new FormData();
        fd.append('action', 'send_absence_alerts');
        fd.append('csrf_token', window.currentCsrfToken || document.querySelector('meta[name="csrf-token"]').content);
        fd.append('date', selectedDate); // Pass selected date context
        fetch('global_attendance.php?ajax=1', { method: 'POST', body: fd })

        .then(res => res.json())
        .then(data => {
            if(data.success) {
                if (typeof showToast !== 'undefined') {
                    showToast(data.message || 'Success! ' + data.count + ' alerts sent.', 'success');
                } else {
                    alert(data.message || 'Success! ' + data.count + ' alerts sent.');
                }
            } else {
                if (typeof showToast !== 'undefined') {
                    showToast('Error: ' + data.message, 'danger');
                } else {
                    alert('Error: ' + data.message);
                }
            }
        })

        .finally(() => {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        });
    }

    // Camera Scanner Logic [FIX: Prevent Duplicate Feeds]
    window.html5QrCodeInstance = window.html5QrCodeInstance || null;
    var cameraModal = document.getElementById('cameraModal');

    if(cameraModal) {
        cameraModal.addEventListener('shown.bs.modal', function () {
            startCamera();
        });
        cameraModal.addEventListener('hidden.bs.modal', function () {
            stopCamera();
        });
    }

    async function startCamera() {
        if (typeof Html5Qrcode === 'undefined') {
            if (typeof showToast !== 'undefined') showToast('Scanner library not loaded.', 'warning');
            return;
        }

        // 1. Force stop and clear any existing instance first
        await stopCamera();
        
        // 2. Small delay to let hardware release
        await new Promise(r => setTimeout(r, 300));

        // 3. Double check container is empty
        const readerDiv = document.getElementById("reader");
        if (readerDiv) readerDiv.innerHTML = "";

        // 4. Initialize new instance
        window.html5QrCodeInstance = new Html5Qrcode("reader");
        const config = { fps: 15, qrbox: { width: 250, height: 250 }, aspectRatio: 1.0 };
        
        try {
            // Priority 1: Try Environment (Back)
            await window.html5QrCodeInstance.start({ facingMode: "environment" }, config, (decodedText) => {
                processScan(decodedText);
                if (typeof showToast !== 'undefined') showToast('Scanned: ' + decodedText, 'success');
            });
        } catch (err) {
            console.warn("Camera Environment Mode Failed:", err);
            try {
                // Priority 2: Try User (Front)
                await window.html5QrCodeInstance.start({ facingMode: "user" }, config, (decodedText) => {
                    processScan(decodedText);
                });
            } catch (err2) {
                console.warn("Camera User Mode Failed, attempting hardware discovery...", err2);
                try {
                    // Priority 3: Hardware Discovery (Get ANY camera ID)
                    const devices = await Html5Qrcode.getCameras();
                    if (devices && devices.length > 0) {
                        await window.html5QrCodeInstance.start(devices[0].id, config, (decodedText) => {
                            processScan(decodedText);
                        });
                    } else {
                        throw new Error("No hardware cameras detected by browser.");
                    }
                } catch (err3) {
                    console.error("Camera Master Failure:", err3);
                    let errorMsg = "Scanner Error: " + (err3.message || "Unknown hardware error");
                    if (err3.name === 'NotAllowedError') errorMsg = "Permission Denied: Allow camera in URL bar.";
                    if (typeof showToast !== 'undefined') showToast(errorMsg, 'danger');
                }
            }
        }
    }

    async function stopCamera() {
        if (window.html5QrCodeInstance) {
            try {
                if (window.html5QrCodeInstance.isScanning) {
                    await window.html5QrCodeInstance.stop();
                }
                await window.html5QrCodeInstance.clear();
            } catch (e) {
                console.warn("Stop Error:", e);
            }
            window.html5QrCodeInstance = null;
        }
        // Manual cleanup to be absolutely sure no video elements remain
        const readerDiv = document.getElementById("reader");
        if (readerDiv) readerDiv.innerHTML = "";
    }

    // [FIX 12] Handle Settings Form Save via JSON
    var sForm = document.getElementById('settingsForm');

    if (sForm) {
        sForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const fd = new FormData(this);
            fd.append('ajax', '1');
            fetch('global_attendance.php', {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    if (typeof showToast !== 'undefined') showToast(data.message, 'success');
                    else alert(data.message);
                    const modal = bootstrap.Modal.getInstance(document.getElementById('settingsModal'));
                    if (modal) modal.hide();
                    setTimeout(() => loadModule('global_attendance.php'), 300);
                } else {
                    if (typeof showToast !== 'undefined') showToast(data.message, 'danger');
                    else alert('Error: ' + data.message);
                }

            })
            .catch(err => {
                console.error(err);
                if (typeof showToast !== 'undefined') showToast('An error occurred while saving.', 'danger');
                else alert('An error occurred while saving.');
            });

        });
    }

</script>

<?php if (!$isAjax): ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php endif; ?>
