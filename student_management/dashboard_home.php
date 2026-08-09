<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/storage_helper.php');
require_once('../includes/license_helper.php');

// ENFORCE LICENSE
LicenseHelper::enforce();

if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

// Prevent student accounts from accessing this admin page
if (isset($_SESSION['role']) && $_SESSION['role'] === 'student' && !empty($_SESSION['student_id'])) {
    header("Location: student_portal.php");
    exit;
}
$isAjax = isset($_GET['ajax']);

if (!$isAjax) {
    if (!defined('APP_SHELL_LOADED')) {
          header("Location: index.php?module=dashboard_home.php");
          exit;
     }
}

// SECURITY CHECK: Ensure approved institution
$check = checkInstitutionApproval($conn);
if (!$check['approved']) {
    // Show Pending / Rejected Splash Screen
    echo '<div class="alert alert-warning m-4" role="alert">
            <h4 class="alert-heading"><i class="fas fa-clock me-2"></i>Account Pending</h4>
            <p>' . htmlspecialchars($check['message']) . '</p>
          </div>';
    exit;
}

$institution = $check['institution'];
$institution_id = $institution['id'];

// Access Restriction Setup
$user_role = strtolower($_SESSION['role'] ?? '');
$user_tech_id = (int)($_SESSION['technology_id'] ?? 0);
$is_restricted_role = in_array($user_role, ['teacher', 'staff', 'hod', 'coordinator']);

// 1. Total Students
$stu_sql = "SELECT COUNT(*) as total FROM students WHERE institution_id = ? AND status='active'";
$stu_params = [$institution_id];
$stu_types = "i";

if ($institution['active_session_id'] != -1) {
    $stu_sql .= " AND session_id = ?";
    $stu_params[] = $institution['active_session_id'];
    $stu_types .= "i";
}

if ($is_restricted_role && $user_tech_id > 0) {
    $stu_sql .= " AND technology_id = ?";
    $stu_params[] = $user_tech_id;
    $stu_types .= "i";
}

$stu_stmt = $conn->prepare($stu_sql);
// Dynamic Binding Compatibility Fix
if (!empty($stu_params)) {
   $bind_names = [];
   $bind_names[] = $stu_types;
   for ($i=0; $i<count($stu_params);$i++) {
       $bind_name = 'bind' . $i;
       $$bind_name = $stu_params[$i];
       $bind_names[] = &$$bind_name;
   }
   call_user_func_array(array($stu_stmt, 'bind_param'), $bind_names);
}
$stu_stmt->execute();
$total_students = $stu_stmt->get_result()->fetch_assoc()['total'];
$stu_stmt->close();

// 1b. New Admissions (This Month)
$new_adm_sql = "SELECT COUNT(*) as total FROM students WHERE institution_id = ? AND MONTH(enrollment_date) = MONTH(CURRENT_DATE()) AND YEAR(enrollment_date) = YEAR(CURRENT_DATE())";
$new_adm_params = [$institution_id];
$new_adm_types = "i";

if ($institution['active_session_id'] != -1) {
    $new_adm_sql .= " AND session_id = ?";
    $new_adm_params[] = $institution['active_session_id'];
    $new_adm_types .= "i";
}

$new_adm_stmt = $conn->prepare($new_adm_sql);
if (!empty($new_adm_params)) {
   $bind_names_na = [];
   $bind_names_na[] = $new_adm_types;
   for ($i=0; $i<count($new_adm_params);$i++) {
       $bind_name = 'bind_na' . $i;
       $$bind_name = $new_adm_params[$i];
       $bind_names_na[] = &$$bind_name;
   }
   call_user_func_array(array($new_adm_stmt, 'bind_param'), $bind_names_na);
}
$new_adm_stmt->execute();
$new_admissions = $new_adm_stmt->get_result()->fetch_assoc()['total'] ?? 0;
$new_adm_stmt->close();

// 1c. Total Students for Plan Usage (Ignored Session Filter - Correct)
$plan_limit_sql = "SELECT COUNT(*) as total FROM students WHERE institution_id = ? AND status='active'";
$plan_limit_stmt = $conn->prepare($plan_limit_sql);
$plan_limit_stmt->bind_param("i", $institution_id);
$plan_limit_stmt->execute();
$total_students_plan = $plan_limit_stmt->get_result()->fetch_assoc()['total'] ?? 0;
$plan_limit_stmt->close();

// 1d. Subject Count (Active)
$sub_count_sql = "SELECT COUNT(*) as total FROM subjects WHERE institution_id = ?";
$sub_stmt = $conn->prepare($sub_count_sql);
$sub_stmt->bind_param("i", $institution_id);
$sub_stmt->execute();
$total_subjects = $sub_stmt->get_result()->fetch_assoc()['total'] ?? 0;
$sub_stmt->close();

// 1e. Teacher Count (Active)
$tch_count_sql = "SELECT COUNT(*) as total FROM users WHERE institution_id = ? AND (role = 'teacher' OR role = 'staff')";
$tch_stmt = $conn->prepare($tch_count_sql);
$tch_stmt->bind_param("i", $institution_id);
$tch_stmt->execute();
$total_teachers = $tch_stmt->get_result()->fetch_assoc()['total'] ?? 0;
$tch_stmt->close();

// 2. Global Attendance Today (Card Scanning)
$today = date('Y-m-d');
$att_sql = "SELECT 
    COUNT(*) as total_marked,
    SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) as present,
    SUM(CASE WHEN a.status='absent' THEN 1 ELSE 0 END) as absent,
    SUM(CASE WHEN a.status='late' THEN 1 ELSE 0 END) as late
    FROM global_attendance a
    JOIN students s ON a.student_id = s.id
    WHERE s.institution_id = ? AND a.att_date = ?";

$att_params = [$institution_id, $today];
$att_types = "is";

if ($institution['active_session_id'] != -1) {
    $att_sql .= " AND s.session_id = ?";
    $att_params[] = $institution['active_session_id'];
    $att_types .= "i";
}

$att_stmt = $conn->prepare($att_sql);
if (!empty($att_params)) {
   $bind_names_att = [];
   $bind_names_att[] = $att_types;
   for ($i=0; $i<count($att_params);$i++) {
       $bind_name = 'bind_att' . $i;
       $$bind_name = $att_params[$i];
       $bind_names_att[] = &$$bind_name;
   }
   call_user_func_array(array($att_stmt, 'bind_param'), $bind_names_att);
}
$att_stmt->execute();
$att_stats = $att_stmt->get_result()->fetch_assoc();
$att_stmt->close();


// 3. Quizzes Stats
$quiz_sql = "SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN NOW() BETWEEN start_time AND end_time THEN 1 ELSE 0 END) as active
    FROM quizzes 
    WHERE institution_id = ?";

$quiz_params = [$institution_id];
$quiz_types = "i";

if ($is_restricted_role && $user_tech_id > 0) {
    $quiz_sql .= " AND technology_id = ?";
    $quiz_params[] = $user_tech_id;
    $quiz_types .= "i";
}

// Filter by Active Session
if ($institution['active_session_id'] != -1) {
    $quiz_sql .= " AND session_id = ?";
    $quiz_params[] = $institution['active_session_id'];
    $quiz_types .= "i";
}

$quiz_stmt = $conn->prepare($quiz_sql);
// Dynamic Binding Compatibility Fix
if (!empty($quiz_params)) {
   $bind_names_q = [];
   $bind_names_q[] = $quiz_types;
   for ($i=0; $i<count($quiz_params);$i++) {
       $bind_name = 'bind_q' . $i;
       $$bind_name = $quiz_params[$i];
       $bind_names_q[] = &$$bind_name;
   }
   call_user_func_array(array($quiz_stmt, 'bind_param'), $bind_names_q);
}
$quiz_stmt->execute();
$quiz_stats = $quiz_stmt->get_result()->fetch_assoc();
$quiz_stmt->close();

// 4. Homework Stats
$hw_sql = "SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN due_date >= CURDATE() THEN 1 ELSE 0 END) as active
    FROM homework 
    WHERE institution_id = ?";

$hw_params = [$institution_id];
$hw_types = "i";

if ($is_restricted_role && $user_tech_id > 0) {
    $hw_sql .= " AND technology_id = ?";
    $hw_params[] = $user_tech_id;
    $hw_types .= "i";
}

// Filter by Active Session
if ($institution['active_session_id'] != -1) {
    $hw_sql .= " AND session_id = ?";
    $hw_params[] = $institution['active_session_id'];
    $hw_types .= "i";
}

$hw_stmt = $conn->prepare($hw_sql);
// Dynamic Binding Compatibility Fix
if (!empty($hw_params)) {
   $bind_names_hw = [];
   $bind_names_hw[] = $hw_types;
   for ($i=0; $i<count($hw_params);$i++) {
       $bind_name = 'bind_hw' . $i;
       $$bind_name = $hw_params[$i];
       $bind_names_hw[] = &$$bind_name;
   }
   call_user_func_array(array($hw_stmt, 'bind_param'), $bind_names_hw);
}
$hw_stmt->execute();
$hw_stats = $hw_stmt->get_result()->fetch_assoc();
$hw_stmt->close();

// 4b. Online Classes Stats
$oc_today_sql = "SELECT oc.*, s.subject_name, u.name as teacher_name FROM online_classes oc 
                 LEFT JOIN subjects s ON oc.subject_id = s.id 
                 LEFT JOIN users u ON oc.created_by = u.id
                 WHERE oc.institution_id = ? AND oc.class_date = CURDATE()
                 ORDER BY oc.start_time ASC";
$oc_today_stmt = $conn->prepare($oc_today_sql);
$oc_today_stmt->bind_param("i", $institution_id);
$oc_today_stmt->execute();
$oc_res = $oc_today_stmt->get_result();
$online_classes_today_list = [];
while($row = $oc_res->fetch_assoc()) $online_classes_today_list[] = $row;
$online_classes_today = count($online_classes_today_list);
$oc_today_stmt->close();


// 5. Recent Announcements - Filtered by Role
$announcements = [];
$role = $_SESSION['role'] ?? 'teacher';

if ($role === 'owner' || $role === 'admin' || $role === 'institution_admin') {
    // Owner/Admin sees EVERYTHING
    $ann_sql = "SELECT * FROM announcements WHERE institution_id = ? ORDER BY created_at DESC LIMIT 3";
    $ann_stmt = $conn->prepare($ann_sql);
    $ann_stmt->bind_param("i", $institution_id);
} else {
    // Teachers only see 'teachers' + 'all' audience
    $ann_sql = "SELECT * FROM announcements WHERE institution_id = ? AND (audience = 'teachers' OR audience = 'all') ORDER BY created_at DESC LIMIT 3";
    $ann_stmt = $conn->prepare($ann_sql);
    $ann_stmt->bind_param("i", $institution_id);
}

$ann_stmt->execute();
$res = $ann_stmt->get_result();
while($row = $res->fetch_assoc()) $announcements[] = $row;
$ann_stmt->close();

// 6. Financial Health (Suggestion 1)
$rev_stmt = $conn->prepare("SELECT SUM(amount) as total FROM fee_payments WHERE institution_id = ? AND MONTH(payment_date) = MONTH(CURRENT_DATE()) AND YEAR(payment_date) = YEAR(CURRENT_DATE())");
$rev_stmt->bind_param("i", $institution_id);
$rev_stmt->execute();
$monthly_revenue = $rev_stmt->get_result()->fetch_assoc()['total'] ?? 0;
$rev_stmt->close();

$due_stmt = $conn->prepare("SELECT SUM(total_amount - paid_amount) as total FROM fee_invoices WHERE institution_id = ? AND status != 'paid'");
$due_stmt->bind_param("i", $institution_id);
$due_stmt->execute();
$pending_dues = $due_stmt->get_result()->fetch_assoc()['total'] ?? 0;
$due_stmt->close();

// 7. Messaging Health (Suggestion 2)
$msg_stmt = $conn->prepare("SELECT 
    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
    SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed,
    SUM(CASE WHEN status = 'sent' AND DATE(processed_at) = CURDATE() THEN 1 ELSE 0 END) as sent,
    MAX(processed_at) as last_processed
    FROM sms_queue WHERE institution_id = ?");
$msg_stmt->bind_param("i", $institution_id);
$msg_stmt->execute();
$msg_health = $msg_stmt->get_result()->fetch_assoc();
$msg_stmt->close();

// 8. Frequent Absentees (Suggestion 3)
$active_sess = intval($institution['active_session_id'] ?? -1);
if ($active_sess <= 0) $active_sess = -1;
$abs_stmt = $conn->prepare("SELECT s.name, COUNT(*) as absent_count 
    FROM global_attendance a 
    JOIN students s ON a.student_id = s.id 
    WHERE a.institution_id = ? AND a.status = 'absent' AND a.att_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) 
    AND (? = -1 OR s.session_id = ?)
    " . ($is_restricted_role && $user_tech_id > 0 ? " AND s.technology_id = $user_tech_id" : "") . "
    GROUP BY a.student_id 
    ORDER BY absent_count DESC LIMIT 5");
$abs_stmt->bind_param("iii", $institution_id, $active_sess, $active_sess);
$abs_stmt->execute();
$frequent_absentees = $abs_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$abs_stmt->close();

// 9. Activity Pulse (Unified with API)
$pulse_query = "(SELECT 'attendance' as type, CONCAT(s.name, ' (', s.class_name, COALESCE(CONCAT(' - ', t.name), ''), ')') as title, CONCAT('scanned in [', COALESCE(a.status, 'Gate'), ']') as action, CONCAT(a.att_date, ' ', a.checkin_time) as ts 
    FROM global_attendance a 
    JOIN students s ON a.student_id = s.id 
    LEFT JOIN technologies t ON s.technology_id = t.id
    WHERE a.institution_id = ? AND a.checkin_time IS NOT NULL AND (? = -1 OR s.session_id = ?)
    " . ($is_restricted_role && $user_tech_id > 0 ? " AND s.technology_id = $user_tech_id" : "") . ")
    UNION ALL
    (SELECT 'attendance' as type, CONCAT(s.name, ' (', s.class_name, COALESCE(CONCAT(' - ', t.name), ''), ')') as title, CONCAT('marked [', a.status, '] for subject') as action, CONCAT(a.date, ' ', a.check_in_time) as ts 
    FROM attendance a 
    JOIN students s ON a.student_id = s.id 
    LEFT JOIN technologies t ON s.technology_id = t.id
    WHERE a.institution_id = ? AND a.check_in_time IS NOT NULL AND (? = -1 OR s.session_id = ?)
    " . ($is_restricted_role && $user_tech_id > 0 ? " AND s.technology_id = $user_tech_id" : "") . ")
    UNION ALL
    (SELECT 'quiz' as type, CONCAT(s.name, ' (', s.class_name, COALESCE(CONCAT(' - ', t.name), ''), ')') as title, CONCAT('submitted quiz: ', q.title) as action, qa.end_time as ts 
    FROM quiz_attempts qa 
    JOIN students s ON qa.student_id = s.id 
    LEFT JOIN technologies t ON s.technology_id = t.id
    JOIN quizzes q ON qa.quiz_id = q.id 
    WHERE qa.status = 'completed' AND q.institution_id = ? AND (? = -1 OR s.session_id = ?)
    " . ($is_restricted_role && $user_tech_id > 0 ? " AND s.technology_id = $user_tech_id" : "") . ")
    UNION ALL
    (SELECT 'fee' as type, CONCAT(s.name, ' (', s.class_name, COALESCE(CONCAT(' - ', t.name), ''), ')') as title, CONCAT('paid ', FORMAT(fp.amount, 0), ' fee') as action, fp.payment_date as ts 
    FROM fee_payments fp 
    JOIN students s ON fp.student_id = s.id 
    LEFT JOIN technologies t ON s.technology_id = t.id
    WHERE fp.institution_id = ? AND (? = -1 OR s.session_id = ?)
    " . ($is_restricted_role && $user_tech_id > 0 ? " AND s.technology_id = $user_tech_id" : "") . ")
    UNION ALL
    (SELECT 'homework' as type, CONCAT(s.name, ' (', s.class_name, COALESCE(CONCAT(' - ', t.name), ''), ')') as title, CONCAT('submitted homework: ', h.title) as action, hs.submitted_at as ts 
    FROM homework_submissions hs 
    JOIN students s ON hs.student_id = s.id 
    LEFT JOIN technologies t ON s.technology_id = t.id
    JOIN homework h ON hs.homework_id = h.id 
    WHERE h.institution_id = ? AND (? = -1 OR s.session_id = ?)
    " . ($is_restricted_role && $user_tech_id > 0 ? " AND s.technology_id = $user_tech_id" : "") . ")
    ORDER BY ts DESC LIMIT 10";

$pulse_stmt = $conn->prepare($pulse_query);
// Bind institution_id AND session_id (each used with ? = -1)
$pulse_stmt->bind_param("iiiiiiiiiiiiiii", 
    $institution_id, $active_sess, $active_sess,
    $institution_id, $active_sess, $active_sess,
    $institution_id, $active_sess, $active_sess,
    $institution_id, $active_sess, $active_sess,
    $institution_id, $active_sess, $active_sess
);
$pulse_stmt->execute();
$activity_pulse = $pulse_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$pulse_stmt->close();

// 5. Last 7 Days Attendance Chart Data
$chart_dates = [];
// Initialize last 7 days with 0
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $chart_dates[$d] = 0; // Default present count
}

$chart_query = "SELECT 
    a.att_date as date, 
    COUNT(DISTINCT a.student_id) as present_count
    FROM global_attendance a 
    JOIN students s ON a.student_id = s.id 
    WHERE s.institution_id = ?
    AND a.att_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
    AND a.status = 'present'";
    
$chart_params = [$institution_id];
$chart_types = "i";

if ($institution['active_session_id'] != -1) {
    $chart_query .= " AND s.session_id = ?";
    $chart_params[] = $institution['active_session_id'];
    $chart_types .= "i";
}

$chart_query .= " GROUP BY a.att_date";

$chart_stmt = $conn->prepare($chart_query);
// Dynamic Binding Compatibility Fix
if (!empty($chart_params)) {
   $bind_names_c = [];
   $bind_names_c[] = $chart_types;
   for ($i=0; $i<count($chart_params);$i++) {
       $bind_name = 'bind_c' . $i;
       $$bind_name = $chart_params[$i];
       $bind_names_c[] = &$$bind_name;
   }
   call_user_func_array(array($chart_stmt, 'bind_param'), $bind_names_c);
}
if ($chart_stmt->execute()) {
    $res = $chart_stmt->get_result();
    while($row = $res->fetch_assoc()) {
        $chart_dates[$row['date']] = $row['present_count'];
    }
}
$chart_stmt->close();

// Prepare for JS
$js_labels = json_encode(array_map(function($d){ return date('D', strtotime($d)); }, array_keys($chart_dates)));
$js_data = json_encode(array_values($chart_dates));
// Fetch license data + plan info here before output
$license_data     = LicenseHelper::getLicenseData();
$license_username = $license_data['envato_username'] ?? 'Verified System';
$license_time     = isset($license_data['timestamp']) ? date('M d, H:i', $license_data['timestamp']) : 'N/A';

$current_plan_slug  = 'unlimited';
$current_plan_limit = 999999;
$plan_stmt = $conn->prepare("SELECT student_limit FROM plans WHERE slug = ?");
if ($plan_stmt) {
    $plan_stmt->bind_param("s", $current_plan_slug);
    $plan_stmt->execute();
    $p_res = $plan_stmt->get_result();
    if ($p_row = $p_res->fetch_assoc()) { $current_plan_limit = $p_row['student_limit']; }
    $plan_stmt->close();
}
$plan_usage_percent = ($current_plan_limit > 0) ? min(($total_students_plan / $current_plan_limit) * 100, 100) : 0;

$storage_used    = getInstitutionStorageUsage($conn, $institution_id);
$storage_limit   = getStorageLimit($current_plan_slug);
$storage_percent = ($storage_limit > 0) ? min(($storage_used / $storage_limit) * 100, 100) : 0;
if (!function_exists('formatBytes')) {
    function formatBytes($bytes, $precision = 1) {
        $units = ['B','KB','MB','GB','TB'];
        $bytes = max($bytes, 0);
        $pow   = min(floor(($bytes ? log($bytes) : 0) / log(1024)), count($units) - 1);
        return round($bytes / pow(1024, $pow), $precision) . ' ' . $units[$pow];
    }
}

$total_fin = floatval($monthly_revenue) + floatval($pending_dues);
$rev_per   = ($total_fin > 0) ? ($monthly_revenue / $total_fin) * 100 : 0;

$worker_alive = false;
if (!empty($msg_health['last_processed'])) {
    $lp_ts = strtotime($msg_health['last_processed']);
    if ($lp_ts !== false && (time() - $lp_ts < 300)) $worker_alive = true;
}

$d_month         = date('F');
$d_year          = date('Y');
$d_days_in_month = date('t');
$d_first_day     = date('N', strtotime(date('Y-m-01')));
$d_today         = date('j');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard</title>
    <?php if (!$isAjax): ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <?php endif; ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root{--primary:#4b49ac;--primary-dark:#292780;--primary-light:#eef0ff;--accent:#22c55e;--danger:#ef4444;--warning:#f59e0b;--info:#3b82f6;--bg:#f5f7fa;--surface:#ffffff;--border:#eef2f6;--border-soft:#f0f4f8;--text-primary:#1e293b;--text-muted:#64748b;--text-faint:#94a3b8;--radius-sm:8px;--radius:16px;--radius-lg:20px;--shadow:0 10px 30px rgba(0,0,0,0.06);--shadow-hover:0 16px 40px rgba(0,0,0,0.11);--font:'Plus Jakarta Sans', system-ui, sans-serif;--t:all .25s ease}
        h1, h2, h3, h4, h5, h6, p, span, a, b, button, input, select, textarea, label {
            font-family: 'Plus Jakarta Sans', sans-serif !important;
        }

        [class^="ti-"], [class*=" ti-"], .ti { font-family: 'tabler-icons' !important; }
        [class^="fa-"], [class*=" fa-"], .fas, .far, .fab, .fa { font-family: 'Font Awesome 6 Free' !important; font-weight: 900 !important; }
        body{background:var(--bg);color:var(--text-primary);font-size:14px;line-height:1.6}
        a{text-decoration:none;color:inherit}
        .db-wrap{padding:24px}
        /* Welcome */
        .welcome-banner{background:linear-gradient(135deg,var(--primary) 0%,var(--primary-dark) 100%);border-radius:var(--radius-lg);padding:2.5rem 3rem;margin-bottom:2rem;position:relative;overflow:hidden;display:flex;align-items:center;justify-content:space-between;gap:1rem}
        .welcome-pattern{position:absolute;inset:0;background-image:radial-gradient(rgba(255,255,255,.15) 1px,transparent 1px);background-size:20px 20px;pointer-events:none}
        .welcome-text{position:relative;z-index:1}
        .welcome-title{font-size:1.9rem;font-weight:600;color:#fff;line-height:1.2;margin-bottom:.4rem}
        .welcome-subtitle{font-size:1rem;color:rgba(255,255,255,.6)}
        .date-pill{position:relative;z-index:1;display:inline-flex;align-items:center;gap:.5rem;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.25);border-radius:999px;padding:.5rem 1.25rem;color:#fff;font-weight:500;font-size:.9rem;white-space:nowrap}
        .date-pill i{color:#7dd3fc}
        /* Grids */
        .grid-4{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:1.25rem;margin-bottom:2rem}
        .grid-3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:1.25rem;margin-bottom:2rem}
        .grid-main{display:grid;grid-template-columns:minmax(0,1fr) 380px;gap:1.25rem;align-items:start}
        /* Card */
        .db-card{background:var(--surface);border-radius:var(--radius);box-shadow:var(--shadow);padding:1.5rem;transition:var(--t);height:100%;min-width:0}
        .db-card:hover{box-shadow:var(--shadow-hover)}
        /* Stat cards */
        .stat-card{display:flex;flex-direction:column}
        .stat-top{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:1rem}
        .stat-label{font-size:.7rem;font-weight:600;text-transform:uppercase;letter-spacing:.06em;color:var(--text-muted);margin-bottom:.35rem}
        .stat-value{font-size:1.9rem;font-weight:500;color:var(--text-primary);line-height:1}
        .stat-value .sub{font-size:1rem;color:var(--text-muted);font-weight:500}
        .stat-badge{font-size:.72rem;font-weight:600;margin-top:.5rem;display:flex;align-items:center;gap:.3rem}
        .stat-badge.success{color:var(--accent)}.stat-badge.info{color:var(--info)}.stat-badge.muted{color:var(--text-muted)}
        .stat-icon{width:52px;height:52px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:1.3rem;flex-shrink:0}
        .icon-blue{background:rgba(75,73,172,.1);color:var(--primary)}.icon-green{background:rgba(34,197,94,.1);color:#16a34a}.icon-info{background:rgba(59,130,246,.1);color:var(--info)}
        .stat-footer{display:flex;border-top:1px solid var(--border-soft);padding-top:.85rem;margin-top:auto}
        .stat-fcell{flex:1;text-align:center}
        .stat-fcell:not(:last-child){border-right:1px solid var(--border-soft)}
        .stat-flabel{display:block;font-size:.62rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--text-faint);margin-bottom:.2rem}
        .stat-fval{font-weight:700;font-size:.95rem;color:var(--text-primary)}
        .stat-fval.danger{color:var(--danger)}.stat-fval.warning{color:var(--warning)}
        /* Identity card */
        .identity-card{background:linear-gradient(135deg,#1e293b 0%,#0f172a 100%);border-radius:var(--radius);box-shadow:var(--shadow);padding:1.25rem;position:relative;overflow:hidden;cursor:pointer;transition:var(--t);height:100%}
        .identity-card:hover{box-shadow:var(--shadow-hover);transform:translateY(-1px)}
        .id-label{font-size:.65rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:rgba(255,255,255,.5);margin-bottom:.3rem}
        .id-name{font-size:1.15rem;font-weight:600;color:#fff;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:160px}
        .id-icon{width:36px;height:36px;border-radius:10px;background:linear-gradient(135deg,#6366f1,#8b5cf6);display:flex;align-items:center;justify-content:center;color:#fff;font-size:.95rem;flex-shrink:0}
        .id-top{display:flex;justify-content:space-between;align-items:flex-start}
        .id-badges{display:flex;align-items:center;gap:.5rem;margin-top:.75rem;flex-wrap:wrap}
        .id-pill{font-size:.65rem;font-weight:700;padding:.25rem .6rem;border-radius:999px;background:rgba(34,197,94,.18);color:#4ade80;border:1px solid rgba(34,197,94,.35);display:inline-flex;align-items:center;gap:.3rem}
        .id-time{font-size:.68rem;color:rgba(255,255,255,.45);display:inline-flex;align-items:center;gap:.25rem}
        .id-stats{border-top:1px solid rgba(255,255,255,.08);margin-top:.75rem;padding-top:.75rem}
        .id-srow{display:flex;justify-content:space-between;align-items:center;margin-bottom:.3rem}
        .id-skey{font-size:.6rem;font-weight:700;text-transform:uppercase;color:rgba(255,255,255,.4)}
        .id-sval{font-size:.72rem;font-weight:700;color:#fff}
        .id-sval span{color:rgba(255,255,255,.4)}
        .id-prog{height:4px;background:rgba(255,255,255,.1);border-radius:4px;overflow:hidden;margin-bottom:.6rem}
        .id-prog-bar{height:100%;border-radius:4px;transition:width .4s ease}
        .id-crown{position:absolute;bottom:-1.5rem;right:-1.5rem;font-size:6rem;color:rgba(255,255,255,.04);pointer-events:none}
        /* Insight cards */
        .ins-top{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:1rem}
        .ins-label{font-size:.7rem;font-weight:600;text-transform:uppercase;letter-spacing:.06em;color:var(--text-muted);margin-bottom:.35rem}
        .ins-value{font-size:1.7rem;font-weight:500;color:var(--text-primary)}
        .ins-sub{font-size:.78rem;font-weight:600;color:var(--accent);margin-top:.4rem}
        .ins-footer{border-top:1px solid var(--border-soft);padding-top:.85rem;margin-top:auto}
        .ins-row{display:flex;justify-content:space-between;align-items:center;margin-bottom:.4rem}
        .ins-key{font-size:.68rem;font-weight:600;color:var(--text-muted)}
        .ins-danger{font-weight:600;color:var(--danger)}
        .db-prog{height:5px;background:var(--border-soft);border-radius:999px;overflow:hidden;margin-top:.35rem}
        .db-prog-bar{height:100%;border-radius:999px;background:var(--accent);transition:width .4s ease}
        .db-prog-bar.info{background:var(--info)}.db-prog-bar.warning{background:var(--warning)}
        .worker-badge{display:inline-flex;align-items:center;gap:.3rem;font-size:.65rem;font-weight:700;padding:.25rem .65rem;border-radius:999px}
        .worker-badge.active{background:rgba(34,197,94,.12);color:#16a34a}.worker-badge.idle{background:rgba(245,158,11,.12);color:#b45309}
        .absentee-row{display:flex;justify-content:space-between;align-items:center;background:var(--border-soft);border-radius:var(--radius-sm);padding:.5rem .85rem;margin-bottom:.45rem}
        .absentee-name{font-size:.82rem;font-weight:600;color:var(--text-primary);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:150px}
        .absentee-count{font-size:.7rem;font-weight:700;padding:.2rem .6rem;border-radius:999px;background:rgba(239,68,68,.1);color:var(--danger)}
        /* Section headers */
        .section-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:1.25rem}
        .section-title{font-size:1rem;font-weight:700;color:var(--text-primary)}
        .btn-view-all{font-size:.75rem;font-weight:700;padding:.35rem 1rem;border-radius:999px;border:none;background:var(--primary-light);color:var(--primary);cursor:pointer;transition:var(--t)}
        .btn-view-all:hover{background:var(--primary);color:#fff}
        /* Quick actions */
        .actions-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.85rem}
        .action-btn{background:var(--surface);border:1.5px solid var(--border);border-radius:12px;padding:1.25rem 1rem;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:.65rem;font-size:.8rem;font-weight:700;color:var(--text-muted);cursor:pointer;transition:var(--t);text-decoration:none}
        .action-btn i{font-size:1.6rem}
        .action-btn:hover{border-color:var(--primary);color:var(--primary);background:var(--primary-light);transform:translateY(-2px);box-shadow:0 6px 20px rgba(75,73,172,.12)}
        /* Chart */
        .chart-grid{display:grid;grid-template-columns:minmax(0,1fr) 220px;gap:1.5rem;align-items:start;margin-top:2rem;padding-top:1.5rem;border-top:1px solid var(--border-soft)}
        .chart-wrap{height:280px;position:relative}
        .chart-legend{display:flex;justify-content:center;gap:1rem;margin-top:.85rem;flex-wrap:wrap}
        .legend-item{display:flex;align-items:center;gap:.35rem;font-size:.75rem;color:var(--text-muted)}
        .legend-dot{width:9px;height:9px;border-radius:50%}
        /* Notice board */
        .notice-list{display:flex;flex-direction:column;gap:.85rem}
        .notice-item{display:flex;gap:.85rem;align-items:flex-start;padding:.85rem 1rem;background:var(--border-soft);border-radius:12px;border:1px solid transparent;cursor:pointer;transition:var(--t)}
        .notice-item:hover{background:var(--surface);border-color:var(--primary);box-shadow:0 5px 15px rgba(0,0,0,.05);transform:translateY(-2px)}
        .notice-icon{width:40px;height:40px;border-radius:50%;background:var(--surface);color:var(--info);display:flex;align-items:center;justify-content:center;flex-shrink:0;box-shadow:0 2px 8px rgba(0,0,0,.04)}
        .notice-body{flex:1;min-width:0}
        .notice-meta{display:flex;justify-content:space-between;align-items:center;margin-bottom:.25rem}
        .notice-title-text{font-size:.82rem;font-weight:700;color:var(--text-primary);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:200px}
        .notice-date{font-size:.72rem;color:var(--text-faint);flex-shrink:0}
        .notice-msg{font-size:.78rem;color:var(--text-muted);display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;word-break:break-word;overflow-wrap:anywhere}
        /* Pulse timeline */
        .pulse-timeline{position:relative;padding-left:28px}
        .pulse-timeline::before{content:'';position:absolute;left:9px;top:0;bottom:0;width:2px;background:var(--border)}
        .pulse-item{position:relative;padding-bottom:1.25rem}
        .pulse-item:last-child{padding-bottom:0}
        .pulse-dot{position:absolute;left:-23px;top:5px;width:12px;height:12px;border-radius:50%;background:var(--text-faint);border:2px solid var(--surface);box-shadow:0 0 0 3px var(--surface);z-index:1}
        .pulse-dot.attendance{background:#10b981}.pulse-dot.quiz{background:var(--primary)}.pulse-dot.fee{background:var(--accent)}.pulse-dot.homework{background:#a78bfa}
        .pulse-content{background:var(--border-soft);border-radius:12px;padding:.7rem .9rem;border:1px solid transparent;transition:var(--t)}
        .pulse-content:hover{background:var(--surface);border-color:var(--primary);box-shadow:0 4px 12px rgba(0,0,0,.06)}
        .pulse-row{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:.2rem}
        .pulse-name{font-size:.8rem;font-weight:700;color:var(--text-primary);margin-right:.5rem;word-break:break-word}
        .pulse-time{font-size:.62rem;color:var(--text-faint);flex-shrink:0}
        .pulse-action{font-size:.7rem;color:var(--text-muted)}
        .live-badge{display:inline-flex;align-items:center;gap:.35rem;font-size:.65rem;font-weight:700;padding:.25rem .65rem;border-radius:999px;background:rgba(34,197,94,.1);color:#16a34a}
        .live-dot{width:8px;height:8px;border-radius:50%;background:#22c55e;animation:pulse-anim 1.5s infinite}
        @keyframes pulse-anim{0%,100%{opacity:1;transform:scale(1)}50%{opacity:.4;transform:scale(.85)}}
        /* System overview */
        .sys-item{display:flex;justify-content:space-between;align-items:center;padding:.85rem .5rem;border-bottom:1px solid var(--border-soft);border:1px solid transparent;border-radius:var(--radius-sm);cursor:pointer;transition:var(--t);margin-bottom:4px}
        .sys-item:hover{background:var(--surface);border-color:var(--primary);box-shadow:0 4px 12px rgba(0,0,0,.05);transform:translateY(-1px)}
        .sys-left{display:flex;align-items:center;gap:.85rem}
        .sys-avatar{width:38px;height:38px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.95rem;flex-shrink:0}
        .sys-info h6{font-size:.88rem;font-weight:700;margin-bottom:.1rem}
        .sys-info small{font-size:.72rem;color:var(--text-muted)}
        .sys-tag{font-size:.68rem;font-weight:700;padding:.2rem .7rem;border-radius:999px;background:var(--border-soft);color:var(--text-muted)}
        /* Calendar */
        .cal-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:.85rem;font-size:.9rem;font-weight:700}
        .cal-today-badge{font-size:.72rem;font-weight:700;padding:.2rem .6rem;border-radius:999px;background:var(--primary-light);color:var(--primary)}
        .cal-days-header{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));text-align:center;margin-bottom:.35rem}
        .cal-day-name{font-size:.68rem;font-weight:700;color:var(--text-faint)}
        .cal-grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:2px}
        .cal-cell{aspect-ratio:1;display:flex;align-items:center;justify-content:center}
        .cal-num{width:28px;height:28px;display:flex;align-items:center;justify-content:center;border-radius:50%;font-size:.78rem;font-weight:500;color:var(--text-primary)}
        .cal-num.today{background:var(--primary);color:#fff;font-weight:700;box-shadow:0 2px 8px rgba(75,73,172,.35)}
        /* Help box */
        .help-box{margin-top:1.5rem;padding:1.5rem;border-radius:var(--radius);background:var(--border-soft);border:2px dashed var(--border);text-align:center}
        .help-box i{font-size:2rem;color:var(--text-faint);margin-bottom:.75rem;display:block}
        .help-box h6{font-size:.9rem;font-weight:700;margin-bottom:.4rem}
        .help-box p{font-size:.78rem;color:var(--text-muted);margin-bottom:.85rem}
        .help-btn{display:inline-flex;align-items:center;padding:.45rem 1.25rem;border-radius:999px;border:1.5px solid var(--text-primary);background:transparent;font-size:.78rem;font-weight:700;color:var(--text-primary);text-decoration:none;transition:var(--t)}
        .help-btn:hover{background:var(--text-primary);color:#fff}
        .sec-divider{margin-top:2rem;padding-top:1.75rem;border-top:1px solid var(--border-soft)}
        .empty-state{text-align:center;padding:1.5rem;background:var(--border-soft);border-radius:var(--radius-sm);font-size:.82rem;color:var(--text-muted)}
        /* Modal */
        .db-modal-overlay{display:none;position:fixed;inset:0;background:rgba(15,23,42,.6);backdrop-filter:blur(4px);z-index:9000;align-items:center;justify-content:center}
        .db-modal-overlay.open{display:flex}
        .db-modal{background:var(--surface);border-radius:var(--radius-lg);box-shadow:0 30px 80px rgba(0,0,0,.25);overflow:hidden;width:100%;max-width:680px;display:flex}
        .modal-sidebar{width:220px;flex-shrink:0;background:linear-gradient(135deg,#4e54c8 0%,#8f94fb 100%);padding:2.5rem 1.5rem;display:flex;flex-direction:column;align-items:center;justify-content:center;position:relative;overflow:hidden}
        .modal-sidebar::before,.modal-sidebar::after{content:'';position:absolute;border-radius:50%;background:rgba(255,255,255,.1)}
        .modal-sidebar::before{width:200px;height:200px;top:-60px;left:-60px}
        .modal-sidebar::after{width:180px;height:180px;bottom:-60px;right:-60px}
        .modal-icon{width:72px;height:72px;border-radius:50%;background:rgba(255,255,255,.22);display:flex;align-items:center;justify-content:center;font-size:1.8rem;color:#fff;margin-bottom:1rem;position:relative;z-index:1}
        .modal-sidebar h3{font-size:1.2rem;font-weight:600;color:#fff;margin-bottom:.4rem;position:relative;z-index:1;text-align:center}
        .modal-sidebar p{font-size:.78rem;color:rgba(255,255,255,.7);text-align:center;position:relative;z-index:1}
        .modal-steps{margin-top:2rem;width:100%;position:relative;z-index:1}
        .modal-step{display:flex;align-items:center;gap:.6rem;font-size:.8rem;margin-bottom:.85rem}
        .modal-step.done{color:rgba(255,255,255,.5)}.modal-step.active{color:#fff;font-weight:700}.modal-step.todo{color:rgba(255,255,255,.4)}
        .modal-body-panel{flex:1;padding:2.5rem;background:var(--surface)}
        .step-pill{font-size:.72rem;font-weight:600;padding:.25rem .85rem;border-radius:999px;background:var(--border-soft);color:var(--text-muted);display:inline-block;margin-bottom:1.25rem}
        .modal-body-panel h2{font-size:1.5rem;font-weight:600;margin-bottom:.25rem}
        .modal-body-panel .sub{font-size:.82rem;color:var(--text-muted);margin-bottom:1.5rem}
        .form-label-c{display:block;font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--text-muted);margin-bottom:.5rem}
        .input-group-c{display:flex;align-items:center;gap:.75rem;background:var(--border-soft);border:2px solid var(--border);border-radius:var(--radius-sm);padding:.65rem 1rem;transition:var(--t)}
        .input-group-c:focus-within{border-color:var(--primary);box-shadow:0 0 0 3px rgba(75,73,172,.1)}
        .input-group-c i{color:var(--text-faint)}
        .input-group-c input{flex:1;border:none;background:transparent;font-size:.9rem;color:var(--text-primary);outline:none}
        .form-hint{font-size:.72rem;color:var(--text-faint);margin-top:.4rem;margin-left:.25rem}
        .btn-launch{display:block;width:100%;padding:1rem;border-radius:999px;border:none;background:var(--primary);color:#fff;font-size:1rem;font-weight:600;cursor:pointer;margin-top:1.5rem;transition:var(--t)}
        .btn-launch:hover{background:var(--primary-dark);box-shadow:0 8px 24px rgba(75,73,172,.35)}
        /* Responsive */
        @media(max-width:1199px){.grid-main{grid-template-columns:minmax(0,1fr) 340px}}
        @media(max-width:991px){.grid-4{grid-template-columns:repeat(2,minmax(0,1fr))}.grid-3{grid-template-columns:repeat(2,minmax(0,1fr))}.grid-main{grid-template-columns:minmax(0,1fr)}.chart-grid{grid-template-columns:minmax(0,1fr)}.welcome-banner{flex-wrap:wrap;padding:2rem}}
        @media(max-width:767px){
            .db-wrap{padding:12px}
            .welcome-banner{padding:1.5rem;flex-direction:column;align-items:flex-start}
            .welcome-title{font-size:1.4rem}
            .grid-3{grid-template-columns:minmax(0,1fr)}
            .actions-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
            .db-modal{flex-direction:column}
            .modal-sidebar{width:100%;padding:1.5rem}
            .stat-value{font-size:1.6rem}
            .ins-value{font-size:1.5rem}
            .db-card{padding:1.25rem}
        }
        @media(max-width:479px){
            .grid-4{grid-template-columns:minmax(0,1fr)}
            .actions-grid{grid-template-columns:minmax(0,1fr)}
            .welcome-title{font-size:1.25rem}
            .stat-value{font-size:1.5rem}
            .db-wrap{padding:8px}
            .id-top{flex-direction:column;gap:0.75rem}
        }
        .db-wrap{padding:24px;max-width:1600px;margin:0 auto}
        
        /* Clean Live Status Indicator (No conflict with timeline) */
        .live-status-dot { width: 8px; height: 8px; background: #22c55e; border-radius: 50%; display: inline-block; position: relative !important; margin: 0 !important; left: 0 !important; top: 0 !important; }
        .live-status-dot.pulse::after {
            content: "";
            position: absolute;
            width: 100%;
            height: 100%;
            top: 0;
            left: 0;
            background: inherit;
            border-radius: inherit;
            animation: status-pulse 1.8s cubic-bezier(0.45, 0.05, 0.55, 0.95) infinite;
        }
        @keyframes status-pulse {
            0% { transform: scale(1); opacity: 0.7; }
            100% { transform: scale(3.5); opacity: 0; }
        }
        
        /* Custom Scrollbar */
        .absentee-scroll::-webkit-scrollbar { width: 5px; }
        .absentee-scroll::-webkit-scrollbar-track { background: var(--border-soft); border-radius: 10px; }
        .absentee-scroll::-webkit-scrollbar-thumb { background: var(--text-faint); border-radius: 10px; }
        .absentee-scroll::-webkit-scrollbar-thumb:hover { background: var(--text-muted); }
    </style>
</head>
<?php if (!$isAjax): ?>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php else: ?>
<body>
<?php endif; ?>

<div class="db-wrap">

    <!-- ===== WELCOME BANNER ===== -->
    <div class="welcome-banner">
        <div class="welcome-pattern"></div>
        <div class="welcome-text">
            <h1 class="welcome-title">Welcome back, <?php echo htmlspecialchars($_SESSION['name'] ?? 'Admin'); ?>!</h1>
            <p class="welcome-subtitle">Here's what's happening today.</p>
        </div>
        <div class="date-pill">
            <i class="far fa-calendar-alt"></i>
            <span><?php echo date('M j, Y'); ?></span>
        </div>
    </div>

    <!-- ===== KEY METRICS GRID (4 cols) ===== -->
    <div class="grid-4">

        <!-- Total Students -->
        <div class="db-card stat-card">
            <div class="stat-top">
                <div>
                    <p class="stat-label">Total Students</p>
                    <div class="stat-value" id="count_total_students"><?php echo number_format($total_students); ?></div>
                    <div class="stat-badge success"><i class="fas fa-arrow-up"></i> Active Now</div>
                </div>
                <div class="stat-icon icon-blue"><i class="fas fa-user-graduate"></i></div>
            </div>
            <div class="stat-footer">
                <div class="stat-fcell"><span class="stat-flabel">NEW (MONTH)</span><span class="stat-fval">+<?php echo number_format($new_admissions); ?></span></div>
                <div class="stat-fcell"><span class="stat-flabel">TOTAL</span><span class="stat-fval"><?php echo number_format($total_students); ?></span></div>
            </div>
        </div>

        <!-- Global Attendance -->
        <div class="db-card stat-card">
            <div class="stat-top">
                <div>
                    <p class="stat-label">Global Attendance <span class="pulse-dot attendance" style="display:inline-block;margin-left:5px;vertical-align:middle"></span></p>
                    <div class="stat-value"><span id="count_attendance_present"><?php echo $att_stats['present'] ?? 0; ?></span><span class="sub">/<span id="count_total_students_attendance"><?php echo $total_students; ?></span></span></div>
                    <div class="stat-badge muted">Today's Presence</div>
                </div>
                <div class="stat-icon icon-green"><i class="fas fa-check-circle"></i></div>
            </div>
            <div class="stat-footer">
                <div class="stat-fcell"><span class="stat-flabel">ABSENT</span><span class="stat-fval danger" id="count_absent"><?php echo $att_stats['absent'] ?? 0; ?></span></div>
                <div class="stat-fcell"><span class="stat-flabel">LATE</span><span class="stat-fval warning" id="count_late"><?php echo $att_stats['late'] ?? 0; ?></span></div>
            </div>
        </div>

        <!-- Assessments -->
        <?php
        $rev_per   = ($total_fin > 0) ? ($monthly_revenue / $total_fin) * 100 : 0;
        ?>
        <div class="db-card stat-card">
            <div class="stat-top">
                <div>
                    <p class="stat-label">Assessments</p>
                    <div class="stat-value"><?php echo number_format(($quiz_stats['total'] ?? 0) + ($hw_stats['total'] ?? 0)); ?></div>
                    <div class="stat-badge info"><i class="fas fa-bolt"></i> <?php echo ($quiz_stats['active'] ?? 0) + ($hw_stats['active'] ?? 0); ?> Active</div>
                </div>
                <div class="stat-icon icon-info"><i class="fas fa-tasks"></i></div>
            </div>
            <div class="stat-footer">
                <div class="stat-fcell"><span class="stat-flabel">QUIZZES</span><span class="stat-fval"><?php echo $quiz_stats['total'] ?? 0; ?></span></div>
                <div class="stat-fcell"><span class="stat-flabel">HOMEWORK</span><span class="stat-fval"><?php echo $hw_stats['total'] ?? 0; ?></span></div>
            </div>
        </div>

        <!-- System Identity Card -->
        <?php
        require_once(__DIR__ . '/../includes/license_helper.php');
        $license_data = LicenseHelper::getLicenseData();
        $license_username = $license_data['envato_username'] ?? 'Verified System';
        $license_time = isset($license_data['timestamp']) ? date('M d, H:i', $license_data['timestamp']) : 'N/A';
        ?>
        <div class="identity-card" data-dashboard-module="license_status.php" role="button" tabindex="0">
            <div class="id-top">
                <div>
                    <p class="id-label">System Identity</p>
                    <div class="id-name" title="<?php echo htmlspecialchars($license_username); ?>"><?php echo htmlspecialchars($license_username); ?></div>
                </div>
                <div class="id-icon"><i class="fas fa-fingerprint"></i></div>
            </div>
            <div class="id-badges">
                <span class="id-pill"><i class="fas fa-shield-check"></i> Activated</span>
                <span class="id-time"><i class="far fa-clock"></i> <?php echo $license_time; ?></span>
            </div>
            <div class="id-stats">
                <div class="id-srow">
                    <span class="id-skey">STUDENTS</span>
                    <span class="id-sval"><?php echo $total_students_plan; ?> <span>/ <?php echo ($current_plan_limit >= 999999) ? '∞' : $current_plan_limit; ?></span></span>
                </div>
                <div class="id-prog"><div class="id-prog-bar" style="width:<?php echo $plan_usage_percent; ?>%;background:#f59e0b"></div></div>
                <div class="id-srow">
                    <span class="id-skey">STORAGE</span>
                    <span class="id-sval"><?php echo formatBytes($storage_used); ?> <span>/ <?php echo formatBytes($storage_limit); ?></span></span>
                </div>
                <div class="id-prog"><div class="id-prog-bar" style="width:<?php echo $storage_percent; ?>%;background:#3b82f6"></div></div>
            </div>
            <i class="fas fa-crown id-crown"></i>
        </div>

    </div><!-- /grid-4 -->

    <!-- ===== EXECUTIVE INSIGHTS (3 cols) ===== -->
    <?php
    // Financial Health Card
    ?>
    <div class="grid-3">

        <!-- Financial Health -->
        <div class="db-card" style="display:flex;flex-direction:column">
            <div class="ins-top">
                <div>
                    <p class="ins-label">Financial Health</p>
                    <div class="ins-value"><span id="db_currency_sym"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL); ?></span><span id="count_monthly_revenue"><?php echo number_format($monthly_revenue); ?></span></div>
                    <div class="ins-sub">Collected This Month</div>
                </div>
                <div class="stat-icon icon-green"><i class="fas fa-hand-holding-dollar"></i></div>
            </div>
            <div class="ins-footer">
                <div class="ins-row">
                    <span class="ins-key">TOTAL PENDING DUES</span>
                    <span class="ins-danger"><span id="db_currency_sym2"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL); ?></span><span id="count_pending_dues"><?php echo number_format($pending_dues); ?></span></span>
                </div>
                <div class="db-prog"><div class="db-prog-bar" style="width:<?php echo $rev_per; ?>%"></div></div>
            </div>
        </div>

        <!-- Messaging Health -->
        <div class="db-card" style="display:flex;flex-direction:column">
            <div class="ins-top">
                <div>
                    <p class="ins-label" style="display: flex; align-items: center; gap: 8px; margin-bottom: 0.5rem; white-space: nowrap;">
                        <span>MESSAGING HEALTHY</span>
                        <span class="live-status-dot pulse messaging"></span>
                    </p>
                    <div class="ins-value" id="count_sent_sms"><?php echo number_format($msg_health['sent'] ?? 0); ?></div>
                    <div class="ins-sub" style="color:var(--success)">Sent Today</div>
                </div>
                <div class="stat-icon icon-green"><i class="fas fa-paper-plane"></i></div>
            </div>
            <div class="ins-footer">
                <div class="ins-row" style="gap:15px; grid-template-columns: 1fr 1.5fr 1fr">
                    <div>
                        <small style="font-size:.6rem;font-weight:700;color:var(--text-muted);display:block;margin-bottom:.3rem">PENDING</small>
                        <span id="count_pending_sms" style="font-weight:700;color:var(--warning)"><?php echo number_format($msg_health['pending'] ?? 0); ?></span>
                    </div>
                    <div style="text-align:center">
                        <small style="font-size:.6rem;font-weight:700;color:var(--text-muted);display:block;margin-bottom:.3rem">STATUS</small>
                        <span id="worker_status_badge" class="worker-badge <?php echo $worker_alive ? 'active' : 'idle'; ?>" style="font-size: 0.65rem; padding: 2px 6px;">
                            <?php echo $worker_alive ? 'Online' : 'Idle'; ?>
                        </span>
                    </div>
                    <div style="text-align:right">
                        <small style="font-size:.6rem;font-weight:700;color:var(--text-muted);display:block;margin-bottom:.3rem">FAILED</small>
                        <span id="count_failed_sms" style="font-weight:700;color:var(--danger)"><?php echo number_format($msg_health['failed'] ?? 0); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Frequent Absentees -->
        <div class="db-card">
            <p class="ins-label" style="margin-bottom:1rem">Frequent Absentees (30 Days)</p>
            <?php if (empty($frequent_absentees)): ?>
                <div class="empty-state">No recent absentees.</div>
            <?php else: ?>
                <div class="absentee-scroll" style="max-height: 180px; overflow-y: auto; padding-right: 5px;">
                    <?php foreach ($frequent_absentees as $fa): ?>
                    <div class="absentee-row">
                        <span class="absentee-name"><?php echo htmlspecialchars($fa['name']); ?></span>
                        <span class="absentee-count"><?php echo $fa['absent_count']; ?> Abs.</span>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

    </div><!-- /grid-3 -->

    <!-- ===== MAIN 2-COL LAYOUT ===== -->
    <div class="grid-main">

        <!-- LEFT COLUMN -->
        <div>
            <!-- Quick Actions card -->
            <div class="db-card" style="margin-bottom:1.25rem">
                <div class="section-header">
                    <h5 class="section-title">Quick Actions</h5>
                </div>
                <div class="actions-grid">
                    <?php if (checkPermission('students')): ?>
                    <a href="#" data-dashboard-module="students.php" class="action-btn"><i class="fas fa-user-plus" style="color:var(--primary)"></i><span>Add Student</span></a>
                    <?php endif; ?>
                    
                    <?php if (checkPermission('attendance')): ?>
                    <a href="#" data-dashboard-module="attendance.php" class="action-btn"><i class="fas fa-clipboard-list" style="color:#16a34a"></i><span>Attendance</span></a>
                    <?php endif; ?>
                    
                    <?php if (checkPermission('online_classes')): ?>
                    <a href="#" data-dashboard-module="online_classes.php" class="action-btn"><i class="fas fa-video" style="color:#4482F6"></i><span>Online Class</span></a>
                    <?php endif; ?>
                    
                    <?php if (checkPermission('quizzes')): ?>
                    <a href="#" data-dashboard-module="quizzes.php" class="action-btn"><i class="fas fa-clipboard-question" style="color:var(--warning)"></i><span>Quizzes</span></a>
                    <?php endif; ?>
                    
                    <?php if (checkPermission('homework')): ?>
                    <a href="#" data-dashboard-module="homework.php" class="action-btn"><i class="fas fa-book" style="color:#6366f1"></i><span>Homework</span></a>
                    <?php endif; ?>
                    
                    <?php if (checkPermission('subjects')): ?>
                    <a href="#" data-dashboard-module="subjects.php" class="action-btn"><i class="fas fa-cubes" style="color:#fd7e14"></i><span>Subjects</span></a>
                    <?php endif; ?>
                    
                    <?php if (checkPermission('performance')): ?>
                    <a href="#" data-dashboard-module="performance.php" class="action-btn"><i class="fas fa-file-signature" style="color:var(--warning)"></i><span>Performance</span></a>
                    <?php endif; ?>
                    
                    <?php if (checkPermission('announcements')): ?>
                    <a href="#" data-dashboard-module="announcements.php" class="action-btn"><i class="fas fa-bullhorn" style="color:var(--info)"></i><span>Notice</span></a>
                    <?php endif; ?>
                </div>

                <!-- Charts -->
                <div class="chart-grid">
                    <div>
                        <div class="section-header">
                            <h5 class="section-title">Weekly Attendance</h5>
                            <span style="font-size:.7rem;font-weight:700;padding:.3rem .85rem;border-radius:999px;background:var(--primary-light);color:var(--primary)">Last 7 Days</span>
                        </div>
                        <div class="chart-wrap"><canvas id="attendanceChart"></canvas></div>
                    </div>
                    <div>
                        <div class="section-header"><h5 class="section-title">Today's Pulse</h5></div>
                        <div style="height:220px;position:relative"><canvas id="attendancePulseChart"></canvas></div>
                        <div class="chart-legend">
                            <span class="legend-item"><span class="legend-dot" style="background:#28a745"></span>Present</span>
                            <span class="legend-item"><span class="legend-dot" style="background:#dc3545"></span>Absent</span>
                            <span class="legend-item"><span class="legend-dot" style="background:#ffc107"></span>Late</span>
                        </div>
                    </div>
                </div>

                <!-- Notice Board -->
                <div class="sec-divider">
                    <div class="section-header">
                        <h5 class="section-title">Notice Board</h5>
                        <button class="btn-view-all" data-dashboard-module="announcements.php">View All</button>
                    </div>
                    <?php if (empty($announcements)): ?>
                        <div class="empty-state">No announcements to display.</div>
                    <?php else: ?>
                        <div class="notice-list">
                            <?php foreach ($announcements as $ann): ?>
                            <div class="notice-item" data-dashboard-module="announcements.php" role="button" tabindex="0">
                                <div class="notice-icon"><i class="fas fa-bell"></i></div>
                                <div class="notice-body">
                                    <div class="notice-meta">
                                        <span class="notice-title-text"><?php echo htmlspecialchars($ann['title']); ?></span>
                                        <span class="notice-date"><?php echo date('M d', strtotime($ann['created_at'])); ?></span>
                                    </div>
                                    <p class="notice-msg"><?php echo htmlspecialchars($ann['message']); ?></p>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div><!-- /left -->

        <!-- RIGHT COLUMN -->
        <div>
            <!-- Live Activity Pulse -->
            <div class="db-card" style="margin-bottom:1.25rem">
                <div class="section-header">
                    <h5 class="section-title">Live Activity Pulse</h5>
                    <span class="live-badge"><span class="live-dot"></span>Live</span>
                </div>
                <div class="pulse-timeline" id="pulseContainer">
                    <?php if (empty($activity_pulse)): ?>
                        <div class="empty-state">No recent activity detected.</div>
                    <?php else: ?>
                        <?php foreach ($activity_pulse as $pulse):
                            $time_ago = '';
                            if ($pulse['ts']) {
                                $ts   = strtotime($pulse['ts']);
                                $diff = time() - $ts;
                                if ($diff < 60) $time_ago = 'Just now';
                                elseif ($diff < 3600) $time_ago = round($diff/60) . 'm ago';
                                elseif ($diff < 86400) $time_ago = round($diff/3600) . 'h ago';
                                else $time_ago = date('M d', $ts);
                            }
                        ?>
                        <div class="pulse-item">
                            <div class="pulse-dot <?php echo $pulse['type']; ?>"></div>
                            <div class="pulse-content">
                                <div class="pulse-row">
                                    <span class="pulse-name"><?php echo htmlspecialchars($pulse['title']); ?></span>
                                    <span class="pulse-time"><?php echo $time_ago; ?></span>
                                </div>
                                <p class="pulse-action"><?php echo htmlspecialchars($pulse['action']); ?></p>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- System Overview -->
            <div class="db-card">
                <h5 class="section-title" style="margin-bottom:1rem">System Overview</h5>

                <div class="sys-item" data-dashboard-module="subjects.php" role="button" tabindex="0">
                    <div class="sys-left">
                        <div class="sys-avatar" style="background:#f3e5f5;color:#9c27b0"><i class="fas fa-graduation-cap"></i></div>
                        <div class="sys-info"><h6>Academics</h6><small><?php echo $total_subjects; ?> Subjects</small></div>
                    </div>
                    <span class="sys-tag">Managed</span>
                </div>

                <div class="sys-item" data-dashboard-module="homework.php" role="button" tabindex="0">
                    <div class="sys-left">
                        <div class="sys-avatar" style="background:#e3f2fd;color:#2196f3"><i class="fas fa-book"></i></div>
                        <div class="sys-info"><h6>Homework</h6><small><?php echo ($hw_stats['active'] ?? 0); ?> Active</small></div>
                    </div>
                    <span class="sys-tag">Active</span>
                </div>

                <div class="sys-item" data-dashboard-module="settings/staff_management.php" role="button" tabindex="0">
                    <div class="sys-left">
                        <div class="sys-avatar" style="background:#e0f2f1;color:#009688"><i class="fas fa-users"></i></div>
                        <div class="sys-info"><h6>Teachers</h6><small><?php echo $total_teachers; ?> Staff</small></div>
                    </div>
                    <span class="sys-tag">Managed</span>
                </div>

                <!-- Calendar -->
                <?php
                $d_month        = date('F'); $d_year = date('Y');
                $d_days_in_month = date('t');
                $d_first_day    = date('N', strtotime(date('Y-m-01')));
                $d_today        = date('j');
                ?>
                <div style="margin-top:1.5rem;padding-top:1.5rem;border-top:1px solid var(--border-soft)">
                    <div class="cal-header">
                        <span><?php echo $d_month . ' ' . $d_year; ?></span>
                        <span class="cal-today-badge"><?php echo date('d'); ?></span>
                    </div>
                    <div class="cal-days-header">
                        <?php foreach(['M','T','W','T','F','S','S'] as $day): ?>
                        <div class="cal-day-name"><?php echo $day; ?></div>
                        <?php endforeach; ?>
                    </div>
                    <div class="cal-grid">
                        <?php for($i=1; $i<$d_first_day; $i++) echo '<div class="cal-cell"></div>'; ?>
                        <?php for($d=1; $d<=$d_days_in_month; $d++): $is_today = ($d == $d_today); ?>
                        <div class="cal-cell"><div class="cal-num<?php echo $is_today ? ' today' : ''; ?>"><?php echo $d; ?></div></div>
                        <?php endfor; ?>
                    </div>
                </div>

                <!-- Help box -->
                <div class="help-box">
                    <i class="fas fa-headset"></i>
                    <h6>Need Help?</h6>
                    <p>Check our documentation or contact support.</p>
                    <a href="../index.php#contact" class="help-btn">Contact Support</a>
                </div>
            </div><!-- /system overview card -->
        </div><!-- /right column -->

    </div><!-- /grid-main -->
</div><!-- /db-wrap -->

<script nonce="<?= CSP_NONCE ?>">
    // Initialize Weekly Attendance Chart
// Wrap in block to prevent global scope redeclaration errors
{
    const canvas = document.getElementById('attendanceChart');
    if (canvas) {
        const ctx = canvas.getContext('2d');
        
        // Gradient
        const gradient = ctx.createLinearGradient(0, 0, 0, 400);
    gradient.addColorStop(0, 'rgba(13, 110, 253, 0.2)');   
    gradient.addColorStop(1, 'rgba(13, 110, 253, 0)');

    new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?php echo $js_labels; ?>,
            datasets: [{
                label: 'Present Students',
                data: <?php echo $js_data; ?>,
                backgroundColor: gradient,
                borderColor: '#0d6efd',
                borderWidth: 2,
                pointBackgroundColor: '#fff',
                pointBorderColor: '#0d6efd',
                pointBorderWidth: 2,
                pointRadius: 4,
                pointHoverRadius: 6,
                fill: true,
                tension: 0.4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: 'rgba(0,0,0,0.8)',
                    padding: 10,
                    cornerRadius: 8,
                    displayColors: false,
                    callbacks: {
                        label: function(context) {
                            return context.parsed.y + ' Students Present';
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: {
                        borderDash: [5, 5],
                        color: 'rgba(0,0,0,0.05)'
                    },
                    ticks: {
                        stepSize: 1,
                        precision: 0
                    }
                },
                x: {
                    grid: { display: false }
                }
            }
        }
    });
    }

    const pulseCanvas = document.getElementById('attendancePulseChart');
    if (pulseCanvas) {
        new Chart(pulseCanvas.getContext('2d'), {
            type: 'doughnut',
            data: {
                labels: ['Present', 'Absent', 'Late'],
                datasets: [{
                    data: [
                        <?php echo $att_stats['present'] ?? 0; ?>,
                        <?php echo $att_stats['absent'] ?? 0; ?>,
                        <?php echo $att_stats['late'] ?? 0; ?>
                    ],
                    backgroundColor: ['#28a745', '#dc3545', '#ffc107'],
                    borderWidth: 0,
                    hoverOffset: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '70%',
                plugins: {
                    legend: { display: false }
                }
            }
        });
    }

    // --- Live Dashboard Polling (Fix #32: Real-time UI Updates) ---
    (function() {
        if (window.dashboardPoller) clearInterval(window.dashboardPoller);
        
        window.escapeHTML = function(str) {
            if (!str) return "";
            return str.replace(/[&<>"']/g, function(m) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m];
            });
        };

        window.updateDashboardLiveStats = function() {
            // Only run if the dashboard is the active module on index.php
            if (typeof currentModule !== 'undefined' && !currentModule.includes('dashboard_home.php')) {
                return;
            }
            
            $.get('api/dashboard_live_updates.php', function(res) {
                if (!res.success) return;
                
                // 1. Messaging Health Update
                if ($('#count_pending_sms').length && res.messaging) {
                    $('#count_sent_sms').text(res.messaging.sent.toLocaleString());
                    $('#count_pending_sms').text(res.messaging.pending.toLocaleString());
                    $('#count_failed_sms').text(res.messaging.failed.toLocaleString());
                    
                    const badge = $('#worker_status_badge');
                    if (res.messaging.worker_active) {
                        badge.removeClass('idle').addClass('active').html('Online');
                        $('.pulse-dot.messaging').addClass('pulse');
                    } else {
                        badge.removeClass('active').addClass('idle').html('Idle');
                        $('.pulse-dot.messaging').removeClass('pulse');
                    }
                }

                // 2. Attendance & Student Metrics
                if ($('#count_total_students').length) {
                    $('#count_total_students').text(res.students.total.toLocaleString());
                    $('#count_attendance_present').text(res.attendance.present.toLocaleString());
                    $('#count_total_students_attendance').text(res.students.total.toLocaleString());
                    $('#count_absent').text(res.attendance.absent.toLocaleString());
                    $('#count_late').text(res.attendance.late.toLocaleString());
                    
                    if (res.attendance.present > 0) {
                        $('.pulse-dot.attendance').addClass('pulse');
                    }
                }

                // 3. Financial Metrics
                if ($('#count_monthly_revenue').length && res.revenue) {
                    const sym = res.revenue.currency_symbol || '';
                    // Update symbol spans if they exist (fixes intl extension constant collision on live servers)
                    if (sym) {
                        $('#db_currency_sym, #db_currency_sym2').text(sym);
                    }
                    $('#count_monthly_revenue').text(res.revenue.monthly_formatted || res.revenue.monthly.toLocaleString());
                }
                
                // 2. Activity Pulse Refresh
                if ($('#pulseContainer').length) {
                    if (res.pulse && res.pulse.length > 0) {
                        let html = '';
                        res.pulse.forEach(p => {
                            const safeTitle = escapeHTML(p.title);
                            const safeAction = escapeHTML(p.action);
                            const safeTime = escapeHTML(p.time_ago);
                            const safeType = escapeHTML(p.type);
                            
                            html += `
                            <div class="pulse-item">
                                <div class="pulse-dot ${safeType}"></div>
                                <div class="pulse-content">
                                    <div class="pulse-row">
                                        <span class="pulse-name">${safeTitle}</span>
                                        <span class="pulse-time">${safeTime}</span>
                                    </div>
                                    <p class="pulse-action">${safeAction}</p>
                                </div>
                            </div>`;
                        });
                        $('#pulseContainer').html(html);
                    } else {
                        $('#pulseContainer').html('<div class="empty-state">No recent activity detected.</div>');
                    }
                }
            }).fail(function() {
                console.error("Dashboard: Live update poll failed.");
            });
        };
        
        // Instant first run
        setTimeout(window.updateDashboardLiveStats, 500); 
        
        // Every 10 seconds to keep server happy but UI fresh
        window.dashboardPoller = setInterval(window.updateDashboardLiveStats, 10000); 
    })();

    if (!window.dashboardHomeDelegatedEventsBound) {
        window.dashboardHomeDelegatedEventsBound = true;

        const openDashboardModule = function(target) {
            if (!target) return;
            if (typeof loadModule === 'function') loadModule(target);
            else window.location.href = 'index.php?module=' + encodeURIComponent(target);
        };

        document.addEventListener('click', function(event) {
            const el = event.target.closest('[data-dashboard-module]');
            if (!el) return;
            event.preventDefault();
            openDashboardModule(el.dataset.dashboardModule);
        });

        document.addEventListener('keydown', function(event) {
            if (event.key !== 'Enter' && event.key !== ' ') return;
            const el = event.target.closest('[data-dashboard-module]');
            if (!el) return;
            event.preventDefault();
            openDashboardModule(el.dataset.dashboardModule);
        });
    }
}
</script>

<!-- SETUP WIZARD MODAL (Always in DOM) -->
<div class="modal fade" id="setupWizardModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-hidden="true" style="z-index: 9999;">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content border-0 shadow-lg overflow-hidden" style="border-radius: 20px;">
      <div class="row g-0">
        <!-- Sidebar with Gradient -->
        <div class="col-md-5 d-none d-md-flex flex-column justify-content-center align-items-center text-white p-5 position-relative" style="background: linear-gradient(135deg, #4e54c8 0%, #8f94fb 100%); overflow: hidden;">
           <!-- Decorative Circles -->
           <div class="position-absolute" style="top: -50px; left: -50px; width: 200px; height: 200px; background: rgba(255,255,255,0.1); border-radius: 50%;"></div>
           <div class="position-absolute" style="bottom: -50px; right: -50px; width: 180px; height: 180px; background: rgba(255,255,255,0.1); border-radius: 50%;"></div>
           
           <div class="text-center z-1 position-relative">
               <div class="mb-4 bg-white bg-opacity-25 rounded-circle d-inline-flex align-items-center justify-content-center shadow-sm" style="width: 80px; height: 80px;">
                   <i class="fas fa-rocket fa-2x text-white"></i>
               </div>
               <h3 class="fw-bold mb-2 text-white">Welcome!</h3>
               <p class="small opacity-75 px-3">Let's get your digital campus ready in just a few seconds.</p>
           </div>
           
           <div class="mt-auto w-100 ps-3">
               <div class="d-flex align-items-center mb-3 text-white-50">
                   <i class="fas fa-check-circle text-white me-2"></i> Account Created
               </div>
                <div class="d-flex align-items-center mb-3 fw-bold text-white">
                   <div class="spinner-border spinner-border-sm me-2" role="status" style="width: 1rem; height: 1rem; border-width: 2px;"></div>
                   Setting up Session
               </div>
               <div class="d-flex align-items-center text-white-50">
                   <i class="far fa-circle me-2"></i> Ready to Launch
               </div>
           </div>
        </div>

        <!-- Main Form Area -->
        <div class="col-md-7 bg-white p-5">
            <div class="text-end mb-4">
                <span class="badge bg-light text-secondary rounded-pill px-3 py-2 fw-normal">Step 1 of 1</span>
            </div>
            
            <h2 class="fw-bold text-dark mb-1">Session</h2>
            <p class="text-muted small mb-4">Define your current session to start managing classes.</p>
            
            <form id="setupWizardForm" class="needs-validation" novalidate>
                 <input type="hidden" name="action" value="create_initial_session">
                 <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?? ''; ?>">
                 
                 <div class="mb-4">
                     <label class="form-label text-uppercase fw-bold text-secondary" style="font-size: 0.75rem; letter-spacing: 0.5px;">Name of Session</label>
                     <div class="d-flex align-items-center bg-light border rounded px-3 py-2" id="sessionInputContainer" style="transition: all 0.2s;">
                         <i class="fas fa-tag text-muted me-3"></i>
                         <input type="text" class="form-control border-0 bg-transparent p-0 shadow-none" name="session_name" placeholder="e.g. 2025-2026" required data-session-focus="sessionInputContainer">
                     </div>
                     <div class="form-text mt-1 ms-1">Recommended: Year-Range (2025-26) or Semester Name.</div>
                 </div>

                 <!-- Dates are auto-set for convenience -->
                 <input type="hidden" name="auto_dates" value="true">

                 <div class="d-grid pt-2">
                     <button type="submit" class="btn btn-primary btn-lg rounded-pill py-3 fw-bold shadow-sm hover-elevate">
                         Launch Dashboard <i class="fas fa-arrow-right ms-2"></i>
                     </button>
                 </div>
            </form>
        </div>
      </div>
    </div>
  </div>
</div>

<script nonce="<?= CSP_NONCE ?>">
(function() {
    // Shared Form Logic
    const form = document.getElementById('setupWizardForm');
    if (form) {
        document.querySelectorAll('[data-session-focus]').forEach(function(input) {
            const container = document.getElementById(input.dataset.sessionFocus);
            if (!container) return;
            input.addEventListener('focus', function() {
                container.classList.add('border-primary', 'shadow-sm');
            });
            input.addEventListener('blur', function() {
                container.classList.remove('border-primary', 'shadow-sm');
            });
        });

        form.addEventListener('submit', function(e) {
            e.preventDefault();
            const btn = this.querySelector('button[type="submit"]');
            const originalText = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Setting up...';
            btn.disabled = true;
            
            const formData = $(this).serialize();
            
            $.ajax({
                url: 'setup_wizard_ajax.php',
                type: 'POST',
                data: formData,
                dataType: 'json',
                success: function(data) {
                    if (data.success) {
                        btn.innerHTML = '<i class="fas fa-check"></i> Success!';
                        $(btn).removeClass('btn-primary').addClass('btn-success');
                        if (typeof showToast === 'function') showToast('Session setup complete!', 'success');
                        setTimeout(() => {
                            window.location.reload();
                        }, 1000);
                    } else {
                        if (typeof showToast === 'function') {
                            showToast(data.message || 'Setup failed. Please try again.', 'error');
                        }
                        btn.innerHTML = originalText;
                        btn.disabled = false;
                    }
                },
                error: function(xhr) {
                    let msg = 'An error occurred. Please try again.';
                    if (xhr.status === 401) msg = 'Session expired. Please login again.';
                    else if (xhr.responseJSON && xhr.responseJSON.message) msg = xhr.responseJSON.message;
                    
                    if (typeof showToast === 'function') {
                        showToast(msg, 'error');
                    }
                    btn.innerHTML = originalText;
                    btn.disabled = false;
                }
            });
        });
    }
})();
</script>

<?php 
// TRIGGER LOGIC
$showWizard = false;
if ((!isset($institution['active_session_id']) || $institution['active_session_id'] <= 0) &&
    !(isset($_SESSION['is_demo']) && $_SESSION['is_demo'] === true)) {
    // Check if ANY sessions exist
    $chk_sess = $conn->prepare("SELECT id FROM academic_sessions WHERE institution_id = ? LIMIT 1");
    $chk_sess->bind_param("i", $institution_id);
    $chk_sess->execute();
    if ($chk_sess->get_result()->num_rows == 0) {
        $showWizard = true;
    }
    $chk_sess->close();
}

if ($showWizard): 
?>
<script nonce="<?= CSP_NONCE ?>">
(function() {
    function showWizard() {
        var modalEl = document.getElementById('setupWizardModal');
        if (modalEl && typeof bootstrap !== 'undefined') {
            var setupModal = new bootstrap.Modal(modalEl);
            setupModal.show();
        } else if (!modalEl) {
            console.error('Wizard modal element not found');
        } else {
            console.error('Bootstrap 5 not found');
        }
    }

    // If loaded via AJAX, DOM is likely ready. If full page load, might wait.
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', showWizard);
    } else {
        showWizard();
    }
})();
</script>
<?php endif; ?>

<?php if (!$isAjax): ?>
<?php include('../includes/toast_notifications.php'); ?>
</body>
</html>
<?php else: ?>
</body>
</html>
<?php endif; ?>
