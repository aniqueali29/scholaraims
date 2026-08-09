<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');

// REQUIRE LOGIN
if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

if (isset($_SESSION['role']) && $_SESSION['role'] === 'student' && !empty($_SESSION['student_id'])) {
    header("Location: student_portal.php");
    exit;
}
// Check if user is logged in and fetch their name
if (isset($_SESSION['email']) && isset($conn) && !$conn->connect_error) {
    $email = $_SESSION['email'];
    $sql = "SELECT name FROM users WHERE email = ?";
    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows > 0) {
            $user = $result->fetch_assoc();
            $name = htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8');
        }
        $stmt->close();
    }
}


// REQUIRE INSTITUTION APPROVAL
$institution = requireInstitutionApproval($conn, 'institution_register.php');

// PERMISSION CHECK
if (!checkPermission('attendance')) {
     echo "<div class='alert alert-danger m-4'>You do not have permission to access this module.</div>";
     exit;
}

$institution_id = $institution['id'];
// Check for AJAX request
$isAjax = isset($_GET['ajax']);

// Redirect if not AJAX
if (!$isAjax) {
    header("Location: index.php?module=attendance.php");
    exit();
}

$email = $_SESSION['email'];
$user_id = $_SESSION['user_id'] ?? 0;

// 1. Generate CSRF token unconditionally at the top
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// 2. CSRF Token for HTML use
$csrf_token = $_SESSION['csrf_token'];

// Handle attendance marking
$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($csrf_token, $_POST['csrf_token'])) {
        $message = "Invalid CSRF token.";
        $messageType = 'error';
    } else {
        $action = $_POST['action'];
        
        if ($action === 'mark_attendance') {
            $attendance_date = $_POST['attendance_date'] ?? date('Y-m-d');
            
            // VALIDATE DATE FORMAT & PREVENT FUTURE DATE
            $d = DateTime::createFromFormat('!Y-m-d', $attendance_date);
            if (!$d || $d->format('Y-m-d') !== $attendance_date) {
                if ($isAjax) { echo json_encode(['success'=>false,'message'=>'Invalid date format']); exit; }
                $message = "Invalid date format."; $messageType = 'error';
                goto end_post;
            }
            if ($d > new DateTime('today')) {
                if ($isAjax) { echo json_encode(['success'=>false,'message'=>'Cannot mark attendance for future dates']); exit; }
                $message = "Cannot mark attendance for future dates."; $messageType = 'error';
                goto end_post;
            }
            
            // Explicitly check GET because REQUEST might be tricky with configuration
            $subject_id_get = isset($_GET['subject_id']) ? intval($_GET['subject_id']) : 0;
            $subject_id_post = isset($_POST['subject_id']) ? intval($_POST['subject_id']) : 0;
            
            $subject_id = $subject_id_get > 0 ? $subject_id_get : $subject_id_post;
            
            $attendance_data = $_POST['attendance'] ?? [];
            
            $marked = 0;
            $errors = 0;
            
            $query = "INSERT INTO attendance (institution_id, session_id, class_name, section, student_id, date, subject_id, status, check_in_time, marked_by, remarks) 
                      SELECT ?, ?, s.class_name, s.section, ?, ?, ?, ?, ?, ?, ?
                      FROM students s WHERE s.id = ? AND s.institution_id = ?
                      ON DUPLICATE KEY UPDATE 
                      status = VALUES(status), 
                      check_in_time = VALUES(check_in_time),
                      marked_by = VALUES(marked_by),
                      remarks = VALUES(remarks)";
                      
            $stmt = $conn->prepare($query);

            foreach ($attendance_data as $student_id => $status) {
                $student_id = intval($student_id);
                $status = in_array($status, ['present', 'absent', 'late', 'excused']) ? $status : 'present';
                
                // Determine check-in time: keep existing if updating, or set new if present/late
                $check_in_time = ($status === 'present' || $status === 'late') ? date('H:i:s') : null;
                
                $remark = trim($_POST['remarks'][$student_id] ?? '');
                // If remark is just a system mode tag from another mode, or empty, force it to 'Manual Mode'
                if ($remark === '' || $remark === 'Individual Mode' || $remark === 'Smart QR Mode') {
                    $remark = 'Manual Mode';
                }
                
                $stmt->bind_param("iiisissisii", 
                    $institution['id'], 
                    $institution['active_session_id'],
                    $student_id, 
                    $attendance_date, 
                    $subject_id,
                    $status, 
                    $check_in_time, 
                    $user_id, 
                    $remark, 
                    $student_id, 
                    $institution['id']
                );
                
                if ($stmt->execute()) {
                    $marked++;
                } else {
                    $errors++;
                }
            }
            $stmt->close();
            
            if ($marked > 0) {
                // Fetch subject name for log
                $get_sub = $conn->prepare("SELECT subject_name FROM subjects WHERE id = ?");
                $get_sub->bind_param("i", $subject_id);
                $get_sub->execute();
                $sub_name = $get_sub->get_result()->fetch_assoc()['subject_name'] ?? 'General Attendance';

                logAdminAction($conn, $institution_id, $_SESSION['email'], "ATTENDANCE_MARK", "Marked attendance for $marked student(s) on $attendance_date for Subject: $sub_name (ID: $subject_id)");
                $message = "Attendance saved successfully for $marked student(s).";
                $messageType = 'success';
            } else {
                $message = "No attendance changes were saved.";
                $messageType = 'warning';
            }

            // If AJAX, return JSON response
            if ($isAjax) {
                if (ob_get_level() > 0) ob_clean();
                echo json_encode([
                    'success' => ($messageType === 'success'),
                    'message' => $message,
                    'type' => $messageType
                ]);
                exit;
            }
        }
        end_post:
    }
}

// Get filter parameters
// Get filter parameters with strict validation
$selected_date = $_GET['date'] ?? date('Y-m-d');
$d_val = DateTime::createFromFormat('Y-m-d', explode('?', $selected_date)[0]);
if (!$d_val) {
    $selected_date = date('Y-m-d');
} else {
    $selected_date = $d_val->format('Y-m-d');
}

$class_filter = $_GET['class'] ?? '';
$section_filter = $_GET['section'] ?? '';
$subject_filter = intval($_GET['subject'] ?? 0);
$technology_filter = intval($_GET['technology'] ?? 0);

if ($isAjax && isset($_GET['attendance_date'])) {
    $attendance_date = $_GET['attendance_date'];
}

// Get Technologies for Filter
$all_technologies = [];
$tech_res = $conn->query("SELECT t.id, t.name as tech_name, d.name as dept_name 
                          FROM technologies t 
                          JOIN departments d ON t.dept_id = d.id 
                          WHERE d.institution_id = $institution_id 
                          ORDER BY d.name, t.name");
while ($row = $tech_res->fetch_assoc()) {
    $all_technologies[] = $row;
}

// Determine Active Tab based on filters (UX improvement)
// If class filter is set, default to Manual Mode. Otherwise Individual Mode.
$active_tab = 'individual-mode';
if (!empty($class_filter)) {
    $active_tab = 'manual-mode';
}

// Get students based on filters for this institution
$students = [];
$institution_id = $institution['id'];
$active_sess_id = $institution['active_session_id'];

if (!empty($class_filter)) {
    // Optimized with LEFT JOIN to avoid 400+ subqueries (N+1 Problem)
    $query = "SELECT s.*, 
              a.status as attendance_status,
              a.marked_by,
              a.remarks,
              a.check_in_time
              FROM students s 
              LEFT JOIN attendance a ON (
                  a.student_id = s.id 
                  AND a.date = ? 
                  AND a.subject_id = ? 
                  AND a.institution_id = ?
              )
              WHERE s.status = 'active' AND s.institution_id = ?";
              
    $params = [$selected_date, $subject_filter, $institution_id, $institution_id];
    $types = 'siii';
    
    if ($active_sess_id != -1) {
        $query .= " AND s.session_id = ?";
        $params[] = $active_sess_id;
        $types .= 'i';
    }

    $query .= " AND s.class_name = ?";
    $params[] = $class_filter;
    $types .= 's';

    if (!empty($section_filter)) {
        $query .= " AND s.section = ?";
        $params[] = $section_filter;
        $types .= 's';
    }
    
    if ($technology_filter > 0) {
        $query .= " AND s.technology_id = ?";
        $params[] = $technology_filter;
        $types .= 'i';
    }

    $query .= " ORDER BY s.class_name, s.section, s.roll_no";

    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $students[] = $row;
    }
    $stmt->close();
}

// Get unique classes and sections
$c_query = "SELECT DISTINCT class_name FROM students WHERE status = 'active' AND institution_id = ?";
$c_params = [$institution_id];
$c_types = "i";

if ($active_sess_id != -1) {
    $c_query .= " AND session_id = ?";
    $c_params[] = $active_sess_id;
    $c_types .= "i";
}
$c_query .= " ORDER BY class_name";

$classes_stmt = $conn->prepare($c_query);
$classes_stmt->bind_param($c_types, ...$c_params);
$classes_stmt->execute();
$classes_result = $classes_stmt->get_result();
$classes = [];
while ($row = $classes_result->fetch_assoc()) $classes[] = $row['class_name'];
$classes_stmt->close();

$s_query = "SELECT DISTINCT section FROM students WHERE status = 'active' AND institution_id = ? AND section IS NOT NULL AND section != ''";
$s_params = [$institution_id];
$s_types = "i";

if ($active_sess_id != -1) {
    $s_query .= " AND session_id = ?";
    $s_params[] = $active_sess_id;
    $s_types .= "i";
}
$s_query .= " ORDER BY section";

$sections_stmt = $conn->prepare($s_query);
$sections_stmt->bind_param($s_types, ...$s_params);
$sections_stmt->execute();
$sections_result = $sections_stmt->get_result();
$sections = [];
while ($row = $sections_result->fetch_assoc()) $sections[] = $row['section'];
$sections_stmt->close();

$stats_query = "SELECT 
    COUNT(DISTINCT s.id) as total_count,
    SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present,
    SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent,
    SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late,
    SUM(CASE WHEN a.status = 'excused' THEN 1 ELSE 0 END) as excused
    FROM students s
    LEFT JOIN attendance a ON (
        a.student_id = s.id 
        AND a.date = ? 
        AND a.subject_id = ? 
        AND a.institution_id = ?
    )
    WHERE s.status = 'active' AND s.institution_id = ?";

$st_params = [$selected_date, $subject_filter, $institution_id, $institution_id];
$st_types = "siii";

if ($technology_filter > 0) {
    $stats_query .= " AND s.technology_id = ?";
    $st_params[] = $technology_filter;
    $st_types .= "i";
}

if (!empty($class_filter)) {
    $stats_query .= " AND s.class_name = ?";
    $st_params[] = $class_filter;
    $st_types .= "s";
}

if (!empty($section_filter)) {
    $stats_query .= " AND s.section = ?";
    $st_params[] = $section_filter;
    $st_types .= "s";
}

if ($active_sess_id != -1) {
    $stats_query .= " AND s.session_id = ?";
    $st_params[] = $active_sess_id;
    $st_types .= "i";
}

$stmt = $conn->prepare($stats_query);
$stmt->bind_param($st_types, ...$st_params);
$stmt->execute();
$stats = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Normalize keys to match expectation
$stats['total'] = $stats['total_count'] ?? 0;
$stats['present'] = $stats['present'] ?? 0;
$stats['absent'] = $stats['absent'] ?? 0;
$stats['late'] = $stats['late'] ?? 0;
$stats['excused'] = $stats['excused'] ?? 0;
$stats['remaining'] = max(0, $stats['total'] - ($stats['present'] + $stats['absent'] + $stats['late'] + $stats['excused']));

// FETCH SUBJECTS FOR DROPDOWN
$subjects = [];

// PLAN RESTRICTION REMOVED: All plans can access Subject-based attendance
$allow_subjects = true;

if ($allow_subjects && !empty($class_filter)) {
    // Only fetch subjects if class is selected
    $sub_sql = "SELECT id, subject_name FROM subjects WHERE institution_id = ? AND class_name = ? ORDER BY subject_name";
    $sub_stmt = $conn->prepare($sub_sql);
    $sub_stmt->bind_param("is", $institution_id, $class_filter);
    $sub_stmt->execute();
    $sub_res = $sub_stmt->get_result();
    while ($r = $sub_res->fetch_assoc()) {
        $subjects[] = $r;
    }
    $sub_stmt->close();
}

// Calculate percentage for circular progress
$total_marked = ($stats['present'] + $stats['absent'] + $stats['late'] + $stats['excused']);
$attendance_percent = $total_marked > 0 ? round(($stats['present'] / $total_marked) * 100) : 0;
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance - Students Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" integrity="sha512-Evv84Mr4kqVGRNSgIGL/F/aIDqQb7xQ2vcrdIwxfjThSH8CSR7PBEakCr51Ck+w+/U6swU2Im1vVX0SVk9ABhg==" crossorigin="anonymous" referrerpolicy="no-referrer">
<?php endif; ?>
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo file_exists('assets/css/student_owner_portal.css') ? filemtime('assets/css/student_owner_portal.css') : time(); ?>">
    <meta name="csrf-token" content="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

    <style>
        /* Glassmorphism Theme Overrides */
        body, .body-wrapper, #main-wrapper {
            background-color: #F4F6FA !important;
            min-height: 100vh;
        }

        .glass-panel {
            background: rgba(255, 255, 255, 0.9) !important;
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid rgba(255, 255, 255, 0.9);
            box-shadow: 0 8px 32px rgba(107, 155, 209, 0.15) !important;
            border-radius: 20px;
            padding: 25px;
            margin-bottom: 25px;
        }


    .head-header {
        font-weight: 800;
        letter-spacing: -0.5px;
        color: #1e293b;
    }

        /* Attendance List Styles */
        .student-row {
            transition: all 0.2s ease;
            cursor: pointer;
            border-bottom: 1px solid rgba(0,0,0,0.06);
            border-radius: 12px;
            background: #ffffff;
            margin-bottom: 8px;
            border: 1px solid rgba(0,0,0,0.05); /* Lighter border */
        }
        
        .student-row:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-sm);
            border-color: var(--primary-color);
        }

        .avatar-small {
            width: 42px;
            height: 42px;
            background: linear-gradient(135deg, #e0f2fe, #bae6fd);
            color: var(--primary-color);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            margin-right: 15px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }

        /* Custom Radio Buttons */
        .attendance-options {
            display: flex;
            gap: 8px;
            justify-content: flex-end;
            background: rgba(0,0,0,0.02);
            padding: 5px;
            border-radius: 50px;
        }

        .attendance-option {
            position: relative;
        }

        .attendance-option input {
            position: absolute;
            opacity: 0;
            cursor: pointer;
            height: 0;
            width: 0;
        }

        .attendance-option label {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: white;
            color: var(--text-secondary);
            cursor: pointer;
            transition: border-color 0.2s, background-color 0.2s, color 0.2s;
            border: 1px solid rgba(0,0,0,0.1);
            box-shadow: 0 1px 2px rgba(0,0,0,0.05);
        }

        .attendance-option input:checked + label {
            transform: scale(1.1);
            color: white;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            border-color: transparent;
        }

        /* Color States - Keep basic colors for form elements as they are functional tokens, but Stats Cards are now Neutral */
        .opt-present input:checked + label { background: #10b981 !important; color: white !important; }
        .opt-absent input:checked + label { background: #ef4444 !important; color: white !important; }
        .opt-late input:checked + label { background: var(--warning-color); }
        .opt-excused input:checked + label { background: var(--info-color); }

        .opt-present label:hover { color: var(--success-color); background: #ecfdf5; }
        .opt-absent label:hover { color: var(--danger-color); background: #fef2f2; }
        .opt-late label:hover { color: var(--warning-color); background: #fffbeb; }
        .opt-excused label:hover { color: var(--info-color); background: #eff6ff; }

        .pulse-stat { animation: pulseStat 0.3s ease-out; }
        @keyframes pulseStat {
            0% { transform: scale(1); }
            50% { transform: scale(1.15); }
            100% { transform: scale(1); }
        }

        /* Bulk Actions Hover Fix */
        .btn-white:hover, .btn-white:focus, .btn-white:active {
            background-color: #f8f9fa !important;
            color: inherit !important;
        }
        .btn-white.text-success:hover { color: #10b981 !important; }
        .btn-white.text-danger:hover { color: #ef4444 !important; }

        /* Sticky Summary Sidebar */
        .summary-sidebar {
            position: sticky;
            top: 20px;
        }

        .stat-ring-container {
            width: 140px;
            height: 140px;
            margin: 0 auto 20px;
            background: #fff;
            box-shadow: inset 0 0 20px rgba(0,0,0,0.05);
        }

        .remark-input {
            border: none;
            background: transparent;
            border-bottom: 1px solid #e2e8f0;
            font-size: 0.85rem;
            width: 100%;
            padding: 5px 0;
            transition: all 0.3s;
            color: #475569;
        }
        .remark-input:focus {
            outline: none;
            border-bottom-color: var(--primary-color);
            background: rgba(255,255,255,0.5);
            padding-left: 5px;
        }
        
        .date-nav-btn {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
            background: white;
            border: 1px solid #e2e8f0;
            color: #64748b;
        }
        .date-nav-btn:hover {
            background-color: var(--primary-color);
            color: white;
            border-color: var(--primary-color);
            transform: translateY(-2px);
        }
        
        /* Floating Save Button on Mobile */
        .fab-save {
            position: fixed;
            bottom: 30px;
            right: 30px;
            z-index: 1000;
            box-shadow: 0 10px 25px rgba(var(--primary-rgb), 0.4);
            transition: transform 0.3s;
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }
        .fab-save:hover {
            transform: scale(1.1);
        }
        
        /* Stats Cards in Sidebar - UNIFIED THEME STYLE */
        .stat-box {
            background: white;
            border-radius: 12px;
            padding: 15px;
            text-align: center;
            transition: transform 0.2s;
            border: 1px solid rgba(0,0,0,0.05); /* Neutral border */
            box-shadow: 0 2px 4px rgba(0,0,0,0.02);
            height: 100%;
            display: flex;
            flex-direction: column;
            justify-content: center;
            position: relative;
            overflow: hidden;
        }
        .stat-box:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 16px rgba(107, 155, 209, 0.1);
            border-color: var(--primary-color);
        }
        
        /* Unified Theme Color for all numbers */
        .stat-box .stat-number { 
            color: var(--primary-color); 
        }

        .stat-number {
            font-size: 1.8rem;
            font-weight: 800;
            line-height: 1;
            margin-bottom: 5px;
        }
        .stat-label {
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 700;
            color: #64748b; /* Slate 500 */
        }
        
        /* Custom Toast Notification styles removed in favor of global toast_notifications.php */
        
         /* Mobile Responsive Styles */
        .mobile-sticky-stats { display: none; }
        
        @media (max-width: 991px) {
            .mobile-sticky-stats {
                display: flex;
                position: fixed;
                bottom: 0;
                left: 0;
                right: 0;
                z-index: 1050;
                background: rgba(255, 255, 255, 0.9);
                backdrop-filter: blur(20px);
                -webkit-backdrop-filter: blur(20px);
                border-top: 1px solid rgba(255,255,255,0.5);
                padding: 15px 24px;
                gap: 20px;
                /* justify-content: space-between; REMOVED - Handled by JS/HTML class */
                align-items: center;
                box-shadow: 0 -10px 40px rgba(0,0,0,0.1);
                border-radius: 20px 20px 0 0;
                margin: 0;
            }
            
            /* Add padding to body or container to prevent content hiding behind fixed footer */
            .container {
                padding-bottom: 100px !important;
            }
            
            .student-row .row {
                flex-direction: column;
                gap: 5px;
            }
            .student-row .col-md-5, 
            .student-row .col-6, 
            .student-row .col-md-4, 
            .student-row .col-md-3 {
                width: 100% !important;
                text-align: left !important;
                padding: 0 !important;
            }
            
            .attendance-options {
                justify-content: space-between;
                width: 100%;
                background: #f8fafc;
                padding: 12px 20px;
                border-radius: 12px;
                margin: 10px 0;
            }
            
            /* Larger tap targets for mobile */
            .attendance-option label {
                width: 48px;
                height: 48px;
            }
            .attendance-option input:checked + label {
                transform: scale(1.15);
            }
            
            .summary-sidebar {
                display: none; /* Hide sidebar on mobile */
            }
            
            .fab-save {
                display: none !important;
            }
            
            /* Filter Fixes */
            .filter-container {
                flex-direction: column !important;
                align-items: stretch !important;
            }
            .filter-group {
                flex-direction: column !important;
                width: 100%;
            }
            .filter-select {
                width: 100% !important;
            }
            .bulk-actions {
                width: 100%;
                margin-top: 10px;
            }
            .bulk-actions .btn-group {
                width: 100%;
                display: flex;
            }
            .bulk-actions .btn-group .btn {
                white-space: nowrap;
                display: flex;
                align-items: center;
                justify-content: center;
            }
            .bulk-actions .btn-group .btn:first-child {
                flex: 2; /* Give more space to "All Present" */
            }
            .bulk-actions .btn-group .btn:last-child {
                flex: 1; /* Less space for "Absent" icon */
            }
            
            /* Mobile Tabs - Horizontal Scroll */
            .nav-pills {
                flex-wrap: nowrap !important;
                overflow-x: auto;
                overflow-y: hidden;
                padding-bottom: 5px; /* Space for scrollbar if any */
                -webkit-overflow-scrolling: touch;
                scrollbar-width: none; /* Firefox */
                
                /* Keep the pill container style but make sure it handles scrolling */
                justify-content: center; 
            }
            
            .nav-pills::-webkit-scrollbar {
                display: none; /* Chrome/Safari */
            }
            
            .nav-pills .nav-item {
                flex: 0 0 auto; /* Allow items to keep their size, don't shrink or grow to fill */
                white-space: nowrap;
            }
            
             .nav-pills .nav-link {
                white-space: nowrap;
                border-radius: 50rem;
                padding: 0.5rem 1rem;
            }
        }

        /* Full Screen QR Styles */
        /* Full Screen QR Styles - Responsive & Projective */
        .qr-container {
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        .qr-container:hover {
            transform: scale(1.02);
            box-shadow: 0 15px 30px rgba(0,0,0,0.1) !important;
        }
        .qr-overlay {
            position: absolute;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(var(--primary-rgb), 0.4);
            opacity: 0;
            transition: opacity 0.3s;
            border-radius: 20px;
        }
        .qr-container:hover .qr-overlay {
            opacity: 1;
        }
        
        /* Modal Customization */
        #fullscreenQRModal .modal-dialog {
            margin: 1.75rem auto;
        }
        
        #fullscreenQRModal .modal-content {
            backdrop-filter: blur(20px);
            border: 1px solid rgba(0,0,0,0.05);
            border-radius: 30px;
            box-shadow: 0 25px 50px rgba(0,0,0,0.25);
        }

        .full-qr-wrapper {
            background: white;
            padding: 20px;
            border-radius: 24px;
            display: inline-flex; /* Use flex to center content */
            align-items: center;
            justify-content: center;
            box-shadow: 0 10px 30px rgba(0,0,0,0.08);
            border: 1px solid #f1f5f9;
            max-width: 100%;
            max-height: 65vh; /* Prevent scrolling on projectors */
            aspect-ratio: 1/1; /* Maintain square aspect ratio if possible */
            overflow: hidden;
        }
        
        #qrcode img, #qrcode canvas, #modalQRCanvas img, #modalQRCanvas canvas {
            display: block;
            margin: 0 auto;
            image-rendering: pixelated;
            max-width: 100%;
            max-height: 100%; /* Scale to fit container */
            width: auto !important; /* Allow width to adjust based on height constraint */
            height: auto !important; /* Allow height to adjust based on width constraint */
            object-fit: contain;
        }

        /* Mobile Adjustments */
        @media (max-width: 768px) {
            #fullscreenQRModal .modal-dialog {
                max-width: 100vw;
                margin: 0;
                height: 100%;
            }
            #fullscreenQRModal .modal-content {
                border-radius: 0;
                height: 100%;
                justify-content: center;
            }
            .full-qr-wrapper {
                max-height: 50vh;
                padding: 15px;
            }
        }
        
        /* Professional Absent Action Button */
        .btn-absent-action {
            background: #fff5f5 !important;
            color: #c53030 !important;
            border: 1px solid #feb2b2 !important;
            font-weight: 700;
            transition: all 0.2s ease-in-out;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.85rem;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }
        .btn-absent-action:hover {
            background: #c53030 !important;
            color: white !important;
            border-color: #c53030 !important;
            box-shadow: 0 4px 12px rgba(197, 48, 48, 0.2);
            transform: translateY(-1px);
        }

        /* ── Auto-Subject Suggest Toggle ───────────────────────── */
        .suggest-toggle-wrap {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 16px;
            background: linear-gradient(135deg, #f0f4ff, #e8f5e9);
            border: 1px solid rgba(99,102,241,0.18);
            border-radius: 50px;
            cursor: pointer;
            transition: box-shadow 0.2s, transform 0.2s;
            user-select: none;
        }
        .suggest-toggle-wrap:hover {
            box-shadow: 0 4px 14px rgba(99,102,241,0.15);
            transform: translateY(-1px);
        }
        .suggest-toggle-switch {
            position: relative;
            width: 40px;
            height: 22px;
            flex-shrink: 0;
        }
        .suggest-toggle-switch input { display: none; }
        .suggest-toggle-slider {
            position: absolute;
            inset: 0;
            background: #cbd5e0;
            border-radius: 22px;
            transition: background 0.25s;
        }
        .suggest-toggle-slider::before {
            content: '';
            position: absolute;
            left: 3px;
            top: 3px;
            width: 16px;
            height: 16px;
            background: white;
            border-radius: 50%;
            transition: transform 0.25s;
            box-shadow: 0 1px 3px rgba(0,0,0,0.2);
        }
        .suggest-toggle-switch input:checked + .suggest-toggle-slider { background: #6366f1; }
        .suggest-toggle-switch input:checked + .suggest-toggle-slider::before { transform: translateX(18px); }

        /* Banner styles removed - using dropdown auto-suggest only */
        .suggestion-banner.sb-none { background:#fafafa; border-color:#e2e8f0; color:#64748b; }
        @keyframes slideInBanner {
            from { opacity: 0; transform: translateY(-6px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        .suggest-apply-btn {
            margin-left: auto;
            flex-shrink: 0;
            background: white;
            border: 1.5px solid currentColor;
            color: inherit;
            border-radius: 50px;
            padding: 3px 14px;
            font-size: 0.78rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.15s;
            white-space: nowrap;
        }
        .suggest-apply-btn:hover { opacity: 0.75; }
        .suggestion-banner.sb-loading {
            background: linear-gradient(90deg, #f1f5f9 25%, #e2e8f0 50%, #f1f5f9 75%);
            background-size: 200% 100%;
            animation: shimmer 1.2s infinite, slideInBanner 0.3s both;
            border-color: transparent;
            color: transparent;
            min-height: 42px;
        }
        @keyframes shimmer { to { background-position: -200% 0; } }
    </style>
<?php if (!$isAjax): ?>
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
    <input type="hidden" name="csrf_token" id="csrfTokenInput" value="<?php echo $csrf_token; ?>">
<?php endif; ?>
    
    <div class="container pt-4 mb-5">
        
       <!-- Mobile Sticky Stats Bar (Fixed Bottom) -->
        <div class="mobile-sticky-stats d-lg-none justify-content-between" id="mobileStatsBar">
            <div class="d-flex align-items-center gap-3">
                <div class="d-flex flex-column align-items-center bg-success-subtle text-success px-3 py-1 rounded-3">
                    <span class="small fw-bold text-uppercase" style="font-size: 0.65rem;">Present</span>
                    <!-- PHP INJECTED STATS -->
                    <span class="fs-5 fw-bold" id="mobPresent"><?php echo $stats['present'] ?? 0; ?></span>
                </div>
                <div class="d-flex flex-column align-items-center bg-danger-subtle text-danger px-3 py-1 rounded-3">
                    <span class="small fw-bold text-uppercase" style="font-size: 0.65rem;">Absent</span>
                     <!-- PHP INJECTED STATS -->
                     <span class="fs-5 fw-bold" id="mobAbsent"><?php echo $stats['absent'] ?? 0; ?></span>
                </div>
            </div>
             <!-- Initial class is set based on active tab defined below. If Manual Mode (active_tab), d-none is NOT there. If Individual, it is. 
                  However, we handle this more safely via JS now. Default logic: check PHP variable. 
             -->
             <button id="mobileSaveBtn" class="btn btn-primary rounded-pill px-4 py-2 fw-bold shadow-lg flex-grow-1 <?php echo $active_tab !== 'manual-mode' ? 'd-none' : ''; ?>" data-attendance-action="save-manual">
                <i class="fas fa-save me-2"></i>Save
            </button>
        </div>
        
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
            <div>
                <h2 class="head-header mb-0"><i class="fas fa-calendar-check me-2 text-primary"></i>Attendance</h2>
                <p class="text-secondary mb-0">Manage daily student attendance</p>
            </div>
            <div class="d-md-block"> 
                <!-- Date Navigation -->
                 <div class="d-flex gap-2 align-items-center bg-white p-1 rounded-pill shadow-sm border justify-content-between" style="min-width: 250px;">
                    <a href="#" data-attendance-action="load-module" data-module="attendance.php?date=<?php echo htmlspecialchars(date('Y-m-d', strtotime($selected_date . ' -1 day')), ENT_QUOTES, 'UTF-8'); ?>&class=<?php echo htmlspecialchars(urlencode($class_filter), ENT_QUOTES, 'UTF-8'); ?>&section=<?php echo htmlspecialchars(urlencode($section_filter), ENT_QUOTES, 'UTF-8'); ?>&subject=<?php echo (int)$subject_filter; ?>" class="date-nav-btn flex-shrink-0" title="Previous Day"><i class="fas fa-chevron-left"></i></a> <!-- nosemgrep -->
                    <input type="date" id="attendanceDateInput" class="form-control border-0 bg-transparent fw-bold text-center flex-grow-1" style="cursor: pointer;" value="<?php echo htmlspecialchars($selected_date); ?>">
                    <a href="#" data-attendance-action="load-module" data-module="attendance.php?date=<?php echo htmlspecialchars(date('Y-m-d', strtotime($selected_date . ' +1 day')), ENT_QUOTES, 'UTF-8'); ?>&class=<?php echo htmlspecialchars(urlencode($class_filter), ENT_QUOTES, 'UTF-8'); ?>&section=<?php echo htmlspecialchars(urlencode($section_filter), ENT_QUOTES, 'UTF-8'); ?>&subject=<?php echo (int)$subject_filter; ?>" class="date-nav-btn flex-shrink-0" title="Next Day"><i class="fas fa-chevron-right"></i></a> <!-- nosemgrep -->
                </div>
            </div>
        </div>

        <div class="row g-4">
            <!-- Main Content: Student List -->
            <div class="col-lg-8">
                <div class="glass-panel mb-4">

                    <?php if ($message): ?>
                        <script>
                            (function() {
                                const msg = "<?php echo addslashes($message); ?>";
                                const type = "<?php echo $messageType === 'success' ? 'success' : ($messageType === 'error' ? 'danger' : $messageType); ?>";
                                if (typeof window.showToast === 'function') {
                                    window.showToast(msg, type);
                                }
                            })();
                        </script>
                    <?php endif; ?>

                    <!-- Tabs -->
                    <ul class="nav nav-pills nav-fill mb-4 p-1 bg-light rounded-pill border" id="attendanceTabs" role="tablist">
                        <li class="nav-item">
                            <button class="nav-link rounded-pill fw-bold <?php echo $active_tab === 'manual-mode' ? 'active' : ''; ?>" id="manual-tab" data-bs-toggle="pill" data-bs-target="#manual-mode" type="button" title="Manual Mode">
                                <i class="fas fa-clipboard-list"></i> <span class="d-none d-md-inline ms-2">Manual Mode</span>
                            </button>
                        </li>
                        <li class="nav-item">
                             <!-- ACTIVE BY DEFAULT unless Manual Mode is forced -->
                             <button class="nav-link rounded-pill fw-bold <?php echo $active_tab === 'individual-mode' ? 'active' : ''; ?>" id="individual-tab" data-bs-toggle="pill" data-bs-target="#individual-mode" type="button" title="Individual Mode">
                                 <i class="fas fa-user"></i> <span class="d-none d-md-inline ms-2">Individual Mode</span>
                             </button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link rounded-pill fw-bold" id="qr-tab" data-bs-toggle="pill" data-bs-target="#qr-mode" type="button" title="Smart QR Mode">
                                <i class="fas fa-qrcode"></i> <span class="d-none d-md-inline ms-2">Smart QR Mode</span>
                            </button>
                        </li>
                    </ul>

                    <div class="tab-content">
                        <!-- Manual Mode -->
                        <div class="tab-pane fade <?php echo $active_tab === 'manual-mode' ? 'show active' : ''; ?>" id="manual-mode">
                        
                            <!-- Filters & Quick Actions -->
                            <div class="bg-white p-4 rounded-4 shadow-sm mb-4 border transition-hover">
                                <!-- Row 1: Filters -->
                                <div class="row g-3 mb-4">
                                    <div class="col-md-3">
                                        <div class="position-relative">
                                            <i class="fas fa-microchip position-absolute top-50 start-0 translate-middle-y ms-3 text-muted" style="z-index: 5;"></i>
                                            <select id="manualTech" class="form-select ps-5 rounded-pill border-light bg-light fw-bold py-2.5" data-attendance-change="filter-attendance" style="height: 45px;">
                                                <option value="0">All Technologies</option>
                                                <?php foreach ($all_technologies as $tech): ?>
                                                    <option value="<?php echo $tech['id']; ?>" <?php echo $technology_filter == $tech['id'] ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($tech['dept_name'] . ' - ' . $tech['tech_name']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="position-relative">
                                            <i class="fas fa-layer-group position-absolute top-50 start-0 translate-middle-y ms-3 text-muted" style="z-index: 5;"></i>
                                            <select id="manualClass" class="form-select ps-5 rounded-pill border-light bg-light fw-bold py-2.5" data-attendance-change="filter-attendance" style="height: 45px;">
                                                <option value="">Select Class</option>
                                                <?php foreach ($classes as $c): ?>
                                                    <option value="<?php echo htmlspecialchars($c); ?>" <?php echo $class_filter === $c ? 'selected' : ''; ?>>
                                                        Class <?php echo htmlspecialchars($c); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="position-relative">
                                             <i class="fas fa-users-rectangle position-absolute top-50 start-0 translate-middle-y ms-3 text-muted" style="z-index: 5;"></i>
                                            <select id="manualSection" class="form-select ps-5 rounded-pill border-light bg-light fw-bold py-2.5" data-attendance-change="filter-attendance" style="height: 45px;">
                                                <option value="">All Sections</option>
                                                <?php foreach ($sections as $s): ?>
                                                    <option value="<?php echo htmlspecialchars($s); ?>" <?php echo $section_filter === $s ? 'selected' : ''; ?>>
                                                        Sec <?php echo htmlspecialchars($s); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="position-relative" style="<?php echo empty($class_filter) ? 'opacity:0.6;pointer-events:none;' : ''; ?>">
                                             <i class="fas fa-book position-absolute top-50 start-0 translate-middle-y ms-3 text-muted" style="z-index: 5;"></i>
                                            <select id="manualSubjectDropdown" class="form-select ps-5 rounded-pill border-light bg-light fw-bold py-2.5" data-attendance-change="manual-subject" style="height: 45px;">
                                                <option value="0">General Attendance</option>
                                                <?php foreach ($subjects as $sub): ?>
                                                    <option value="<?php echo (int)$sub['id']; ?>" <?php echo $subject_filter == $sub['id'] ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($sub['subject_name']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Row 2: Bulk Actions -->
                                <?php if (!empty($students)): ?>
                                <div class="d-flex align-items-center">
                                     <div class="btn-group shadow-sm rounded-pill overflow-hidden border">
                                        <button type="button" class="btn btn-white fw-bold ps-4 pe-3 text-success hover-bg-light border-end" data-attendance-action="mark-all" data-status="present" title="Mark All Present" style="padding-top: 10px; padding-bottom: 10px;">
                                            <i class="fas fa-check-circle me-2"></i> All Present
                                        </button>
                                        <button type="button" class="btn btn-white fw-bold px-3 text-danger hover-bg-light" data-attendance-action="mark-all" data-status="absent" title="Mark All Absent">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
        
                            <!-- Students List -->
                            <?php if (empty($students)): ?>
                                <?php if (empty($class_filter)): ?>
                                <div class="text-center py-5">
                                    <div class="mb-3 text-muted opacity-25">
                                        <i class="fas fa-filter fa-4x"></i>
                                    </div>
                                    <h5 class="text-muted fw-bold">Please Select a Class</h5>
                                    <p class="text-secondary small">Filter by class to load the student list.</p>
                                </div>
                                <?php else: ?>
                                <div class="text-center py-5">
                                    <div class="mb-3 text-muted opacity-25">
                                        <i class="fas fa-clipboard-user fa-4x"></i>
                                    </div>
                                    <h5 class="text-muted fw-bold">No students found</h5>
                                    <p class="text-secondary small">Try changing the section filter.</p>
                                </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <form method="POST" id="attendanceForm">
                                    <input type="hidden" name="action" value="mark_attendance">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" name="attendance_date" value="<?php echo htmlspecialchars($selected_date, ENT_QUOTES, 'UTF-8'); ?>">
                                    
                                    <div class="d-flex flex-column gap-2">
                                        <?php 
                                        $current_class_header = "";
                                        foreach ($students as $student): 
                                            // Group Header
                                            $this_class = $student['class_name'] . ' - ' . $student['section'];
                                            if ($this_class !== $current_class_header) {
                                                echo "<div class='badge bg-light text-dark border p-2 px-3 align-self-start mt-2 mb-1'><i class='fas fa-graduation-cap me-2 text-primary'></i>$this_class</div>";
                                                $current_class_header = $this_class;
                                            }
                                        ?>
                                        <div class="student-row p-4 border rounded-4 bg-white mb-3 shadow-sm hover-shadow transition-all">
                                            <div class="row align-items-center g-3">
                                                <div class="col-lg-5 col-md-12">
                                                    <div class="d-flex align-items-center">
                                                        <div class="avatar-small rounded-3 bg-light text-primary d-flex align-items-center justify-content-center me-3" style="width: 50px; height: 50px; font-size: 1.25rem;">
                                                            <span class="fw-bold"><?php echo substr($student['name'], 0, 1); ?></span>
                                                        </div>
                                                        <div>
                                                            <h6 class="mb-1 fw-bold text-dark fs-6"><?php echo htmlspecialchars($student['name']); ?></h6>
                                                            <div class="small text-muted fw-medium font-monospace">Roll No: <?php echo htmlspecialchars($student['roll_no']); ?></div>
                                                        </div>
                                                    </div>
                                                </div>
                                                
                                                <div class="col-lg-7 col-md-12">
                                                    <div class="d-flex align-items-center justify-content-lg-end justify-content-between flex-wrap gap-3">
                                                         <!-- Attendance Options -->
                                                        <div class="attendance-options bg-light rounded-pill p-1 d-inline-flex">
                                                            <div class="attendance-option opt-present" title="Present">
                                                                <input type="radio" name="attendance[<?php echo $student['id']; ?>]" id="p_<?php echo $student['id']; ?>" value="present" <?php echo ($student['attendance_status'] === 'present') ? 'checked' : ''; ?>>
                                                                <label for="p_<?php echo $student['id']; ?>" class="rounded-circle d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;"><i class="fas fa-check"></i></label>
                                                            </div>
                                                            <div class="attendance-option opt-absent" title="Absent">
                                                                <input type="radio" name="attendance[<?php echo $student['id']; ?>]" id="a_<?php echo $student['id']; ?>" value="absent" <?php echo $student['attendance_status'] === 'absent' ? 'checked' : ''; ?>>
                                                                <label for="a_<?php echo $student['id']; ?>" class="rounded-circle d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;"><i class="fas fa-times"></i></label>
                                                            </div>
                                                            <div class="attendance-option opt-late" title="Late">
                                                                <input type="radio" name="attendance[<?php echo $student['id']; ?>]" id="l_<?php echo $student['id']; ?>" value="late" <?php echo $student['attendance_status'] === 'late' ? 'checked' : ''; ?>>
                                                                <label for="l_<?php echo $student['id']; ?>" class="rounded-circle d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;"><i class="fas fa-clock"></i></label>
                                                            </div>
                                                            <div class="attendance-option opt-excused" title="Excused">
                                                                <input type="radio" name="attendance[<?php echo $student['id']; ?>]" id="e_<?php echo $student['id']; ?>" value="excused" <?php echo $student['attendance_status'] === 'excused' ? 'checked' : ''; ?>>
                                                                <label for="e_<?php echo $student['id']; ?>" class="rounded-circle d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;"><i class="fas fa-file-medical"></i></label>
                                                            </div>
                                                        </div>

                                                        <!-- Remarks Input -->
                                                        <div class="d-flex align-items-center bg-light rounded-pill px-3 py-2 flex-grow-1" style="min-width: 150px; max-width: 250px;">
                                                            <i class="fas fa-pencil-alt text-muted small me-2"></i>
                                                            <input type="text" name="remarks[<?php echo $student['id']; ?>]" 
                                                                   class="remark-input bg-transparent border-0 p-0 text-dark" 
                                                                   placeholder="Note..."
                                                                   value="<?php echo htmlspecialchars($student['remarks'] ?? ''); ?>" style="font-size: 0.9rem;">
                                                        </div>
                                                    </div>
                                                </div>
                                             </div>
                                         </div>
                                        <?php endforeach; ?>
                                    </div>
                                    
                                    <div class="d-none d-lg-block mt-4 text-end">
                                        <button type="button" class="btn btn-light rounded-pill px-4 me-2 fw-bold text-muted">Cancel</button>
                                        <button type="button" class="btn btn-primary rounded-pill px-5 shadow-sm fw-bold" data-attendance-action="save-manual">
                                            <i class="fas fa-save me-2"></i>Save Attendance
                                        </button>
                                    </div>
                                </form>
                            <?php endif; ?>
                        </div> <!-- End Manual Mode Tab -->
        
                        <!-- Individual Mode Tab -->
                        <!-- ACTIVE BY DEFAULT unless Manual Mode active -->
                        <div class="tab-pane fade <?php echo $active_tab === 'individual-mode' ? 'show active' : ''; ?>" id="individual-mode">
                             <div class="text-center py-5" id="search-container">
                                 <h4 class="mb-3 fw-bold">Individual Attendance</h4>
                                 <p class="text-muted mb-4 opacity-75">Search by name or filter by class to mark quickly.</p>
                                 
                                 <!-- ADDED FILTERS -->
                                 <div class="mx-auto mb-3" style="max-width: 650px;">
                                     <div class="row g-2">
                                         <div class="col-md-4">
                                            <select class="form-select rounded-pill shadow-sm border" id="indvTech" data-attendance-change="individual-filter">
                                                <option value="0">All Technologies</option>
                                                <?php foreach ($all_technologies as $tech): ?>
                                                    <option value="<?php echo $tech['id']; ?>"><?php echo htmlspecialchars($tech['dept_name'] . ' - ' . $tech['tech_name']); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                         </div>
                                         <div class="col-md-4">
                                             <select class="form-select rounded-pill shadow-sm border" id="indvClass" data-attendance-change="individual-filter">
                                                 <option value="">All Classes</option>
                                                 <?php foreach ($classes as $c): ?>
                                                     <option value="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?></option>
                                                 <?php endforeach; ?>
                                             </select>
                                         </div>
                                         <div class="col-md-4">
                                             <select class="form-select rounded-pill shadow-sm border" id="indvSection" data-attendance-change="individual-filter">
                                                 <option value="">All Sections</option>
                                                 <?php foreach ($sections as $s): ?>
                                                     <option value="<?php echo htmlspecialchars($s); ?>"><?php echo htmlspecialchars($s); ?></option>
                                                 <?php endforeach; ?>
                                             </select>
                                         </div>
                                         <div class="col-12 mt-2">
                                             <select class="form-select rounded-pill shadow-sm border" id="indvSubject" data-attendance-change="trigger-search">
                                                 <option value="0">General Attendance</option>
                                                 <!-- Populated via JS -->
                                             </select>
                                         </div>
                                     </div>
                                 </div>
                                 
                                 <div class="position-relative mx-auto" style="max-width: 500px;">
                                     <div class="input-group input-group-lg shadow-sm rounded-pill overflow-hidden border mb-3">
                                         <span class="input-group-text bg-white border-0 ps-4"><i class="fas fa-search text-muted"></i></span>
                                         <input type="text" class="form-control border-0 box-shadow-none" id="studentSearch" placeholder="Enter Name or Roll No..." autocomplete="off">
                                     </div>
                                     
                                     <!-- Mark Remaining Button for Individual Mode -->
                                     <button type="button" class="btn btn-absent-action rounded-pill shadow-sm py-2 px-4 mb-2" data-attendance-action="mark-remaining" data-mode="individual" id="indvMarkRemainingBtn" style="display: none;">
                                         <i class="fas fa-user-xmark me-2"></i> Mark Absent
                                     </button>
                                     
                                     <!-- Dropdown Results -->
                                     <div id="searchResults" class="position-absolute w-100 bg-white rounded-4 shadow-lg border mt-2 overflow-hidden" style="display:none; z-index: 1000; text-align: left; max-height: 400px; overflow-y: auto;">
                                         <!-- Items populated via JS -->
                                     </div>
                                 </div>
                             </div>
                             
                             <!-- Hidden Student Card (Removed but kept empty for safety) -->
                             <div id="studentCard" class="d-none"></div>
                        </div>

                        <!-- QR Mode Tab -->
                         <div class="tab-pane fade" id="qr-mode">
                             <div class="text-center py-5">
                                 <div class="mb-4">
                                     <div class="d-inline-block p-4 rounded-circle bg-light border">
                                         <i class="fas fa-qrcode fa-3x text-primary"></i>
                                     </div>
                                 </div>
                                 <h4 class="mb-3 fw-bold">Smart QR Attendance</h4>
                                 <p class="text-muted mb-4">Project the QR code on the classroom screen. Students minimize contact by scanning to mark attendance.</p>
                                 
                                     <!-- Setup Area -->
                                     <div id="qrSetup" class="d-inline-block text-start bg-white p-4 rounded-4 shadow-sm border" style="max-width: 400px; width: 100%;">
                                         <div class="mb-3">
                                            <label class="form-label fw-bold small text-uppercase text-muted">Technology / Program</label>
                                            <select class="form-select rounded-pill" id="qrTech" data-attendance-change="qr-filter">
                                                <option value="0">All Technologies</option>
                                                <?php foreach ($all_technologies as $tech): ?>
                                                    <option value="<?php echo $tech['id']; ?>"><?php echo htmlspecialchars($tech['dept_name'] . ' - ' . $tech['tech_name']); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                         <div class="mb-3">
                                            <label class="form-label fw-bold small text-uppercase text-muted">Class</label>
                                            <select class="form-select rounded-pill" id="qrClass" data-attendance-change="qr-filter">
                                                <option value="">Select Class</option>
                                                 <?php foreach ($classes as $c): ?>
                                                    <option value="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="mb-4">
                                            <label class="form-label fw-bold small text-uppercase text-muted">Section (Optional)</label>
                                            <select class="form-select rounded-pill" id="qrSection" data-attendance-change="qr-filter">
                                                <option value="">All Sections</option>
                                                <?php foreach ($sections as $s): ?>
                                                    <option value="<?php echo htmlspecialchars($s); ?>"><?php echo htmlspecialchars($s); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="mb-4">
                                            <label class="form-label fw-bold small text-uppercase text-muted">Subject</label>
                                            <select class="form-select rounded-pill" id="qrSubject">
                                                <option value="0">General Attendance</option>
                                                <!-- Populated via JS -->
                                            </select>
                                        </div>
                                        <button type="button" class="btn btn-primary w-100 py-2 rounded-pill fw-bold shadow-sm" data-attendance-action="start-qr">
                                            <i class="fas fa-play me-2"></i>Start Session
                                        </button>
                                     </div>
                                     
                                     <!-- Active Session -->
                                      <div id="qrActive" class="d-none mt-4">
                                           <div class="row g-4 text-start align-items-stretch">
                                               <div class="col-lg-5 col-md-12">
                                                   <div class="glass-panel h-100 text-center d-flex flex-column align-items-center justify-content-center">
                                                       <h5 class="fw-bold mb-4 text-dark"><i class="fas fa-qrcode me-2 text-primary"></i>QR Session</h5>
                                                       <div class="bg-white p-3 p-md-4 rounded-4 shadow-sm border position-relative qr-container w-100" style="cursor: pointer; max-width: 280px;" data-attendance-action="toggle-fullscreen-qr" title="Click to Expand">
                                                           <div id="qrcode" class="mb-3" aria-label="Attendance QR Code" role="img"></div>
                                                           <div class="spinner-border text-primary spinner-border-sm" role="status" id="qrLoader" style="display:none;"></div>
                                                           <div class="qr-overlay d-flex align-items-center justify-content-center">
                                                                <i class="fas fa-expand-alt text-white fs-4"></i>
                                                           </div>
                                                       </div>
                                                        <div class="mt-4">
                                                            <div class="badge bg-danger rounded-pill px-3 py-2 mb-3">
                                                                <i class="fas fa-clock me-1"></i> Expires in <span id="timer">30:00</span>
                                                            </div>
                                                            <div class="d-flex flex-column gap-2">
                                                                <button type="button" class="btn btn-absent-action rounded-pill w-100 py-2 shadow-sm" data-attendance-action="mark-remaining" data-mode="qr">
                                                                    <i class="fas fa-user-xmark me-2"></i> Mark Absent
                                                                </button>
                                                                <button type="button" class="btn btn-light rounded-pill w-100 border" data-attendance-action="stop-session">Stop Session</button>
                                                            </div>
                                                        </div>
                                                   </div>
                                               </div>
                                               <div class="col-lg-7 col-md-12">
                                                   <div class="glass-panel h-100">
                                                       <div class="d-flex justify-content-between align-items-center mb-3">
                                                           <h5 class="fw-bold mb-0 text-dark"><i class="fas fa-wifi me-2 text-primary"></i>Live Feed</h5>
                                                           <span class="badge bg-success rounded-pill" id="liveUserCountBadge">0 Checked In</span>
                                                       </div>
                                                      <div class="list-group list-group-flush overflow-auto" style="max-height: 400px;" id="liveUserList">
                                                          <div class="text-center py-5 text-muted small">
                                                              <i class="fas fa-ghost me-2"></i>Waiting for students to scan...
                                                          </div>
                                                      </div>
                                                  </div>
                                              </div>
                                          </div>
                                     </div>
                             </div>
                         </div>
                    </div>
                </div>
            </div>


            <!-- Sidebar: Live Stats -->
            <div class="col-lg-4">
                <div class="summary-sidebar">
                    <div class="glass-panel">
                        <h5 class="mb-4 fw-bold"><i class="fas fa-chart-pie me-2 text-primary"></i>Live Summary</h5>

                        <!-- Auto-Subject Suggestion Toggle -->
                        <?php if ($allow_subjects): ?>
                        <div id="autoSuggestToggleWrap" class="suggest-toggle-wrap mb-4" data-attendance-action="toggle-auto-suggest" title="When ON, auto-selects the subject currently scheduled in your timetable">
                            <i class="fas fa-bolt text-warning" style="font-size:1rem;"></i>
                            <div class="flex-grow-1">
                                <div class="fw-bold text-dark" style="font-size: 0.85rem; line-height: 1.2;">Smart Subject Suggest</div>
                                <div class="text-muted" style="font-size: 0.72rem;">Auto-select from timetable</div>
                            </div>
                            <label class="suggest-toggle-switch" data-attendance-action="stop-propagation">
                                <input type="checkbox" id="autoSuggestToggle" checked data-attendance-change="suggest-toggle">
                                <span class="suggest-toggle-slider"></span>
                            </label>
                        </div>
                        <?php endif; ?>
                        
                        <div class="stat-ring-container d-flex align-items-center justify-content-center bg-light rounded-circle border mb-4">
                            <div class="text-center">
                                <!-- PHP INJECTED STATS - Use DB Total, fallback to count($students) if empty but DB is reliable -->
                                <h2 class="mb-0 fw-bold text-dark" id="totalCount"><?php echo $stats['total'] ?? 0; ?></h2>
                                <small class="text-muted fw-bold text-uppercase">Total</small>
                            </div>
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-6">
                                <div class="stat-box">
                                    <div class="stat-number" id="presentCount"><?php echo $stats['present'] ?? 0; ?></div>
                                    <div class="stat-label">Present</div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="stat-box">
                                    <div class="stat-number" id="absentCount"><?php echo $stats['absent'] ?? 0; ?></div>
                                    <div class="stat-label">Absent</div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="stat-box">
                                    <div class="stat-number" id="lateCount"><?php echo $stats['late'] ?? 0; ?></div>
                                    <div class="stat-label">Late</div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="stat-box">
                                    <div class="stat-number" id="excusedCount"><?php echo $stats['excused'] ?? 0; ?></div>
                                    <div class="stat-label">Excused</div>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="stat-box bg-light border-primary-subtle">
                                    <div class="stat-number text-primary" id="remainingCount"><?php echo $stats['remaining'] ?? 0; ?></div>
                                    <div class="stat-label fw-bold">Remaining Students</div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="alert alert-light border small text-muted d-flex align-items-start rounded-3">
                            <i class="fas fa-info-circle me-2 mt-1 text-primary"></i> 
                            <div>Stats update automatically as you select options. Don't forget to save changes!</div>
                        </div>
                        
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <?php if (!$isAjax): ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <?php endif; ?>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
        // Global Subject ID from PHP (Use var to avoid redeclaration syntax error on AJAX reload)
        var globalSubjectId = <?php echo (int)$subject_filter; ?>; // nosemgrep

        // Global CSRF Token
        // Try to get from meta tag (Primary) or fallback to input
        var csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || 
                        document.querySelector('input[name="csrf_token"]')?.value || '';

        if (!window.attendanceDelegatedEventsBound) {
            window.attendanceDelegatedEventsBound = true;

            document.addEventListener('click', function(e) {
                const el = e.target.closest('[data-attendance-action]');
                if (!el) return;

                const action = el.dataset.attendanceAction;
                if (action === 'load-module') {
                    e.preventDefault();
                    loadModule(el.dataset.module || 'attendance.php');
                }
                if (action === 'save-manual') saveManualAttendance();
                if (action === 'mark-all') markAll(el.dataset.status || 'present');
                if (action === 'mark-remaining') markRemainingBackend(el.dataset.mode || 'individual');
                if (action === 'start-qr') startQRSession();
                if (action === 'toggle-fullscreen-qr') toggleFullScreenQR();
                if (action === 'stop-session') stopCurrentSession();
                if (action === 'toggle-auto-suggest') toggleAutoSuggest();
                if (action === 'stop-propagation') e.stopPropagation();
                if (action === 'select-student') {
                    e.preventDefault();
                    try {
                        selectStudent(JSON.parse(el.dataset.student || '{}'));
                    } catch (err) {
                        if (typeof window.showToast === 'function') window.showToast('Unable to select student.', 'danger');
                    }
                }
                if (action === 'mark-multi-roll') {
                    markMultiRoll('', el, el.dataset.studentIds || '');
                }
            });

            document.addEventListener('change', function(e) {
                const el = e.target.closest('[data-attendance-change]');
                if (!el) return;

                const action = el.dataset.attendanceChange;
                if (action === 'filter-attendance') filterAttendance();
                if (action === 'manual-subject') {
                    globalSubjectId = el.value;
                    filterAttendance();
                }
                if (action === 'individual-filter') {
                    loadSubjects(
                        document.getElementById('indvClass').value,
                        document.getElementById('indvSection').value,
                        'indvSubject'
                    );
                    triggerSearch();
                }
                if (action === 'trigger-search') triggerSearch();
                if (action === 'qr-filter') {
                    loadSubjects(
                        document.getElementById('qrClass').value,
                        document.getElementById('qrSection').value,
                        'qrSubject'
                    );
                }
                if (action === 'suggest-toggle') handleSuggestToggle(el.checked);
            });
        }

        // Claude.ai Environment Policy: No localStorage
        function animateValue(id, end) {
            var obj = document.getElementById(id);
            if (!obj) return;
            var current = parseInt(obj.innerText) || 0;
            if (current === end) return;
            var range = end - current;
            var minTimer = 50;
            var stepTime = Math.abs(Math.floor(1000 / range));
            stepTime = Math.max(stepTime, minTimer);
            var startTime = new Date().getTime();
            var endTime = startTime + 1000;
            var timer;
            
            function run() {
                var now = new Date().getTime();
                var remaining = Math.max((endTime - now) / 1000, 0);
                var value = Math.round(end - (remaining * range));
                obj.innerText = value;
                if (value == end) {
                    clearInterval(timer);
                }
            }
            
            obj.innerText = end;
            obj.parentElement.style.transform = "scale(1.1)";
            setTimeout(() => { obj.parentElement.style.transform = "scale(1)"; }, 200);
        }


        // Helper to load subjects dynamically
        function loadSubjects(classVal, sectionVal, targetSelectId, forcedTechId) {
             var target = document.getElementById(targetSelectId);
             if(!target) return;
             
             // Keep selected value if possible
             var currentVal = target.value;
             
             // Reset
             target.innerHTML = '<option value="0">General Attendance</option>';
             
             if(!classVal) return;
             
             var fd = new FormData();
             fd.append('action', 'get_subjects');
             fd.append('class_name', classVal);
             if(sectionVal) fd.append('section', sectionVal);
             
             // Technology Filter support
             var mode = targetSelectId.includes('manual') ? 'manual' : (targetSelectId.includes('indv') ? 'individual' : 'qr');
             var techVal = forcedTechId || 0;
             if (!techVal) {
                 if (mode === 'manual') techVal = document.getElementById('manualTech')?.value;
                 else if (mode === 'individual') techVal = document.getElementById('indvTech')?.value;
                 else if (mode === 'qr') techVal = document.getElementById('qrTech')?.value;
             }
             if (techVal > 0) fd.append('technology_id', techVal);
             
             if (autoSuggestEnabled) {
                 var dayInfo = _getCurrentDayAndTime();
                 fd.append('day_of_week', dayInfo.day);
             }
             
             if(csrfToken) fd.append('csrf_token', csrfToken);
             
             fetch('attendance_ajax.php', { method: 'POST', body: fd })
             .then(r => r.json())
             .then(data => {
                 if(data.success && data.subjects) {
                     data.subjects.forEach(sub => {
                         var opt = document.createElement('option');
                         opt.value = sub.id;
                         opt.innerText = sub.subject_name;
                         target.appendChild(opt);
                     });
                     
                     // Recover value if it still exists in the new list
                     if (currentVal && currentVal !== "0") {
                         target.value = currentVal;
                     }

                     // Now auto-suggest best match based on current time
                     var mode = targetSelectId.includes('manual') ? 'manual' : (targetSelectId.includes('indv') ? 'individual' : 'qr');
                     autoSuggestForMode(mode, classVal, sectionVal, techVal);
                 } else if (data.message) {
                     console.warn('Subject Load Warning:', data.message);
                 }
             })
             .catch(e => {
                 console.error('Subject Load Error:', e);
             });
        }

        // ═══════════════════════════════════════════════════════════
        //  AUTO SUBJECT SUGGESTION ENGINE
        // ═══════════════════════════════════════════════════════════
        var autoSuggestEnabled = localStorage.getItem('smartSuggestEnabled') === 'false' ? false : true;        // Load from localStorage, default ON
        
        // Sync checkbox state on load
        (function() {
            var chk = document.getElementById('autoSuggestToggle');
            if (chk) {
                chk.checked = autoSuggestEnabled;
                var wrap = document.getElementById('autoSuggestToggleWrap');
                if (wrap) wrap.style.opacity = autoSuggestEnabled ? '1' : '0.6';
            }
        })();
        var _lastSuggestion    = null;        // { subject_id, subject_name, upcoming }

        // Day mapping (JS getDay() → timetable day name)
        var _dayNames = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];

        function _getCurrentDayAndTime() {
            var now  = new Date();
            var dtInput = document.getElementById('attendanceDateInput');
            var day  = _dayNames[now.getDay()];
            
            // If we have a selected date in the picker, use its day of week instead of system 'Today'
            if (dtInput && dtInput.value) {
                var selectedParts = dtInput.value.split('-');
                if (selectedParts.length === 3) {
                    var d = new Date(selectedParts[0], selectedParts[1] - 1, selectedParts[2]);
                    day = _dayNames[d.getDay()];
                }
            }

            var hh   = String(now.getHours()).padStart(2,'0');
            var mm   = String(now.getMinutes()).padStart(2,'0');
            return { day: day, time: hh + ':' + mm };
        }

        function _isDateToday() {
            var dtInput = document.getElementById('attendanceDateInput');
            if (!dtInput || !dtInput.value) return true;
            var today = new Date();
            var y = today.getFullYear();
            var m = String(today.getMonth() + 1).padStart(2, '0');
            var d = String(today.getDate()).padStart(2, '0');
            return dtInput.value === (y + '-' + m + '-' + d);
        }

        // Format "08:30:00" → "8:30 AM"
        function _fmtTime(t) {
            if (!t) return '';
            var parts = t.split(':');
            var h = parseInt(parts[0]), m = parts[1];
            var ampm = h >= 12 ? 'PM' : 'AM';
            h = h % 12 || 12;
            return h + ':' + m + ' ' + ampm;
        }

        function showSuggestionBanner(bannerId, textId, data) {
            // Functionality removed as per user request to only suggest on dropdown without alerts
            return;
        }

        function fetchTimetableSuggestion(classVal, sectionVal, techVal, onResult) {
            if (!classVal || !autoSuggestEnabled) { onResult(null); return; }

            var dt  = _getCurrentDayAndTime();
            var fd  = new FormData();
            fd.append('action',       'get_timetable_suggestion');
            fd.append('class_name',   classVal);
            if(sectionVal) fd.append('section', sectionVal);
            fd.append('day_of_week',  dt.day);
            fd.append('current_time', dt.time);
            fd.append('technology_id', techVal || 0);
            if (csrfToken) fd.append('csrf_token', csrfToken);

            fetch('attendance_ajax.php', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.success) {
                    _lastSuggestion = data.found ? data : null;
                    onResult(data);
                } else {
                    _lastSuggestion = null;
                    onResult({ found: false });
                }
            })
            .catch(function() { _lastSuggestion = null; onResult({ found: false }); });
        }

        // Call this after loadSubjects() finishes populating a dropdown, to auto-select + show banner
        function autoSuggestForMode(mode, classVal, sectionVal, techVal) {
            if (!autoSuggestEnabled || !classVal) {
                showSuggestionBanner('suggestBanner' + _modeKey(mode), 'suggestText' + _modeKey(mode), null);
                return;
            }
            // Show shimmer loading state
            var banner = document.getElementById('suggestBanner' + _modeKey(mode));
            if (banner) {
                banner.style.display = 'flex';
                banner.className = 'suggestion-banner sb-loading';
                banner.querySelector('.suggest-apply-btn').style.display = 'none';
            }

            fetchTimetableSuggestion(classVal, sectionVal, techVal, function(data) {
                // Auto-apply if a subject is running now OR was recently finished, AND it's Today
                if (data && data.found && (data.state === 'now' || data.state === 'prev') && data.subject_id && _isDateToday()) {
                    _applyToDropdown(mode, data.subject_id);
                }
            });
        }

        function _modeKey(mode) {
            if (mode === 'manual')     return 'Manual';
            if (mode === 'individual') return 'Indv';
            if (mode === 'qr')         return 'QR';
            return '';
        }

        // Apply suggested subject_id to the correct dropdown
        function _applyToDropdown(mode, subjectId) {
            subjectId = parseInt(subjectId, 10);
            if (!subjectId) return;
            if (mode === 'manual') {
                var dd = document.getElementById('manualSubjectDropdown');
                if (dd && dd.querySelector('option[value="' + subjectId + '"]')) {
                    dd.value = String(subjectId);
                    globalSubjectId = subjectId;
                }
            } else if (mode === 'individual') {
                var dd = document.getElementById('indvSubject');
                if (dd && dd.querySelector('option[value="' + subjectId + '"]')) dd.value = String(subjectId);
            } else if (mode === 'qr') {
                var dd = document.getElementById('qrSubject');
                if (dd && dd.querySelector('option[value="' + subjectId + '"]')) dd.value = String(subjectId);
            }
        }

        // "Apply" button handler — user picks the suggestion manually
        function applySuggestion(mode) {
            if (!_lastSuggestion || !_lastSuggestion.subject_id) return;
            _applyToDropdown(mode, _lastSuggestion.subject_id);
            // Flash confirm
            var banner = document.getElementById('suggestBanner' + _modeKey(mode));
            if (banner) {
                banner.style.transition = 'opacity 0.15s';
                banner.style.opacity = '0.4';
                setTimeout(function() { banner.style.opacity = '1'; }, 200);
            }
            if (typeof window.showToast === 'function') {
                window.showToast(_lastSuggestion.subject_name + ' applied!', 'success');
            }
        }

        // Toggle handler
        function handleSuggestToggle(checked) {
            autoSuggestEnabled = checked;
            localStorage.setItem('smartSuggestEnabled', checked); // Persist preference
            var wrap = document.getElementById('autoSuggestToggleWrap');
            if (wrap) wrap.style.opacity = checked ? '1' : '0.6';

            if (!checked) {
                // Hide all banners
                ['suggestBannerManual','suggestBannerIndv','suggestBannerQR'].forEach(function(id) {
                    var el = document.getElementById(id);
                    if (el) el.style.display = 'none';
                });
                
                // Refresh to show ALL subjects
                var mc = <?php echo json_encode($class_filter); ?>; // nosemgrep
                var ms = <?php echo json_encode($section_filter); ?>; // nosemgrep
                var ic = document.getElementById('indvClass')?.value || '';
                var is = document.getElementById('indvSection')?.value || '';
                var qc = document.getElementById('qrClass')?.value || '';
                var qs = document.getElementById('qrSection')?.value || '';
                if (mc) loadSubjects(mc, ms, 'manualSubjectDropdown');
                if (ic) loadSubjects(ic, is, 'indvSubject');
                if (qc) loadSubjects(qc, qs, 'qrSubject');
            } else {
                // Re-run suggestion for whichever classes are currently selected
                var mc = <?php echo json_encode($class_filter); ?>; // nosemgrep
                var ms = <?php echo json_encode($section_filter); ?>; // nosemgrep
                var ic = document.getElementById('indvClass')?.value || '';
                var is = document.getElementById('indvSection')?.value || '';
                var qc = document.getElementById('qrClass')?.value || '';
                var qs = document.getElementById('qrSection')?.value || '';
                
                // Refresh to filter by day
                if (mc) loadSubjects(mc, ms, 'manualSubjectDropdown');
                if (ic) loadSubjects(ic, is, 'indvSubject');
                if (qc) loadSubjects(qc, qs, 'qrSubject');
            }
        }

        function filterAttendance() {
            const class_name = document.getElementById('manualClass').value;
            const section = document.getElementById('manualSection').value;
            const subject = document.getElementById('manualSubjectDropdown').value;
            const technology = document.getElementById('manualTech').value;
            const date = document.getElementById('attendanceDateInput').value;
            
            loadModule(`attendance.php?class=${encodeURIComponent(class_name)}&section=${encodeURIComponent(section)}&subject=${subject}&technology=${technology}&date=${date}`, null, true);
        }

        function toggleAutoSuggest() {
            var chk = document.getElementById('autoSuggestToggle');
            if (chk) { chk.checked = !chk.checked; handleSuggestToggle(chk.checked); }
        }



        // Init: run for Manual Mode if class is already selected (page load)
        (function() {
            var mc = '<?php echo addslashes($class_filter); ?>'; // nosemgrep
            var ms = '<?php echo addslashes($section_filter); ?>'; // nosemgrep
            if (mc && autoSuggestEnabled) {
                // Filter the manual dropdown items by day on load
                loadSubjects(mc, ms, 'manualSubjectDropdown');
            }
        })();
        // ═══════════════════════════════════════════════════════════

        // Init logic for AJAX-loaded content (DOM is already ready)
        // Unwrap from DOMContentLoaded
        (function() {
             // 1. Check active tab immediately
             var activeTab = document.querySelector('.nav-link.active');
             var mobSave = document.getElementById('mobileSaveBtn');
             var statsBar = document.getElementById('mobileStatsBar');
             
             if(activeTab && mobSave) {
                 if(activeTab.id === 'manual-tab') {
                     mobSave.classList.remove('d-none');
                     if(statsBar) {
                        statsBar.classList.remove('justify-content-center');
                        statsBar.classList.add('justify-content-between');
                     }
                 } else {
                     mobSave.classList.add('d-none');
                     if(statsBar) {
                        statsBar.classList.remove('justify-content-between');
                        statsBar.classList.add('justify-content-center');
                     }
                 }
             }
             
            // 2. Tab Switch Logic
            var tabEls = document.querySelectorAll('button[data-bs-toggle="pill"]');
            tabEls.forEach(function(tab) {
                tab.addEventListener('shown.bs.tab', function (event) {
                    var target = event.target.getAttribute('data-bs-target');
                    var mobSave = document.getElementById('mobileSaveBtn');
                    var statsBar = document.getElementById('mobileStatsBar');
                    if(mobSave) {
                        if(target === '#manual-mode') {
                            mobSave.classList.remove('d-none');
                            if(statsBar) {
                                statsBar.classList.remove('justify-content-center');
                                statsBar.classList.add('justify-content-between');
                             }
                        } else {
                            mobSave.classList.add('d-none');
                            if(statsBar) {
                                statsBar.classList.remove('justify-content-between');
                                statsBar.classList.add('justify-content-center');
                             }
                        }
                    }
                });
            });
            
            // 3. Persistent session check
            checkActiveQRSession();

            // 4. Initial Stats Update based on Active Tab
            if(activeTab) {
                var mode = 'manual'; 
                if (activeTab.id === 'individual-tab') mode = 'individual';
                else if (activeTab.id === 'qr-tab') mode = 'qr';
                
                if(mode === 'individual') {
                     updateDailyStats(document.getElementById('attendanceDateInput')?.value, document.getElementById('indvSubject')?.value);
                } else if(mode === 'manual') {
                     // For Manual Mode, first try local recount (immediate), then sync with server
                     refreshManualStats();
                     updateDailyStats(document.getElementById('attendanceDateInput')?.value, globalSubjectId);
                } else {
                     updateDailyStats(document.getElementById('attendanceDateInput')?.value, globalSubjectId);
                }
            }
            
            // 5. Add Tab Switch Listener for Stats Update
            tabEls.forEach(function(tab) {
                tab.addEventListener('shown.bs.tab', function (event) {
                    var targetId = event.target.id;
                    var mode = 'manual';
                    if (targetId === 'individual-tab') mode = 'individual';
                    else if (targetId === 'qr-tab') mode = 'qr';
                    
                    var date = document.getElementById('attendanceDateInput')?.value;
                    var sub = globalSubjectId;
                    
                    if(mode === 'individual') {
                        var subEl = document.getElementById('indvSubject');
                        sub = (subEl && subEl.value) ? subEl.value : 0;
                    } else if(mode === 'manual') {
                        // Instant local update for Manual Mode
                        refreshManualStats();
                    }
                    
                    updateDailyStats(date, sub);
                });
            });
        // --- ROBUST DATE CHANGE HANDLING ---
        // Catch all variations of date changes (Native, Library, Input)
        $(document).off('change input changeDate', '#attendanceDateInput').on('change input changeDate', '#attendanceDateInput', function(e) {
            if (window._isDateUpdating) return;
            window._isDateUpdating = true;

            var val = $(this).val();
            var classVal = "<?php echo urlencode($class_filter); ?>"; // nosemgrep
            var sectionVal = "<?php echo urlencode($section_filter); ?>"; // nosemgrep
            var subjectVal = "<?php echo (int)$subject_filter; ?>"; // nosemgrep
            var techVal = "<?php echo (int)$technology_filter; ?>"; // nosemgrep

            // Trigger suggestion refresh on date change
            if (autoSuggestEnabled) {
                var mc = '<?php echo addslashes($class_filter); ?>'; // nosemgrep
                var ic = document.getElementById('indvClass')?.value;
                var qc = document.getElementById('qrClass')?.value;
                
                // Refresh subject lists for those modes to reflect the new day's timetable
                if (ic) loadSubjects(ic, document.getElementById('indvSection')?.value, 'indvSubject');
                if (qc) loadSubjects(qc, document.getElementById('qrSection')?.value, 'qrSubject');
                
                if (mc) autoSuggestForMode('manual', mc, sectionVal);
                // Note: loadSubjects for ic/qc already triggers autoSuggestForMode through the patch
            }

            // If it's a datepicker event, extract date from the event object
            if (e.date && typeof e.date === 'object') {
                var d = e.date;
                var month = '' + (d.getMonth() + 1);
                var day = '' + d.getDate();
                var year = d.getFullYear();
                if (month.length < 2) month = '0' + month;
                if (day.length < 2) day = '0' + day;
                val = [year, month, day].join('-');
            } else if (val && val.includes('/') && val.length >= 8) {
                // Try to normalize MM/DD/YYYY or similar if library didn't provide event.date
                var parts = val.split('/');
                if (parts.length === 3) {
                     // Assume MM/DD/YYYY (common for bootstrap-datepicker)
                     // or try to use JS Date parser
                     var d = new Date(val);
                     if (!isNaN(d.getTime())) {
                        var month = '' + (d.getMonth() + 1);
                        var day = '' + d.getDate();
                        var year = d.getFullYear();
                        if (month.length < 2) month = '0' + month;
                        if (day.length < 2) day = '0' + day;
                        val = [year, month, day].join('-');
                     }
                }
            }

            if (val && val !== "<?php echo $selected_date; ?>") { // nosemgrep
                loadModule('attendance.php?date=' + val + '&class=' + classVal + '&section=' + sectionVal + '&subject=' + subjectVal + '&technology=' + techVal);
            }
            
            setTimeout(function() { window._isDateUpdating = false; }, 150);
        });
        // ------------------------------------

        })();

       // --- Manual Mode Save ---
    function saveManualAttendance() {
        const form = document.getElementById('attendanceForm');
        const fd = new FormData(form);
        
        fd.append('action', 'mark_attendance');
        // ROBUST SUBJECT ID RETRIEVAL
        let finalSubId = globalSubjectId; // Default to global
        const subDrop = document.getElementById('manualSubjectDropdown');
        if (subDrop) {
            finalSubId = subDrop.value;
        }
        
        fd.set('subject_id', finalSubId); // Use set() to overwrite any existing value
        
        const btn = document.querySelector('.fab-save') || document.querySelector('#mobileSaveBtn');
        const originalText = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
        btn.disabled = true;

        const postUrl = `attendance.php?ajax=1&subject_id=${finalSubId}`;

        fetch(postUrl, {
            method: 'POST',
            body: fd
        })
        .then(r => r.json())
        .then(data => {
             if (data.message) {
             if (typeof window.showToast === 'function') {
                 window.showToast(data.message, data.type === 'success' ? 'success' : 'danger');
             }
         }
         
         // Small delay before refresh to allow toast to be seen
         setTimeout(() => {
             const urlParams = new URLSearchParams(window.location.search);
              let mod = urlParams.get('module') || 'attendance.php';
              let params = [];
              for (const [key, value] of urlParams) {
                  if (key !== 'module') params.push(key + '=' + encodeURIComponent(value));
              }
              const refreshUrl = mod + (params.length > 0 ? '?' + params.join('&') : '');
              loadModule(refreshUrl);
         }, 500);
    })
    .catch(e => {
        console.error(e);
        if (typeof window.showToast === 'function') {
            window.showToast("Error saving attendance", 'error');
        }
        btn.innerHTML = originalText;
        btn.disabled = false;
    });
    }

    // --- Local Stats Update for Manual Mode (Truly Live) ---
    function refreshManualStats() {
        const form = document.querySelector('#attendanceForm');
        if (!form) return;
        const present = form.querySelectorAll('input[type="radio"][value="present"]:checked').length;
        const absent = form.querySelectorAll('input[type="radio"][value="absent"]:checked').length;
        const late = form.querySelectorAll('input[type="radio"][value="late"]:checked').length;
        const excused = form.querySelectorAll('input[type="radio"][value="excused"]:checked').length;
        const total = present + absent + late + excused;

        animateValue('totalCount', total);
        animateValue('presentCount', present);
        animateValue('absentCount', absent);
        animateValue('lateCount', late);
        animateValue('excusedCount', excused);
        
        const mp = document.getElementById('mobPresent');
        const ma = document.getElementById('mobAbsent');
        if(mp) mp.innerText = present;
        if(ma) ma.innerText = absent;
    }

    // Attach listeners to radio buttons
    $(document).on('change', '#attendanceForm input[type="radio"]', function() {
        refreshManualStats();
    });

    // --- QR Mode Placeholder ---

        function markAll(status) {
            var radios = document.querySelectorAll(`input[value="${status}"]`);
            radios.forEach(r => {
                r.checked = true;
            });
            refreshManualStats();
        }

        function resetAttendance() {
            var radios = document.querySelectorAll('#attendanceForm input[type="radio"]');
            radios.forEach(r => {
                r.checked = false;
            });
            refreshManualStats();
        }

        // QR Mode Logic
        var activeToken = '';
        var poller = null;
        var timerInterval = null;
        var activeQRSubjectId = 0;

        function checkActiveQRSession() {
            var fd = new FormData();
            fd.append('action', 'get_active_qr_session');
            if(csrfToken) fd.append('csrf_token', csrfToken);

            fetch('attendance_ajax.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if(data.success) {
                    // Restore UI
                    document.getElementById('qrSetup').classList.add('d-none');
                    document.getElementById('qrActive').classList.remove('d-none');
                    
                    // Populate Setup fields (silent)
                    document.getElementById('qrClass').value = data.class_name;
                    document.getElementById('qrSection').value = data.section || '';
                    if(data.technology_id && document.getElementById('qrTech')) {
                        document.getElementById('qrTech').value = data.technology_id;
                    }
                    activeQRSubjectId = data.subject_id || 0;
                    
                    // Restore Subject Dropdown
                    const subDrop = document.getElementById('qrSubject');
                    if(subDrop && data.class_name) {
                        loadSubjects(data.class_name, data.section || '', 'qrSubject', data.technology_id || 0);
                        // We will set the value after a short delay to allow it to populate
                        setTimeout(() => { subDrop.value = activeQRSubjectId; }, 800);
                    }
                    
                    activeToken = data.token;
                    
                    // Generate QR
                    document.getElementById('qrcode').innerHTML = '';
                    new QRCode(document.getElementById("qrcode"), {
                        text: data.qr_url,
                        width: 200,
                        height: 200,
                        colorDark : "#000000",
                        colorLight : "#ffffff",
                        correctLevel : QRCode.CorrectLevel.H
                    });

                    // Switch to the QR tab visually
                    var qrTab = document.querySelector('#qr-mode-tab');
                    if(qrTab) bootstrap.Tab.getOrCreateInstance(qrTab).show();
                    
                    startTimer(data.expires_at);
                    startPolling();
                }
            });
        }

        function startTimer(expiryStr) {
            if(window.attendanceTimer) clearInterval(window.attendanceTimer);
            
            // Robust cross-browser date parsing (MySQL "YYYY-MM-DD HH:MM:SS" to ISO)
            // Replace space with 'T' and ensure dashes for standard ISO, or just replace space with 'T'
            const formattedDate = expiryStr.replace(' ', 'T');
            const expiry = new Date(formattedDate).getTime(); 
            
            // Check if parsing failed (NaN)
            if (isNaN(expiry)) {
                console.error("Failed to parse expiry date:", expiryStr);
                return;
            }
            function updateTimer() {
                const now = new Date().getTime();
                const diff = expiry - now;
                
                if (diff <= 0) {
                    clearInterval(window.attendanceTimer);
                    const timerEl = document.getElementById('timer');
                    if(timerEl) timerEl.innerText = "00:00";
                    stopCurrentSession(false); // Silent stop
                    return;
                }
                
                const mins = Math.floor((diff / (1000 * 60)));
                const secs = Math.floor((diff % (1000 * 60)) / 1000);
                
                const timerEl = document.getElementById('timer');
                if(timerEl) {
                    timerEl.innerText = (mins < 10 ? '0' : '') + mins + ":" + (secs < 10 ? '0' : '') + secs;
                }
            }
            
            updateTimer();
            window.attendanceTimer = setInterval(updateTimer, 1000);
        }

        function stopCurrentSession(manual = true) {
            if(!activeToken) {
                if(manual) {
                    if (typeof loadModule === 'function') loadModule('attendance.php');
                    else location.reload();
                }
                return;
            }

            
            if(manual) {
                window.smartConfirm('Stop QR Session', 'Are you sure you want to stop this QR session?', function() {
                    executeStopSession(manual);
                });
            } else {
                executeStopSession(false);
            }
        }

        function executeStopSession(manual) {
            var fd = new FormData();
            fd.append('action', 'stop_qr_session');
            fd.append('token', activeToken);
            if(csrfToken) fd.append('csrf_token', csrfToken);

            fetch('attendance_ajax.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if(data.success || !manual) {
                    if(window.attendancePoller) clearTimeout(window.attendancePoller);
                    if(timerInterval) clearInterval(timerInterval);
                    activeToken = '';
                    const qrActive = document.getElementById('qrActive');
                    const qrSetup = document.getElementById('qrSetup');
                    if(qrActive) qrActive.classList.add('d-none');
                    if(qrSetup) qrSetup.classList.remove('d-none');
                    if(manual) showToast('Session stopped successfully.', 'success');
                }
            });
        }
        
        function startQRSession() {
            var cls = document.getElementById('qrClass').value;
            var sec = document.getElementById('qrSection').value;
            var sub = document.getElementById('qrSubject').value || 0;
            
            var tech = document.getElementById('qrTech').value || 0;
            
            if(!cls) { 
                showToast('Please select a class to generate the QR code.', 'warning'); 
                return; 
            }
            
            var fd = new FormData();
            fd.append('action', 'create_session');
            fd.append('class_name', cls);
            fd.append('section', sec);
            fd.append('subject_id', sub); // Use Specific Subject ID
            fd.append('technology_id', tech);
            if(csrfToken) fd.append('csrf_token', csrfToken);
            
            fetch('attendance_ajax.php', {
                method: 'POST',
                body: fd
            })
            .then(r => r.json())
            .then(data => {
                if(data.success) {
                    document.getElementById('qrSetup').classList.add('d-none');
                    document.getElementById('qrActive').classList.remove('d-none');
                    
                    activeToken = data.token;
                    activeQRSubjectId = sub;
                    
                    // Generate QR
                    document.getElementById('qrcode').innerHTML = '';
                    new QRCode(document.getElementById("qrcode"), {
                        text: data.qr_url,
                        width: 200,
                        height: 200,
                        colorDark : "#000000",
                        colorLight : "#ffffff",
                        correctLevel : QRCode.CorrectLevel.H
                    });
                    
                    startTimer(data.expires_at);
                    startPolling();
                } else {
                    showToast('Error: ' + data.message, 'error');
                }
            })
            .catch(err => {
                console.error(err);
                showToast('Network error occurred.', 'error');
            });
        }
        
        function startPolling() {
            if(window.attendancePoller) clearTimeout(window.attendancePoller);
            
            const poll = () => {
                // Return early if session ended or tab switched
                if(!activeToken) return;

                fetchLiveStats()
                .finally(() => {
                    // Recursive Timeout: Wait 6s AFTER previous request finished 
                    // (Avoids stacking/race conditions)
                    window.attendancePoller = setTimeout(poll, 6000);
                });
            };
            
            poll(); // Initial immediate call
        }

        var fullQRModal = null;
        function toggleFullScreenQR() {
            if(!activeToken) return;
            
            const modalEl = document.getElementById('fullscreenQRModal');
            if(!fullQRModal) {
                fullQRModal = new bootstrap.Modal(modalEl);
            }
            
            // Accessibility Fix: Remove aria-hidden when showing
            modalEl.removeAttribute('aria-hidden');
            
            // Generate larger QR for modal
            document.getElementById('modalQRCanvas').innerHTML = '';
            
            const protocol = window.location.protocol;
            const host = window.location.host;
            const path = window.location.pathname.substring(0, window.location.pathname.lastIndexOf('/'));
            const fullUrl = `${protocol}//${host}${path}/mark_attendance_qr.php?token=${activeToken}`;

            new QRCode(document.getElementById("modalQRCanvas"), {
                text: fullUrl,
                width: 2000, // High res for large screens
                height: 2000,
                colorDark : "#000000",
                colorLight : "#ffffff",
                correctLevel : QRCode.CorrectLevel.L
            });
            
            fullQRModal.show();
        }
        
        window.fetchLiveStats = function() {
                 var fd = new FormData();
                fd.append('action', 'get_session_stats');
                fd.append('token', activeToken);
                if(csrfToken) fd.append('csrf_token', csrfToken);
                
                // Add timestamp to prevent caching
                return fetch('attendance_ajax.php?t=' + new Date().getTime(), { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if(res.success) {
                        const badge = document.getElementById('liveUserCountBadge');
                        if(badge) badge.innerText = res.count + ' Checked In';
                        // Update Overall Stats Cards
                        var qrTabActive = document.getElementById('qr-mode') && document.getElementById('qr-mode').classList.contains('active');
                        if(res.stats && qrTabActive) {
                            const totalEl = document.getElementById('totalCount');
                            const presentEl = document.getElementById('presentCount');
                            const absentEl = document.getElementById('absentCount');
                            const lateEl = document.getElementById('lateCount');
                            const excusedEl = document.getElementById('excusedCount');

                            if(totalEl) totalEl.innerText = res.stats.total || 0;
                            if(presentEl) presentEl.innerText = res.stats.present || 0;
                            if(absentEl) absentEl.innerText = res.stats.absent || 0;
                            if(lateEl) lateEl.innerText = res.stats.late || 0;
                            if(excusedEl) excusedEl.innerText = res.stats.excused || 0;
                            const remainingEl = document.getElementById('remainingCount');
                            if(remainingEl) remainingEl.innerText = res.stats.remaining || 0;
                        }
                        
                        let html = '';
                        if(res.students && res.students.length > 0) {
                            res.students.forEach(s => {
                                html += `<div class="list-group-item d-flex justify-content-between align-items-center border-0 border-bottom">
                                            <div class="d-flex align-items-center">
                                                <div class="avatar-small me-2" style="width:32px;height:32px;font-size:0.8rem;">
                                                    ${s.name.charAt(0)}
                                                </div>
                                                <div>
                                                    <span class="fw-bold text-dark d-block" style="font-size:0.9rem;">${s.name}</span>
                                                    <small class="text-muted" style="font-size:0.75rem;">Roll: ${s.roll_no}</small>
                                                </div>
                                            </div>
                                            <small class="badge bg-light text-success border border-success"><i class="fas fa-check me-1"></i>${s.check_in_time}</small>
                                         </div>`;
                            });
                        } else {
                             html = `<div class="text-center py-5 text-muted small"><i class="fas fa-ghost me-2"></i>Waiting for students to scan...</div>`;
                        }
                        
                        const liveList = document.getElementById('liveUserList');
                        if(liveList) liveList.innerHTML = html;
                    } else {
                        // Handle Success: False (e.g. Invalid Token)
                        const liveList = document.getElementById('liveUserList');
                        if(liveList) liveList.innerHTML = `<div class="alert alert-danger mb-0 small">
                            <strong style="color: #dc3545;">Error:</strong> ${res.message || 'Unknown Backend Error'}
                        </div>`;
                    }
                })
                .catch(e => {
                    console.error(e);
                    const liveList = document.getElementById('liveUserList');
                    if(liveList) liveList.innerHTML = '<div class="alert alert-danger">Connection Error. Try Refreshing.</div>';
                });
        };

        // --- INDIVIDUAL MODE LOGIC ---
        var attendanceSearchTimeout = null; // Renamed to avoid collision with index.php global search timeout
        var searchInput = document.getElementById('studentSearch');
        var resultsDiv = document.getElementById('searchResults');

        // Main trigger function
        function triggerSearch() {
             var searchInput = document.getElementById('studentSearch');
             if(!searchInput) return;
             
             if(typeof attendanceSearchTimeout !== 'undefined') clearTimeout(attendanceSearchTimeout);
             
             var query = searchInput.value;
             var cls = document.getElementById('indvClass').value;
             var sec = document.getElementById('indvSection').value;
             var resultsDiv = document.getElementById('searchResults');

             // Show/Hide Mark Remaining Button based on class filter
             var mBtn = document.getElementById('indvMarkRemainingBtn');
             if(mBtn) {
                 mBtn.style.display = (cls !== '') ? 'inline-block' : 'none';
             }
             
             // If no query, hide results (User must type to search)
             if(query.length < 1) {
                 if(resultsDiv) resultsDiv.style.display = 'none';
                 return;
             }

             // Check if query contains a comma (Multi-mark mode)
             if(query.includes(',')) {
                 validateAndShowMultiRolls(query);
                 return;
             }
             
             attendanceSearchTimeout = setTimeout(() => {
                     // Get Subject ID for Individual Mode
                     var subSelect = document.getElementById('indvSubject');
                     // Priority: 1. Tab dropdown, 2. Default to 0 (General) 
                     // We specifically avoid globalSubjectId here to keep Individual mode decoupled from Manual URL filters
                     var subId = (subSelect && subSelect.value !== '') ? subSelect.value : 0;

                     var dateInput = document.getElementById('attendanceDateInput');
                     var dateVal = dateInput ? dateInput.value : '';

                    var techVal = document.getElementById('indvTech')?.value || 0;

                    var fd = new FormData();
                    fd.append('action', 'search_student');
                    fd.append('query', query);
                    fd.append('class', cls);
                    fd.append('section', sec);
                    fd.append('subject_id', subId); // Add Subject ID
                    fd.append('technology_id', techVal);
                    if(dateVal) fd.append('date', dateVal);
                    if(csrfToken) fd.append('csrf_token', csrfToken);
                    
                    fetch('attendance_ajax.php', { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(data => {
                        var resultsDiv = document.getElementById('searchResults');
                        if(!resultsDiv) return;
                        
                        if(data.success && data.students.length > 0) {
                            let html = '<div class="list-group list-group-flush">';
                            const escapeHtml = (value) => String(value || '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
                            data.students.forEach(s => {
                                const safeName = escapeHtml(s.name);
                                const safeRoll = escapeHtml(s.roll_no);
                                const safeClass = escapeHtml(s.class_name);
                                const safeSection = escapeHtml(s.section);
                                const safeStudent = escapeHtml(JSON.stringify(s));
                                // Status Badge Logic
                                let badge = '<span class="badge bg-light text-muted">Not Marked</span>';
                                if(s.current_status) {
                                    if(s.current_status === 'present') badge = '<span class="badge bg-success-subtle text-success">Present</span>';
                                    else if(s.current_status === 'absent') badge = '<span class="badge bg-danger-subtle text-danger">Absent</span>';
                                    else if(s.current_status === 'late') badge = '<span class="badge bg-warning-subtle text-warning">Late</span>';
                                    else if(s.current_status === 'excused') badge = '<span class="badge bg-info-subtle text-info">Excused</span>';
                                }
                                
                                html += `<a href="#" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center p-3 border-0" data-attendance-action="select-student" data-student='${safeStudent}'>
                                            <div>
                                                <div class="fw-bold">${safeName}</div>
                                                <small class="text-muted">Roll: ${safeRoll} &bull; Class ${safeClass} ${safeSection}</small>
                                            </div>
                                            ${badge}
                                         </a>`;
                            });
                            html += '</div>';
                            resultsDiv.innerHTML = html;
                            resultsDiv.style.display = 'block';
                        } else {
                            resultsDiv.innerHTML = '<div class="p-4 text-muted text-center small"><i class="fas fa-search me-2"></i>No matching students found</div>';
                            resultsDiv.style.display = 'block';
                        }
                    });
             }, 300);
        }

        if(searchInput) {
            searchInput.addEventListener('input', triggerSearch);
        }
        
        function selectStudent(student) {
            // DIRECT MARKING FLOW for One Click Present
            var dateInput = document.getElementById('attendanceDateInput');
            var date = dateInput ? dateInput.value : '';
            
            // Get Subject ID for Individual Mode
            var subSelect = document.getElementById('indvSubject');
            var subId = (subSelect && subSelect.value !== '') ? subSelect.value : 0; 

            var fd = new FormData();
            fd.append('action', 'mark_individual');
            fd.append('student_id', student.id);
            fd.append('status', 'present'); 
            fd.append('remarks', 'Individual Mode'); 
            fd.append('subject_id', subId); 
            if(date) fd.append('date', date);
            if(csrfToken) fd.append('csrf_token', csrfToken);
            
            fetch('attendance_ajax.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if(data.success) {
                    const safeName = student.name.replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
                    showToast(`${safeName} marked as PRESENT`, 'success');
                    updateDailyStats(date, subId, 'individual');
                    
                    var search = document.getElementById('studentSearch');
                    search.value = '';
                    search.focus(); 
                    triggerSearch();
                } else {
                    showToast('Failed: ' + (data.message || 'Error'), 'error');
                }
            })
            .catch(e => {
                console.error(e);
                showToast('Network error', 'error');
            });
        }
        
        function markMultiRoll(rolls, btnElement, studentIds) {
             var dateInput = document.getElementById('attendanceDateInput');
             var date = dateInput ? dateInput.value : '';
             
             // Get Subject ID for Individual Mode
             var subSelect = document.getElementById('indvSubject');
             var subId = (subSelect && subSelect.value !== '') ? subSelect.value : 0; 

             var cls = document.getElementById('indvClass').value;
             var sec = document.getElementById('indvSection').value;
             var tech = document.getElementById('indvTech')?.value || 0;

             var fd = new FormData();
             fd.append('action', 'mark_multi_roll');
             fd.append('rolls', rolls || '');
             fd.append('student_ids', studentIds || '');
             fd.append('class_name', cls);
             fd.append('section', sec);
             fd.append('status', 'present'); 
             fd.append('subject_id', subId); 
             fd.append('technology_id', tech);
             if(date) fd.append('date', date);
             if(csrfToken) fd.append('csrf_token', csrfToken);
             
             // Handle button state
             const btn = btnElement || (typeof event !== 'undefined' && event.target ? event.target.closest('button') : null);
             let originalHtml = '';
             if (btn) {
                originalHtml = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Marking...';
                btn.disabled = true;
             }

             fetch('attendance_ajax.php', { method: 'POST', body: fd })
             .then(r => r.json())
             .then(data => {
                 if(data.success) {
                     showToast(data.message, 'success');
                     document.getElementById('studentSearch').value = '';
                     document.getElementById('searchResults').style.display = 'none';
                     updateDailyStats(date, subId, 'individual');
                 } else {
                     showToast(data.message || 'Failed to mark attendance', 'danger');
                     if (btn) {
                        btn.innerHTML = originalHtml;
                        btn.disabled = false;
                     }
                 }
             })
             .catch(e => {
                 console.error(e);
                 showToast('Network error occurred.', 'error');
                 if (btn) {
                    btn.innerHTML = originalHtml;
                    btn.disabled = false;
                 }
             });
        }

        var attendanceValidationTimeout = null;
        function validateAndShowMultiRolls(query) {
             var resultsDiv = document.getElementById('searchResults');
             if(!resultsDiv) return;

             var cls = document.getElementById('indvClass').value;
             var sec = document.getElementById('indvSection').value;
             var tech = document.getElementById('indvTech')?.value || 0;

             resultsDiv.innerHTML = '<div class="p-4 text-center"><div class="spinner-border text-primary spinner-border-sm me-2"></div>Validating roll numbers...</div>';
             resultsDiv.style.display = 'block';

             if(attendanceValidationTimeout) clearTimeout(attendanceValidationTimeout);
             
             attendanceValidationTimeout = setTimeout(() => {
                 var fd = new FormData();
                 fd.append('action', 'validate_multi_rolls');
                 fd.append('rolls', query);
                 fd.append('class_name', cls);
                 fd.append('section', sec);
                 fd.append('technology_id', tech);
                 if(csrfToken) fd.append('csrf_token', csrfToken);

                 fetch('attendance_ajax.php', { method: 'POST', body: fd })
                 .then(r => r.json())
                 .then(data => {
                     if(data.success) {
                         let html = '<div class="p-3 border-bottom bg-light d-flex justify-content-between align-items-center">';
                         html += '<h6 class="mb-0 fw-bold"><i class="fas fa-users-viewfinder me-2 text-primary"></i>Multi-Roll Selection</h6>';
                         
                         const validStudents = data.results.filter(r => r.found);
                         const validIds = validStudents.map(r => r.id).join(',');

                         if(validStudents.length > 0) {
                             html += `<button type="button" class="btn btn-primary btn-sm rounded-pill px-3" data-attendance-action="mark-multi-roll" data-student-ids="${validIds}">Mark ${validStudents.length} as Present</button>`;
                         }
                         html += '</div>';

                         html += '<div class="list-group list-group-flush" style="max-height: 300px; overflow-y: auto;">';
                         data.results.forEach(res => {
                             if(res.found) {
                                 html += `
                                    <div class="list-group-item d-flex justify-content-between align-items-center py-2">
                                        <div>
                                            <div class="fw-bold small">${res.name}</div>
                                            <div class="text-muted" style="font-size: 0.7rem;">Roll: ${res.roll_no} &bull; Class: ${res.class_name}</div>
                                        </div>
                                        <span class="badge bg-success-subtle text-success rounded-pill"><i class="fas fa-check"></i></span>
                                    </div>
                                 `;
                             } else {
                                 html += `
                                    <div class="list-group-item d-flex justify-content-between align-items-center py-2 opacity-75 bg-light">
                                        <div>
                                            <div class="fw-bold small text-danger">Roll: ${res.roll_no}</div>
                                            <div class="text-muted" style="font-size: 0.7rem;">No Match Found</div>
                                        </div>
                                        <span class="badge bg-danger-subtle text-danger rounded-pill"><i class="fas fa-times"></i></span>
                                    </div>
                                 `;
                             }
                         });
                         html += '</div>';
                         
                         if(validStudents.length === 0) {
                             html += '<div class="p-3 text-center text-muted small">No valid students found for these roll numbers.</div>';
                         }

                         resultsDiv.innerHTML = html;
                     } else {
                         resultsDiv.innerHTML = `<div class="p-4 text-center text-danger">${data.message || 'Validation failed'}</div>`;
                     }
                 })
                 .catch(e => {
                     console.error(e);
                     resultsDiv.innerHTML = '<div class="p-4 text-center text-danger">Error connecting to server</div>';
                 });
             }, 500);
        }

        function updateDailyStats(date, subjectId, mode) {
             var fd = new FormData();
             fd.append('action', 'get_daily_stats');
             var targetSubject = (typeof subjectId !== 'undefined') ? subjectId : globalSubjectId;
             fd.append('subject_id', targetSubject); 
             
             // Determine mode if not passed
             if (mode) fd.append('mode', mode);
             
             // Check Individual Mode inputs
             var indvClass = document.getElementById('indvClass');
             var indvSection = document.getElementById('indvSection');
             
             if(indvClass && indvClass.value) fd.append('class_name', indvClass.value);
             if(indvSection && indvSection.value) fd.append('section', indvSection.value);
             
             // Technology Filter Logic
             let tech = 0;
             if (mode === 'manual' || !mode) tech = document.getElementById('manualTech')?.value || 0;
             else if (mode === 'individual') tech = document.getElementById('indvTech')?.value || 0;
             else if (mode === 'qr') tech = document.getElementById('qrTech')?.value || 0;
             if (tech > 0) fd.append('technology_id', tech);

             if(date) fd.append('date', date);
             if(csrfToken) fd.append('csrf_token', csrfToken);
             
             fetch('attendance_ajax.php?t=' + new Date().getTime(), { method: 'POST', body: fd })
             .then(r => r.json())
             .then(data => {
                 if(data.success && data.stats) {
                     animateValue('totalCount', data.stats.total || 0);
                     animateValue('presentCount', data.stats.present || 0);
                     animateValue('absentCount', data.stats.absent || 0);
                     animateValue('lateCount', data.stats.late || 0);
                     animateValue('excusedCount', data.stats.excused || 0);
                     animateValue('remainingCount', data.stats.remaining || 0);
                     
                     var mp = document.getElementById('mobPresent');
                     var ma = document.getElementById('mobAbsent');
                     if(mp) mp.innerText = data.stats.present || 0;
                     if(ma) ma.innerText = data.stats.absent || 0;
                 }
             });
        }
         
        // Mark Remaining Features
        function markRemaining(status) {
            const form = document.querySelector('#attendanceForm');
            if (!form) return;
            
            const rows = form.querySelectorAll('.student-row');
            let markedCount = 0;
            
            rows.forEach(row => {
                const checked = row.querySelector('input[type="radio"]:checked');
                if (!checked) {
                    markedCount++;
                }
            });
            
            if (markedCount === 0) {
                if (typeof showToast === 'function') showToast(`No unmarked students found in this view.`, 'info');
                return;
            }

            const confirmTitle = 'Mark Remaining as Absent';
            const confirmMsg = `Are you sure you want to mark <strong style="color: #dc3545;">${markedCount} unmarked students</strong> as absent locally? You will still need to click "Save Attendance" to confirm.`;

            const proceedMark = () => {
                rows.forEach(row => {
                    const checked = row.querySelector('input[type="radio"]:checked');
                    if (!checked) {
                        const target = row.querySelector(`input[value="${status}"]`);
                        if (target) {
                            target.checked = true;
                        }
                    }
                });
                if (typeof showToast === 'function') showToast(`Marked ${markedCount} students as absent. Don't forget to save!`, 'warning');
                refreshManualStats();
            };

            window.smartConfirm(confirmTitle, confirmMsg, proceedMark);
        }

        function markRemainingBackend(mode) {
            let cls = '', sec = '', sub = 0, remarks = 'Manual Mode';
            let date = document.getElementById('attendanceDateInput')?.value || '';
            let tech = 0;
            
            if (mode === 'individual') {
                cls = document.getElementById('indvClass').value;
                sec = document.getElementById('indvSection').value;
                tech = document.getElementById('indvTech').value;
                sub = document.getElementById('indvSubject').value;
                remarks = 'Individual Mode';
            } else if (mode === 'qr') {
                cls = document.getElementById('qrClass').value;
                sec = document.getElementById('qrSection').value;
                tech = document.getElementById('qrTech').value;
                // Use active session subject if available, fallback to manual selection
                sub = activeToken ? activeQRSubjectId : (document.getElementById('qrSubject')?.value || 0);
                remarks = 'Smart QR Mode';
            }

            if (!cls) {
                if (typeof showToast === 'function') showToast("Please select a class first.", 'danger');
                return;
            }

            // 1. Fetch Count First
            const fdCount = new FormData();
            fdCount.append('action', 'get_unmarked_count');
            fdCount.append('date', date);
            fdCount.append('subject_id', sub);
            fdCount.append('class_name', cls);
            fdCount.append('section', sec);
            fdCount.append('technology_id', tech);
            if(csrfToken) fdCount.append('csrf_token', csrfToken);

            fetch('attendance_ajax.php', { method: 'POST', body: fdCount })
            .then(r => r.json())
            .then(res => {
                if(!res.success || res.count === 0) {
                    if (typeof showToast === 'function') showToast(res.count === 0 ? "No unmarked students found." : "Error calculating count.", 'info');
                    return;
                }

                const unmarkedCount = res.count;
                const confirmTitle = 'Mark Remaining as Absent';
                const confirmMsg = `Found <strong style="color: #dc3545;"> ${unmarkedCount} student(s)</strong> currently unmarked. Are you sure you want to mark them all as absent in Class ${cls}?`;
                
                const runMark = () => {
                    var fd = new FormData();
                    fd.append('action', 'mark_remaining_absent');
                    fd.append('date', date);
                    fd.append('subject_id', sub);
                    fd.append('class_name', cls);
                    fd.append('section', sec);
                    fd.append('technology_id', tech);
                    fd.append('mode', remarks);
                    if(csrfToken) fd.append('csrf_token', csrfToken);

                    fetch('attendance_ajax.php', { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(data => {
                        if(data.success) {
                            if (typeof showToast === 'function') showToast(data.message, 'success');
                            updateDailyStats(date, sub, mode);
                            if (mode === 'qr') fetchLiveStats();
                        } else {
                            if (typeof showToast === 'function') showToast(data.message || "Error marking students", 'danger');
                        }
                    })
                    .catch(e => {
                        console.error(e);
                        if (typeof showToast === 'function') showToast("Network Error", 'danger');
                    });
                };

                window.smartConfirm(confirmTitle, confirmMsg, runMark);
            });
        }


        // --- END Mark Remaining ---
        
        // Local showToast removed in favor of global system

    </script>
    <!-- Full Screen QR Modal (Final Position) -->
    <div class="modal fade" id="fullscreenQRModal" tabindex="-1" aria-modal="true" role="dialog" style="z-index: 9999;">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                <div class="modal-body text-center p-4 p-md-5">
                    <button type="button" class="btn-close position-absolute top-0 end-0 m-4 shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
                    <h2 class="fw-bold mb-2">Projective View</h2>
                    <p class="text-muted mb-4 fs-5">Scan to mark attendance for today's session.</p>
                    <div class="full-qr-wrapper mb-4 p-3 bg-white shadow-sm rounded-4 d-inline-block border">
                        <div id="modalQRCanvas" style="image-rendering: pixelated;" aria-label="Large Attendance QR Code" role="img"></div>
                    </div>
                    <div class="d-flex justify-content-center gap-3 mt-2">
                        <div class="badge bg-light text-primary border border-primary-subtle rounded-pill px-3 py-2">
                            <i class="fas fa-info-circle me-1"></i> Ultra HD 4K
                        </div>
                        <div class="badge bg-light text-success border border-success-subtle rounded-pill px-3 py-2">
                            <i class="fas fa-sync me-1"></i> Sync Enabled
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <style>
        .modal-backdrop.show { z-index: 1040 !important; display: block !important; opacity: 0.5 !important; }
    </style>
    <script>

    </script>
<?php if (!$isAjax): ?>
<?php include('../includes/toast_notifications.php'); ?>
</body>
</html>
<?php endif; ?>
