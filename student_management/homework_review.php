<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');

// REQUIRE LOGIN
if (empty($_SESSION['user_id'])) {
    header("location: ../auth/login.php?redirect=" . urlencode($_SERVER['REQUEST_URI']));
    exit;
}

// Prevent student accounts from accessing this admin page
if (isset($_SESSION['role']) && $_SESSION['role'] === 'student') {
    header("Location: student_portal.php");
    exit;
}

$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = $institution['id'];
$isAjax = isset($_GET['ajax']);

$hw_id = intval($_GET['id'] ?? 0);

if ($hw_id <= 0) {
    if ($isAjax) { echo json_encode(['error' => 'Invalid Homework ID.']); exit; }
    echo "<div class='alert alert-danger m-4'>Invalid Homework ID.</div>";
    exit;
}

// PERMISSION CHECK
if (!checkPermission('homework')) {
    if ($isAjax) { echo json_encode(['error' => 'Permission Denied']); exit; }
    echo "<div class='alert alert-danger m-4'>You do not have permission to access this module.</div><script>window.location.href='index.php';</script>";
    exit;
}

// Fetch Homework Details
$user_id = $_SESSION['user_id'];
$is_admin = ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'owner');

$stmt = $conn->prepare("SELECT h.*, s.subject_name 
                        FROM homework h 
                        LEFT JOIN subjects s ON h.subject_id = s.id 
                        WHERE h.id = ? AND h.institution_id = ?");
$stmt->bind_param("ii", $hw_id, $institution_id);
$stmt->execute();
$hw = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Access Restriction: Staff can only review homework in their Technology
$user_role = strtolower($_SESSION['role'] ?? '');
$user_tech_id = $_SESSION['technology_id'] ?? 0;
$is_restricted_role = in_array($user_role, ['teacher', 'staff', 'hod', 'coordinator']);

if ($is_restricted_role && $user_tech_id > 0) {
    if (intval($hw['technology_id']) !== intval($user_tech_id)) {
        if ($isAjax) { echo json_encode(['error' => 'Access Denied: You can only review homework for your assigned program.']); exit; }
        echo "<div class='alert alert-danger m-4'>Access Denied: You can only review homework for your assigned program.</div>";
        exit;
    }
}

// 2. IDOR Fix - Allow access based on Institution + Permission, not just Creator ID
if (!$hw) {
    if ($isAjax) { echo json_encode(['error' => 'Homework not found']); exit; }
    echo "<div class='alert alert-danger m-4'>Homework not found or unauthorized access.</div>";
    exit;
}

if (!$is_admin && $hw['created_by'] != $user_id) {
    if ($isAjax) { echo json_encode(['error' => 'Unauthorized Access']); exit; }
    echo "<div class='alert alert-danger m-4'>Unauthorized: You can only review homework you created.</div>";
    exit;
}

// Handle AJAX Update inside this page too (encapsulation)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_homework_submission') {
    header('Content-Type: application/json');
    $sub_id = intval($_POST['submission_id'] ?? 0);
    $status = $_POST['status'] ?? 'submitted';
    $grade = $_POST['grade'] ?? '';
    // Server-side validation for grade
    if ($grade !== '' && (!is_numeric($grade) || $grade < 0 || $grade > 100)) {
        echo json_encode(['error' => 'Grade must be between 0 and 100']); exit;
    }
    
    $feedback = $_POST['feedback'] ?? '';
    // Length limit for feedback
    if (strlen($feedback) > 2000) {
        echo json_encode(['error' => 'Feedback too long (max 2000 chars)']); exit;
    }
    
    // Verify CSRF
    if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        echo json_encode(['error' => 'CSRF Verification Failed']);
        exit;
    }
    
    // 9. Rate Limiting (Database Backed)
    require_once('../includes/database_rate_limiter.php');
    $rateLimiter = new DatabaseRateLimiter($conn);
    $ip_hash = md5($_SERVER['REMOTE_ADDR']);
    $limit_check = $rateLimiter->check($ip_hash, 'grade_homework', 20, 60); // 20 grades/min
    if (!$limit_check['allowed']) {
        echo json_encode(['error' => 'Too many requests. Wait ' . $limit_check['reset_in'] . 's']);
        exit;
    }

    // Validate Status Logic
    $valid_statuses = ['submitted', 'approved', 'rejected'];
    if (!in_array($status, $valid_statuses)) {
        echo json_encode(['error' => 'Invalid status value']);
        exit;
    }

    // Authorization check
    $verify = $conn->prepare("SELECT hs.id FROM homework_submissions hs 
                              JOIN homework h ON hs.homework_id = h.id 
                              WHERE hs.id = ? AND h.institution_id = ?");
    $verify->bind_param("ii", $sub_id, $institution_id);
    $verify->execute();
    if (!$verify->get_result()->num_rows) {
        echo json_encode(['error' => 'Unauthorized']);
        exit;
    }

    $upd = $conn->prepare("UPDATE homework_submissions SET status = ?, grade = ?, feedback = ?, updated_at = NOW() WHERE id = ?");
    $upd->bind_param("sssi", $status, $grade, $feedback, $sub_id);
    if($upd->execute()) {
        // Sanitize for log
        $safe_grade = preg_replace('/[^\d.]/', '', $grade);
        $logs_dir = dirname(__DIR__) . '/logs';
        if (!is_dir($logs_dir)) {
            mkdir($logs_dir, 0755, true);
        }
    }
    else echo json_encode(['error' => $upd->error ?: $conn->error]);
    $upd->close();
    exit;
}

// Bulk Actions Handler
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'bulk_update_submissions') {
    header('Content-Type: application/json');
    $student_ids = $_POST['student_ids'] ?? [];
    $status = $_POST['status'] ?? '';
    $grade = $_POST['grade'] ?? null;
    $feedback = $_POST['feedback'] ?? '';
    // $hw_id is already validated at top of file, don't overwrite blindly from POST
    $post_hw_id = intval($_POST['homework_id'] ?? 0);
    if ($post_hw_id !== $hw_id) {
        echo json_encode(['error' => 'Homework ID mismatch']); exit;
    }

    // Validation
    if ($grade !== null && $grade !== '' && (!is_numeric($grade) || $grade < 0 || $grade > 100)) {
        echo json_encode(['error' => 'Invalid grade value']); exit;
    }
    if (strlen($feedback) > 2000) {
        echo json_encode(['error' => 'Feedback too long']); exit;
    }

    if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        echo json_encode(['error' => 'CSRF Verification Failed']); exit;
    }

    if (empty($student_ids)) {
        echo json_encode(['error' => 'No students selected']); exit;
    }

    // 🟠 MEDIUM ISSUE: Authorization Gap in Bulk Update
    if (!$is_admin && $hw['created_by'] != $user_id) {
        echo json_encode(['error' => 'Unauthorized: You can only bulk-grade homework you created.']);
        exit;
    }

    // 🟡 MINOR ISSUE: Bulk Update Missing Rate Limiting
    require_once('../includes/database_rate_limiter.php');
    $rateLimiter = new DatabaseRateLimiter($conn);
    $ip_hash = md5($_SERVER['REMOTE_ADDR']);
    $limit_check = $rateLimiter->check($ip_hash, 'bulk_grade_homework', 10, 60); // 10 bulk actions/min
    if (!$limit_check['allowed']) {
        echo json_encode(['error' => 'Too many bulk requests. Wait ' . $limit_check['reset_in'] . 's']);
        exit;
    }

    $affected = 0;
    foreach ($student_ids as $sid) {
        $sid = intval($sid);
        // Authorization: Ensure student belongs to this institution before upserting
        $sql = "INSERT INTO homework_submissions (homework_id, student_id, status, grade, feedback, submitted_at, updated_at) 
                SELECT ?, s.id, ?, ?, ?, NOW(), NOW()
                FROM students s
                WHERE s.id = ? AND s.institution_id = ?
                ON DUPLICATE KEY UPDATE 
                status = VALUES(status), 
                grade = VALUES(grade), 
                feedback = VALUES(feedback), 
                updated_at = NOW()";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("isssii", $hw_id, $status, $grade, $feedback, $sid, $institution_id);
        if ($stmt->execute() && $conn->affected_rows > 0) $affected++;
        $stmt->close();
    }

    echo json_encode(['success' => true, 'message' => "$affected students updated successfully!"]);
    exit;
}


// Check if Homework Belongs to Active Session (session_id based — reliable even without date ranges)
$active_sess = $institution['active_session_id'] ?? 0;
if ($active_sess > 0 && !empty($hw['session_id']) && intval($hw['session_id']) !== intval($active_sess)) {
    if (!$isAjax) {
        header("Location: index.php?module=homework.php&error=session_mismatch");
        exit;
    } else {
        ?>
        <div class="container-fluid pt-3">
            <div class="card border-0 shadow-sm rounded-3 bg-white">
                <div class="card-body p-4 d-flex flex-column flex-md-row align-items-start align-items-md-center gap-3 gap-md-4">
                    <div class="flex-shrink-0 bg-primary-subtle text-primary rounded-3 d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; color: #2563eb !important; background-color: #eff6ff !important;">
                        <i class="ti ti-lock-off fs-5"></i>
                    </div>
                    <div class="flex-grow-1 w-100">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                            <h5 class="fw-bold mb-0">Academic Session Restricted</h5>
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2" style="font-size: 10px; color: #2563eb !important; background-color: #eff6ff !important; border-color: #dbeafe !important;">Session Lock</span>
                        </div>
                        <p class="text-muted mb-0 small">This record belongs to a different academic session. To maintain data integrity, you must switch your active session to the matching year to view or manage this content.</p>
                    </div>
                    <div class="d-flex w-100 w-md-auto gap-2 py-1 ms-md-auto">
                        <button class="btn btn-light btn-sm fw-bold flex-grow-1 flex-md-grow-0 px-md-4 border js-load-homework">
                            <i class="ti ti-arrow-left me-1"></i> Back
                        </button>
                        <button class="btn btn-primary btn-sm fw-bold flex-grow-1 flex-md-grow-0 px-md-4 js-open-session-modal" style="background: #2563eb !important; border-color: #1d4ed8 !important;">
                            <i class="ti ti-calendar-event me-1"></i> Switch Session
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <?php
        exit;
    }
}

// Fetch Submissions
$query = "SELECT 
            s.id as student_id, s.name, s.roll_no, s.class_name, s.section as student_section,
            hs.id as submission_id, hs.status, hs.submitted_at, hs.file_path, hs.submission_text, hs.submission_link, hs.grade, hs.feedback
        FROM students s
        LEFT JOIN homework_submissions hs ON s.id = hs.student_id AND hs.homework_id = ?
        WHERE s.institution_id = ? AND s.class_name = ? AND s.status = 'active'";

if (!empty($hw['section'])) {
    $query .= " AND s.section = ? ORDER BY s.roll_no, s.name LIMIT 2001";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iiss", $hw_id, $institution_id, $hw['class_name'], $hw['section']);
} else {
    $query .= " ORDER BY s.section, s.roll_no, s.name LIMIT 2001";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iis", $hw_id, $institution_id, $hw['class_name']);
}
$stmt->execute();
// 19. Potential Memory Exhaustion Fix
// Use unbuffered query or chunking if possible. For now, we limit result set size or warn.
// Ideally usage of fetch_all should be avoided for massive datasets.
$res = $stmt->get_result();
if ($res->num_rows > 2000) {
    // Safety break
    die("Result set too large. Please filter your search.");
}
$submissions = $res->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Handle CSV Export
// 14. CSV Export Access Control (Explicit Check)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['export'] ?? '') === 'csv') {
    if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        http_response_code(403);
        exit('Invalid security token.');
    }
    // Note: Access control is inherently handled by the script's top-level checks 
    // (login, permissions, institution check) which run before this block.
    // However, to be extra safe against bypasses/includes:
    if(!isset($institution_id)) die("Unauthorized");
    
    $filename = "Homework_Submissions_" . preg_replace('/[^a-zA-Z0-9]/', '_', $hw['title']) . "_" . date('Y-m-d') . ".csv";
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    $output = fopen('php://output', 'w');
    // Header
    fputcsv($output, ['Student Name', 'Roll No', 'Section', 'Status', 'Submitted At', 'Grade', 'Feedback']);
    
    foreach ($submissions as $s) {
        $status = 'Waiting';
        if ($s['submission_id']) {
            $status = ucfirst($s['status']);
        }
        
        // Anti-CSV Injection for all user-controllable fields
        $fields = [
            'name' => $s['name'],
            'roll' => $s['roll_no'],
            'section' => $s['student_section'],
            'status' => $status,
            'grade' => $s['grade'] ? $s['grade'] . '/100' : '-',
            'feedback' => $s['feedback'] ?: '-'
        ];
        foreach($fields as $k => $v) {
            if (preg_match('/^[=\+\-@]/', $v)) $fields[$k] = "'" . $v;
        }
        
        fputcsv($output, [
            $fields['name'],
            $fields['roll'],
            $fields['section'],
            $fields['status'],
            $s['submitted_at'] ? date('Y-m-d h:i A', strtotime($s['submitted_at'])) : '-',
            $fields['grade'],
            $fields['feedback']
        ]);
    }
    fclose($output);
    exit();
}

$submittedCount = 0;
$lateCount = 0;
$totalGrades = 0;
$gradedCount = 0;

foreach($submissions as &$s) {
    $s['is_late'] = false; // Initialize for all rows
    if($s['submission_id']) {
        $submittedCount++;
        // Check if late
        $s['is_late'] = false;
        if (!empty($s['submitted_at']) && !empty($hw['due_date'])) {
            if (strtotime($s['submitted_at']) > (strtotime($hw['due_date']) + 86399)) { // End of due date
                $s['is_late'] = true;
                $lateCount++;
            }
        }
        if ($s['grade'] !== null && $s['grade'] !== '') {
            $totalGrades += floatval($s['grade']);
            $gradedCount++;
        }
    }
}
unset($s); // break reference

$classAvg = $gradedCount > 0 ? round($totalGrades / $gradedCount, 1) : 0;
?>

<style>
/* Hyper-Professional Clean Dashboard */
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');

body, .body-wrapper, #main-wrapper { 
    background-color: #f3f4f6 !important; 
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif !important;
}

.head-header { font-weight: 700; letter-spacing: -0.025em; color: #111827; }

/* Custom Table Card */
.custom-table-card { background: #ffffff; border-radius: 12px; border: 1px solid #e5e7eb; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03); overflow: hidden !important; }

/* Table overrides */
.table { margin-bottom: 0; width: 100%; border-collapse: collapse; display: table !important; min-width: 900px; }
.table thead { display: table-header-group; }
.table tbody { display: table-row-group; }
.table tr { display: table-row; }
.table td, .table th { display: table-cell; }

.table thead th { background-color: #f9fafb !important; color: #6b7280; font-size: 0.75rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.05em; padding: 14px 24px; border-bottom: 1px solid #e5e7eb !important; border-top: none; white-space: nowrap; }
.table tbody td { padding: 16px 24px; color: #111827; font-size: 0.875rem; border-bottom: 1px solid #f3f4f6; vertical-align: middle; }
.table-hover tbody tr { transition: background-color 0.15s ease-in-out; }
.table-hover tbody tr:hover td { background-color: #f9fafb !important; }

/* Wrapper for horizontal scroll */
.table-responsive { overflow-x: auto !important; -webkit-overflow-scrolling: touch; border-radius: 12px; }

/* Dropdown fixes for hidden overflow */
.table-responsive { overflow: visible !important; }
.custom-table-card { overflow: visible !important; }
tbody tr { position: relative; }
.dropdown { position: static !important; }
.dropdown-menu { border: 1px solid #e5e7eb; box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05); border-radius: 8px; padding: 4px; font-size: 0.875rem; position: absolute !important; }
.dropdown-item { border-radius: 6px; padding: 8px 16px; font-size: 0.875rem; font-weight: 500; transition: all 0.2s; color: #374151; }
.dropdown-item:hover { background-color: #f3f4f6; color: #111827; }

/* Utility Overrides */
.fw-bold { font-weight: 600 !important; }
.text-muted { color: #6b7280 !important; }
.text-primary { color: #2563eb !important; }
.text-success { color: #16a34a !important; }
.text-danger { color: #dc2626 !important; }
.text-info { color: #0284c7 !important; }
.text-warning { color: #d97706 !important; }
.small { font-size: 0.875rem !important; }

/* Avatars & Badges */
.subject-avatar { width: 40px; height: 40px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: 1rem; margin-right: 16px; flex-shrink: 0; box-shadow: none; border: 1px solid rgba(0,0,0,0.05); }
.target-badge, .status-badge, .badge, .filter-pill .pill-count { padding: 4px 10px; border-radius: 16px; font-size: 0.75rem; font-weight: 500; background: #f3f4f6; color: #374151; border: none; display: inline-flex; align-items: center; justify-content: center; letter-spacing: normal; text-transform: none; }
.badge-active, .status-completed { background: #dcfce7 !important; color: #166534 !important; }
.badge-upcoming, .status-ongoing { background: #fef3c7 !important; color: #92400e !important; }
.badge-ended, .status-pending { background: #f3f4f6 !important; color: #374151 !important; }
.status-rejected, .badge-late { background: #fee2e2 !important; color: #b91c1c !important; }
.badge-primary, .status-submitted { background: #dbeafe !important; color: #1e40af !important; }

/* Buttons */
.action-circle-btn { width: 32px; height: 32px; border-radius: 6px; border: 1px solid #e5e7eb !important; background: #fff !important; color: #6b7280 !important; display: flex; align-items: center; justify-content: center; cursor: pointer; transition: all 0.2s; box-shadow: 0 1px 2px 0 rgba(0,0,0,0.03); }
.action-circle-btn:hover { background: #f9fafb !important; color: #111827 !important; border-color: #d1d5db !important; }

.floating-add-btn { position: fixed; bottom: 32px; right: 32px; width: 56px; height: 56px; border-radius: 28px; background: #4482F6; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; box-shadow: 0 10px 15px -3px rgba(68, 130, 246, 0.4); border: none; transition: all 0.2s; z-index: 1000; }
.floating-add-btn:hover { transform: translateY(-2px); background: #2b65d9; box-shadow: 0 20px 25px -5px rgba(68, 130, 246, 0.5); }

.pro-search-box input, #quizStudentSearch, #subSearchInput, .pro-filter-select, .form-control { background: #fff !important; border: 1px solid #d1d5db !important; padding: 8px 16px; border-radius: 8px !important; font-size: 0.875rem; color: #111827; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); }
.pro-search-box input, #quizStudentSearch, #subSearchInput { padding-left: 36px; }
.pro-search-box input:focus, .pro-filter-select:focus, .form-control:focus { border-color: #2563eb !important; outline: none; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1) !important; }
.pro-search-icon { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #9ca3af; z-index: 10; pointer-events: none; }
.pro-search-box { position: relative; }

/* Filters & Stats */
.filter-bar { background: transparent; padding: 0; border: none; margin-bottom: 24px; border-bottom: 1px solid #e5e7eb; border-radius: 0; display: flex; gap: 1rem; flex-wrap: wrap; }
.filter-pill { border-radius: 0; padding: 0 0 12px 0; font-weight: 500; font-size: 0.875rem; cursor: pointer; border: none; border-bottom: 2px solid transparent; background: transparent; color: #6b7280; display: inline-flex; align-items: center; gap: 8px; box-shadow: none; margin-bottom: -1px; }
.filter-pill.active { background: transparent; color: #111827; border-bottom-color: #111827; box-shadow: none; transform: none; }
.filter-pill.active .pill-count { background: #f3f4f6; color: #111827; }
.filter-pill:hover:not(.active) { color: #374151; border-bottom-color: #d1d5db; transform: none; box-shadow: none; background: transparent; }

.stat-card-shadow { box-shadow: 0 1px 3px rgba(0,0,0,0.05), 0 1px 2px rgba(0,0,0,0.03); border: 1px solid #e5e7eb !important; background: #fff !important; border-radius: 12px !important; }
.stat-card-shadow .text-primary, .stat-card-shadow .text-success, .stat-card-shadow .text-danger, .stat-card-shadow .text-warning { color: #111827 !important; }
.stat-card-shadow .text-muted { color: #6b7280 !important; font-weight: 600; font-size: 0.75rem; letter-spacing: 0.05em; }

/* Bulk Action Interface for specific pages */
.bulk-action-bar { position: fixed; bottom: 32px; left: 50%; transform: translateX(-50%) translateY(100px); background: #ffffff; color: #111827; padding: 12px 24px; border-radius: 32px; display: flex; align-items: center; gap: 16px; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04); z-index: 1050; border: 1px solid #e5e7eb; transition: transform 0.3s cubic-bezier(0.34, 1.56, 0.64, 1); visibility: hidden; }
.bulk-action-bar.active { transform: translateX(-50%) translateY(0); visibility: visible; }
.bulk-btn { background: #f9fafb; border: 1px solid #e5e7eb; color: #374151; font-size: 0.875rem; font-weight: 500; padding: 6px 16px; border-radius: 16px; transition: all 0.2s; display: flex; align-items: center; gap: 8px; cursor: pointer; }
.bulk-btn:hover { background: #f3f4f6; transform: none; color: #111827; border-color: #d1d5db; }
.bulk-btn-close { color: #6b7280; padding: 4px; border-radius: 50%; border: none; background: transparent; transition: all 0.2s; cursor: pointer; }
.bulk-btn-close:hover { background: #f3f4f6; color: #111827; }
.bulk-count { background: #2563eb; color: white; padding: 2px 8px; border-radius: 12px; font-size: 0.75rem; font-weight: 600; }
.hw-checkbox { cursor: pointer; border: 1px solid #d1d5db; border-radius: 4px; width: 1.1rem; height: 1.1rem; }

/* Review Question Elements */
.review-question-card { border-radius: 12px; border: 1px solid #e5e7eb; margin-bottom: 16px; background: #fff; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); }
.option-row { padding: 10px 14px; border-radius: 8px; margin-bottom: 6px; display: flex; align-items: center; gap: 10px; font-size: 0.875rem; border: 1px solid #e5e7eb; background: #fff; }
.option-correct { border-color: #10b981; background: #ecfdf5; color: #065f46; font-weight: 500; }
.option-incorrect { border-color: #ef4444; background: #fef2f2; color: #991b1b; }
.option-selected { font-weight: 600; border-width: 2px; }

/* Base Buttons Overlay */
.btn-primary { background: #111827 !important; border-color: #111827 !important; color: #fff !important; font-weight: 500; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); border-radius: 8px; }
.btn-primary:hover { background: #374151 !important; border-color: #374151 !important; }
.btn-action, .btn-white, .btn-light { border-radius: 8px !important; padding: 8px 16px; font-weight: 500; font-size: 0.875rem; display: inline-flex; align-items: center; gap: 8px; transition: all 0.2s; border: 1px solid #d1d5db !important; background: #fff !important; color: #374151 !important; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); }
.btn-export:hover, .btn-white:hover, .btn-light:hover { background: #f9fafb !important; color: #111827 !important; border-color: #d1d5db !important; transform: none; }
.btn-back { background: #fff !important; border-color: #d1d5db !important; color: #374151 !important; }
.btn-back:hover { background: #f9fafb !important; color: #111827 !important; transform: none; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); }

/* Header Buttons */
.btn-header-outline {
    background-color: white;
    color: #2563eb;
    border: 1px solid #2563eb;
    font-weight: 600;
    padding: 8px 24px;
    border-radius: 50px;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s;
}

.btn-header-outline:hover {
    background-color: #eff6ff;
    color: #1d4ed8;
    border-color: #1d4ed8;
    transform: translateY(-1px);
}

.btn-header-primary {
    background-color: #2563eb;
    color: white;
    border: 1px solid #2563eb;
    font-weight: 600;
    padding: 8px 24px;
    border-radius: 50px;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s;
    box-shadow: 0 4px 6px -1px rgba(37, 99, 235, 0.2);
}

.btn-header-primary:hover {
    background-color: #1d4ed8;
    border-color: #1d4ed8;
    transform: translateY(-1px);
    box-shadow: 0 6px 10px -2px rgba(37, 99, 235, 0.3);
}


/* Modals */
.modal-content { border-radius: 16px !important; border: 1px solid #e5e7eb; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25); overflow: hidden; }
.modal-header { padding: 20px 24px; background: #fff; border-bottom: 1px solid #e5e7eb; }
.modal-body { padding: 24px; }
.modal-footer { padding: 16px 24px; border-top: 1px solid #e5e7eb; background: #f9fafb; }

@media (max-width: 991px) {
    /* Main Layout */
    .container-fluid { padding-left: 16px !important; padding-right: 16px !important; overflow-x: hidden; }
    
    /* Header Stacking */
    .d-flex.justify-content-between.align-items-center.mb-5,
    .d-flex.flex-column.flex-md-row.justify-content-between.align-items-md-center {
        flex-direction: column !important;
        align-items: stretch !important;
        gap: 16px !important;
    }
    
    .d-flex.justify-content-between.align-items-center.mb-5 > div,
    .d-flex.flex-column.flex-md-row.justify-content-between.align-items-md-center > div {
        width: 100% !important;
        text-align: left;
    }
    
    /* Child Stacking for Input groups */
    .d-flex.justify-content-between.align-items-center.mb-5 > .d-flex.align-items-center.gap-3,
    .d-flex.flex-column.flex-md-row.justify-content-between.align-items-md-center > .d-flex.gap-2,
    .d-flex.flex-column.flex-md-row.justify-content-between.align-items-md-center > .d-flex.align-items-center.gap-2 {
        flex-direction: column !important;
        align-items: stretch !important;
        gap: 8px !important;
        width: 100% !important;
    }
    
    /* Component Resizing */
    .pro-filter-select, .pro-search-box {
        width: 100% !important;
        min-width: 100% !important;
    }
    .btn-action, .btn-white, .btn-primary { width: 100%; justify-content: center; }
    
    /* Table Settings */
    .table-responsive { overflow-x: auto !important; -webkit-overflow-scrolling: touch; border-radius: 12px; border: 1px solid #e5e7eb; }
    .table { min-width: 900px !important; display: table !important; }
    .floating-add-btn { width: 48px; height: 48px; border-radius: 24px; bottom: 20px; right: 20px; font-size: 1.25rem; }
    .filter-bar { gap: 0.5rem; overflow-x: auto; padding-bottom: 8px; flex-wrap: nowrap; white-space: nowrap; -webkit-overflow-scrolling: touch; }
    .filter-pill { padding: 4px 8px 8px 8px; }
    
    /* Card Padding Reset */
    .custom-table-card { border-radius: 12px; overflow: hidden !important; }
}
    .table { min-width: 900px; display: table !important; }
    .floating-add-btn { width: 48px; height: 48px; border-radius: 24px; bottom: 20px; right: 20px; font-size: 1.25rem; }
    .filter-bar { gap: 0.5rem; overflow-x: auto; padding-bottom: 8px; flex-wrap: nowrap; white-space: nowrap; -webkit-overflow-scrolling: touch; }
    .filter-pill { padding: 4px 8px 8px 8px; }
}

@media print {
    .app-header, .left-sidebar, .sidebar-nav, .btn, .dropdown, .back-btn, #subSearchInput, .floating-add-btn, .filter-bar { display: none !important; }
    body { background-color: white !important; }
    .table { width: 100% !important; min-width: auto; }
}
</style>

<div class="container-fluid pt-4 px-4 mb-5">
        <!-- Main Title Section -->
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-stretch align-items-md-center mb-4 gap-3">
            <div>
                <h2 class="head-header"><i class="fas fa-book text-primary me-2"></i><?php echo htmlspecialchars($hw['title']); ?></h2>
                <p class="text-secondary mb-0">
                    Class: <?php echo htmlspecialchars($hw['class_name']); ?> | Marks: <?php echo $hw['total_marks'] ?? '100'; ?>
                </p>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn-header-outline flex-grow-1 flex-md-grow-0 justify-content-center js-export-csv">
                    <i class="fas fa-file-export"></i> Export
                </button>
                <button type="button" class="btn-header-primary flex-grow-1 flex-md-grow-0 justify-content-center js-load-homework">
                    <i class="fas fa-arrow-left"></i> Back
                </button>
            </div>
        </div>

    <!-- Quick Stats -->
    <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-4 g-3 mb-4">
        <div class="col">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100" style="box-shadow: 0 1px 3px rgba(0,0,0,0.05), 0 1px 2px rgba(0,0,0,0.03);">
                <div class="small fw-bold text-muted mb-1 text-uppercase">Submissions</div>
                <div class="h3 fw-bold mb-0 text-primary"><?php echo $submittedCount; ?> <small class="text-muted" style="font-size: 1rem;">/ <?php echo count($submissions); ?></small></div>
            </div>
        </div>
        <div class="col">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100" style="box-shadow: 0 1px 3px rgba(0,0,0,0.05), 0 1px 2px rgba(0,0,0,0.03);">
                <div class="small fw-bold text-muted mb-1 text-uppercase">Avg Performance</div>
                <div class="h3 fw-bold mb-0 text-success"><?php echo $classAvg; ?>%</div>
            </div>
        </div>
        <div class="col">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100" style="box-shadow: 0 1px 3px rgba(0,0,0,0.05), 0 1px 2px rgba(0,0,0,0.03);">
                <div class="small fw-bold text-muted mb-1 text-uppercase">Late</div>
                <div class="h3 fw-bold mb-0 text-danger"><?php echo $lateCount; ?></div>
            </div>
        </div>
        <div class="col">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100" style="box-shadow: 0 1px 3px rgba(0,0,0,0.05), 0 1px 2px rgba(0,0,0,0.03);">
                <div class="small fw-bold text-muted mb-1 text-uppercase">Pending</div>
                <div class="h3 fw-bold mb-0 text-secondary"><?php echo count($submissions) - $submittedCount; ?></div>
            </div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="filter-bar d-flex flex-wrap gap-2" id="statusFilterTabs">
        <div class="filter-pill active" data-filter="all">
            All Students <span class="pill-count"><?php echo count($submissions); ?></span>
        </div>
        <div class="filter-pill" data-filter="submitted">
            Submitted <span class="pill-count"><?php echo $submittedCount; ?></span>
        </div>
        <div class="filter-pill" data-filter="late">
            Late <span class="pill-count"><?php echo $lateCount; ?></span>
        </div>
        <div class="filter-pill" data-filter="pending">
            Pending <span class="pill-count"><?php echo count($submissions) - $submittedCount; ?></span>
        </div>
    </div>

    <!-- Main Table -->
    <div class="custom-table-card">
        <div class="card-header bg-white py-3 border-bottom-0" style="border-radius: 20px 20px 0 0;">
            <div class="row align-items-center">
                <div class="col">
                    <div class="position-relative ms-3" style="max-width: 300px;">
                        <i class="fas fa-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                        <input type="text" id="subSearchInput" class="form-control form-control-sm rounded-pill ps-5 bg-light border-0" placeholder="Search student name...">
                    </div>
                </div>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="submissionsTable">
                <thead class="bg-light small fw-bold text-secondary">
                    <tr>
                        <th class="ps-4" style="width: 40px;"><input type="checkbox" id="selectAllSubmissions" class="form-check-input"></th>
                        <th>Student Details</th>
                        <th>Status</th>
                        <th>Submitted At</th>
                        <th>Grade</th>
                        <th class="text-end pe-4">Action</th>
                    </tr>
                </thead>
                <tbody>
                        <?php foreach ($submissions as $sub): 
                        $isSub = !!$sub['submission_id'];
                        $isLate = $sub['is_late'] ?? false;
                        $statusBadge = '';
                        $filterStatus = 'pending';
                        
                        if (!$isSub) {
                            $statusBadge = '<span class="badge bg-secondary bg-opacity-10 text-secondary border">Waiting</span>';
                            $filterStatus = 'pending';
                        } else {
                            $filterStatus = 'submitted';
                            if ($isLate) $filterStatus .= ' late';
                            
                            if ($sub['status'] === 'approved') $statusBadge = '<span class="badge bg-success bg-opacity-10 text-success border">Approved</span>';
                            else if ($sub['status'] === 'rejected') $statusBadge = '<span class="badge bg-danger bg-opacity-10 text-danger border">Rejected</span>';
                            else $statusBadge = '<span class="badge bg-primary bg-opacity-10 text-primary border">Submitted</span>';
                            
                            if ($isLate) {
                                $statusBadge .= ' <span class="badge badge-late ms-1">LATE</span>';
                            }
                        }
                        
                        $safeData = htmlspecialchars(json_encode($sub), ENT_QUOTES, 'UTF-8');
                    ?>
                    <tr class="submission-row" data-status="<?php echo $filterStatus; ?>">
                        <td class="ps-4">
                            <input type="checkbox" class="form-check-input hw-checkbox sub-checkbox" data-id="<?php echo $sub['student_id']; ?>">
                        </td>
                        <td>
                            <div class="d-flex align-items-center">
                                <div class="rounded-circle bg-light d-flex align-items-center justify-content-center me-3" style="width:38px; height:38px;">
                                    <i class="fas fa-user text-primary opacity-50"></i>
                                </div>
                                <div>
                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($sub['name']); ?></div>
                                    <div class="small text-muted">Roll: <?php echo htmlspecialchars($sub['roll_no']); ?> • Sec: <?php echo htmlspecialchars($sub['student_section']); ?></div>
                                </div>
                            </div>
                        </td>
                        <td><?php echo $statusBadge; ?></td>
                        <td class="small text-muted">
                            <?php echo $sub['submitted_at'] ? date('d M, h:i A', strtotime($sub['submitted_at'])) : '-'; ?>
                        </td>
                        <td>
                            <span class="fw-bold <?php echo $sub['grade'] ? 'text-primary' : 'text-muted'; ?>">
                                <?php echo $sub['grade'] ? htmlspecialchars($sub['grade']) . ' / 100' : '-'; ?>
                            </span>
                        </td>
                        <td class="text-end pe-4">
                            <?php if($isSub): ?>
                                <button class="btn btn-sm btn-primary rounded-pill px-3 js-open-review-modal" data-submission="<?php echo $safeData; ?>">
                                    <i class="fas fa-search-plus me-1"></i> Review
                                </button>
                            <?php else: ?>
                                <button class="btn btn-sm btn-light rounded-pill px-3 disabled" style="opacity: 0.6;">
                                    <i class="fas fa-clock me-1"></i> Pending
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        </div>

</div>

<!-- Bulk Action Bar -->
<div class="bulk-action-bar" id="bulkMenuBar">
    <div class="d-flex align-items-center gap-2 me-1">
        <span class="bulk-count" id="selectedCount">0</span>
        <span class="small fw-bold text-muted">Selected</span>
    </div>
    <div class="h-100 border-start border-light mx-2" style="height: 30px !important;"></div>
    <button class="bulk-btn js-open-bulk-grade">
        <i class="fas fa-edit text-primary"></i> Bulk Grade
    </button>
    <button class="bulk-btn js-bulk-action" data-status="approved">
        <i class="fas fa-check-circle text-success"></i> Approve
    </button>
    <button class="bulk-btn js-bulk-action" data-status="rejected">
        <i class="fas fa-times-circle text-danger"></i> Reject
    </button>
    <button class="bulk-btn js-bulk-zero">
        <i class="fas fa-minus-circle text-warning"></i> Mark Zero
    </button>
    <button class="bulk-btn-close ms-2 js-clear-selection" title="Cancel">
        <i class="fas fa-times"></i>
    </button>
</div>

<!-- BULK GRADE MODAL -->
<div class="modal fade" id="bulkGradeModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom-0 pb-0 pt-4 px-4">
                <h5 class="modal-title fw-bold">Set Grade for <span id="bulkModalCount">0</span> Students</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">Common Score</label>
                    <div class="input-group input-group-lg border rounded-3 overflow-hidden shadow-sm">
                        <input type="number" id="bulk_grade" class="form-control border-0" placeholder="e.g. 100" min="0" max="100">
                        <span class="input-group-text border-0 bg-light">/ 100</span>
                    </div>
                </div>
                <div class="mb-4">
                    <label class="form-label small fw-bold text-muted">Common Feedback (Optional)</label>
                    <textarea id="bulk_feedback" class="form-control rounded-3" rows="3" placeholder="Excellent work everyone..."></textarea>
                </div>
                <div class="d-grid">
                    <button type="button" class="btn btn-primary btn-lg rounded-pill py-3 fw-bold shadow-sm js-save-bulk-grading">
                        Apply to Selected
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- REVIEW MODAL -->
<div class="modal fade" id="reviewSubmissionModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header border-bottom-0 py-3 px-4">
                <h5 class="modal-title fw-bold d-flex align-items-center text-dark">
                    <i class="fas fa-edit me-2 text-primary"></i> Grading & Feedback
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row">
                    <div class="col-lg-7 border-end">
                        <div id="reviewStudentInfo" class="mb-3">
                            <!-- Student details populated via JS -->
                        </div>
                        <div id="submissionContentArea" class="mb-0">
                            <!-- Submission content populated via JS -->
                        </div>
                    </div>
                    <div class="col-lg-5 ps-lg-4">
                        <form id="gradingForm">
                            <input type="hidden" id="rev_sub_id">
                            
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-primary mb-2">Grade / 100</label>
                                <div class="input-group input-group-lg shadow-sm rounded-pill overflow-hidden border">
                                    <input type="number" id="rev_grade" class="form-control border-0 px-4 bg-white" 
                                           placeholder="e.g. 85" min="0" max="100" style="font-size: 0.95rem;">
                                    <span class="input-group-text border-0 bg-light px-4 fw-bold text-muted">/ 100</span>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-primary mb-2">Feedback</label>
                                <textarea id="rev_feedback" class="form-control rounded-4 p-3 border shadow-sm bg-white" 
                                          rows="3" placeholder="Notes for student..." style="font-size: 0.85rem; resize: none;"></textarea>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-primary mb-2">Set Status</label>
                                <select id="rev_status" class="form-select form-select-md rounded-pill px-4 border shadow-sm bg-white" style="font-size: 0.9rem; cursor: pointer;"> 
                                    <option value="submitted">Submitted</option>
                                    <option value="approved">Approved</option>
                                    <option value="rejected">Rejected</option>
                                </select>
                            </div>
                            
                            <div class="d-grid pt-2">
                                <button type="button" class="btn btn-primary btn-lg rounded-pill py-3 fw-bold shadow-sm js-save-grading">
                                    Update Result
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    // Advanced Filtering Logic
    const statusFilterTabs = document.getElementById('statusFilterTabs');
    const subSearchInput = document.getElementById('subSearchInput');
    const rows = document.querySelectorAll('.submission-row');
    let currentFilter = 'all';

    function applyFilters() {
        const searchTerm = subSearchInput.value.toLowerCase();
        rows.forEach(row => {
            const status = row.getAttribute('data-status');
            const content = row.innerText.toLowerCase();
            const matchesSearch = content.includes(searchTerm);
            let matchesFilter = true;

            if (currentFilter === 'submitted') matchesFilter = status.includes('submitted');
            else if (currentFilter === 'late') matchesFilter = status.includes('late');
            else if (currentFilter === 'pending') matchesFilter = status.includes('pending');

            row.style.display = (matchesSearch && matchesFilter) ? '' : 'none';
        });
    }

    statusFilterTabs.querySelectorAll('.filter-pill').forEach(pill => {
        pill.addEventListener('click', () => {
            statusFilterTabs.querySelectorAll('.filter-pill').forEach(p => p.classList.remove('active'));
            pill.classList.add('active');
            currentFilter = pill.getAttribute('data-filter');
            applyFilters();
        });
    });

    subSearchInput.addEventListener('keyup', applyFilters);

    // Bulk Actions Selection Logic
    const selectAllBtn = document.getElementById('selectAllSubmissions');
    const bulkMenuBar = document.getElementById('bulkMenuBar');
    const selectedCountSpan = document.getElementById('selectedCount');
    const subCheckboxes = document.querySelectorAll('.sub-checkbox');

    function updateBulkStats() {
        const checked = document.querySelectorAll('.sub-checkbox:checked').length;
        selectedCountSpan.innerText = checked;
        if(checked > 0) bulkMenuBar.classList.add('active');
        else bulkMenuBar.classList.remove('active');
    }

    if(selectAllBtn) {
        selectAllBtn.addEventListener('change', function() {
            subCheckboxes.forEach(cb => {
                if(cb.closest('tr').style.display !== 'none') {
                    cb.checked = this.checked;
                }
            });
            updateBulkStats();
        });
    }

    subCheckboxes.forEach(cb => {
        cb.addEventListener('change', updateBulkStats);
    });

    window.clearSelection = function() {
        subCheckboxes.forEach(cb => cb.checked = false);
        if(selectAllBtn) selectAllBtn.checked = false;
        updateBulkStats();
    };

    window.openBulkGradeModal = function() {
        const checked = document.querySelectorAll('.sub-checkbox:checked').length;
        document.getElementById('bulkModalCount').innerText = checked;
        new bootstrap.Modal(document.getElementById('bulkGradeModal')).show();
    };

    window.handleBulkAction = function(status) {
        const selectedIds = Array.from(document.querySelectorAll('.sub-checkbox:checked')).map(cb => cb.getAttribute('data-id'));
        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Bulk Status Update', `Are you sure you want to mark ${selectedIds.length} students as ${status.toUpperCase()}?`, () => executeBulkUpdate(selectedIds, status));
        } else if(confirm(`Mark ${selectedIds.length} students as ${status.toUpperCase()}?`)) {
            executeBulkUpdate(selectedIds, status);
        }
    };

    window.handleBulkZero = function() {
        const selectedIds = Array.from(document.querySelectorAll('.sub-checkbox:checked')).map(cb => cb.getAttribute('data-id'));
        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Bulk Penalty', `Marking ${selectedIds.length} students with a grade of ZERO. Proceed?`, () => executeBulkUpdate(selectedIds, 'rejected', 0, 'Assignment missed / marked zero by teacher.'));
        } else if(confirm(`Mark ${selectedIds.length} students with ZERO grade?`)) {
            executeBulkUpdate(selectedIds, 'rejected', 0, 'Assignment missed / marked zero by teacher.');
        }
    };

    window.saveBulkGrading = function() {
        const selectedIds = Array.from(document.querySelectorAll('.sub-checkbox:checked')).map(cb => cb.getAttribute('data-id'));
        const grade = document.getElementById('bulk_grade').value;
        const feedback = document.getElementById('bulk_feedback').value;
        const gradeNum = parseInt(grade, 10);
        const status = (!isNaN(gradeNum) && gradeNum >= 40) ? 'approved' : 'submitted'; // Auto-approve if passing grade, else just mark graded.

        executeBulkUpdate(selectedIds, status, grade, feedback);
        bootstrap.Modal.getInstance(document.getElementById('bulkGradeModal')).hide();
    };

    function executeBulkUpdate(ids, status, grade = null, feedback = '') {
        const fd = new FormData();
        fd.append('action', 'bulk_update_submissions');
        ids.forEach(id => fd.append('student_ids[]', id));
        fd.append('status', status);
        if(grade !== null) fd.append('grade', grade);
        fd.append('feedback', feedback);
        fd.append('homework_id', <?php echo json_encode($hw_id); // nosemgrep ?>);
        fd.append('csrf_token', <?php echo json_encode($_SESSION['csrf_token']); // nosemgrep ?>);


        if(typeof $ !== 'undefined') $('#loader').show();

        fetch('homework_review.php?ajax=1&id=<?php echo (int)$hw_id; ?>', { // nosemgrep
            method: 'POST',
            body: fd
        })
        .then(r => r.json())
        .then(res => {
            if(typeof $ !== 'undefined') $('#loader').hide();
            if(res.success) {
                if (typeof showToast === 'function') showToast(res.message, 'success');
                loadModule(`homework_review.php?id=<?php echo (int)$hw_id; ?>`); // nosemgrep
            } else {
                if (typeof showToast === 'function') showToast(res.error, 'danger');
            }
        })
        .catch(e => {
            if(typeof $ !== 'undefined') $('#loader').hide();
            console.error(e);
        });
    }
    
    // Check if modal instance already exists or create new one in local scope
    const modalEl = document.getElementById('reviewSubmissionModal');
    const revModal = new bootstrap.Modal(modalEl);

    // Safe HTML Escaper
    function escapeHtml(text) {
        if (!text) return "";
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    window.openReviewModal = function(data) {
        document.getElementById('rev_sub_id').value = data.submission_id;
        document.getElementById('rev_grade').value = data.grade || '';
        document.getElementById('rev_feedback').value = data.feedback || '';
        document.getElementById('rev_status').value = data.status || 'submitted';

        document.getElementById('reviewStudentInfo').innerHTML = `
            <h5 class="fw-bold mb-1 text-dark">${escapeHtml(data.name)}</h5>
            <div class="text-muted small fw-medium">Roll: ${escapeHtml(data.roll_no)} • Class ${escapeHtml(data.class_name)}</div>
        `;

        let content = '';
        if(data.submission_text) {
            content += `<div class="mb-3"><label class="text-muted small fw-bold mb-1">Student Response:</label><div class="small bg-white p-3 border rounded-3 shadow-sm" style="max-height: 150px; overflow-y: auto;">${escapeHtml(data.submission_text)}</div></div>`;
        }
        
        if(data.file_path) {
            const ext = data.file_path.split('.').pop().toLowerCase();
            const isImg = ['jpg', 'jpeg', 'png', 'gif', 'webp'].includes(ext);
            const isPdf = ext === 'pdf';
            const fileUrl = `api/view_homework_file.php?kind=submission&id=${encodeURIComponent(data.submission_id)}`;
            
            // Standardized download card available for ALL submitted files
            content += `
            <div class="mb-3">
                <label class="text-muted small fw-bold mb-2 d-block">Submitted Attachment</label>
                <a href="${fileUrl}" download target="_blank" class="d-flex align-items-center p-3 rounded-4 text-decoration-none bg-white border shadow-sm hover-elevate transition-all">
                    <div class="rounded-circle bg-primary bg-opacity-10 text-primary d-flex align-items-center justify-content-center me-3" style="width: 45px; height: 45px; flex-shrink: 0;">
                        <i class="fas fa-file-download fa-lg"></i>
                    </div>
                    <div class="flex-grow-1 min-width-0">
                        <div class="text-dark fw-bold small text-truncate mb-0">Download Submission</div>
                        <div class="text-muted" style="font-size: 0.75rem;">.${ext.toUpperCase()} File (Click to download)</div>
                    </div>
                    <i class="fas fa-download text-muted small ms-2"></i>
                </a>
            </div>`;
            
            if(isImg) {
                content += `<div class="mb-3"><label class="text-muted small fw-bold mb-1">Image Preview:</label><img src="${fileUrl}" class="img-fluid rounded-3 border shadow-sm"></div>`;
            } else if(isPdf) {
                content += `<div class="mb-3"><label class="text-muted small fw-bold mb-1">PDF Preview:</label><iframe src="${fileUrl}" class="preview-frame" style="width: 100%; height: 350px; border: 1px solid #e5e7eb; border-radius: 8px;"></iframe></div>`;
            }
        }

        if(data.submission_link) {
            const safeLink = encodeURI(data.submission_link).startsWith('http') ? encodeURI(data.submission_link) : '#';
            content += `<div class="mb-3"><label class="text-muted small fw-bold mb-1">External Link:</label><div><a href="${safeLink}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-light border rounded-3 w-100 text-truncate p-2 text-primary fw-bold"><i class="fas fa-link me-2"></i>Open Project / Link</a></div></div>`;
        }
        
        document.getElementById('submissionContentArea').innerHTML = content || '<p class="text-muted small mb-0 d-flex align-items-center justify-content-center py-5 bg-light rounded-4 border-dashed"><i class="fas fa-info-circle me-2"></i>No submission content found.</p>';
        revModal.show();
    };

    window.saveGrading = function(btn) {
        const originalText = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Saving...';
        btn.disabled = true;

        const fd = new FormData();
        fd.append('action', 'update_homework_submission');
        fd.append('submission_id', document.getElementById('rev_sub_id').value);
        fd.append('grade', document.getElementById('rev_grade').value);
        fd.append('feedback', document.getElementById('rev_feedback').value);
        fd.append('status', document.getElementById('rev_status').value);
        fd.append('csrf_token', <?php echo json_encode($_SESSION['csrf_token']); // nosemgrep ?>);

        fetch('homework_review.php?id=<?php echo (int)$hw_id; ?>&ajax=1', { // nosemgrep
            method: 'POST',
            body: fd
        })
        .then(r => r.json())
        .then(res => {
            if(res.success) {
                loadModule(`homework_review.php?id=<?php echo (int)$hw_id; ?>`); // nosemgrep
            } else {
                if (typeof showToast === 'function') showToast(res.error || 'Update failed', 'danger');
                btn.innerHTML = originalText;
                btn.disabled = false;
            }
        })

        .catch(e => {
            if (typeof showToast === 'function') showToast(e.message, 'danger');
            btn.innerHTML = originalText;
            btn.disabled = false;
        });
    };

    document.addEventListener('click', function(e) {
        if (e.target.closest('.js-load-homework')) {
            loadModule('homework.php', null);
            return;
        }

        if (e.target.closest('.js-open-session-modal')) {
            openSessionModal();
            return;
        }

        if (e.target.closest('.js-export-csv')) {
            exportToCSV();
            return;
        }

        const reviewButton = e.target.closest('.js-open-review-modal');
        if (reviewButton) {
            openReviewModal(JSON.parse(reviewButton.dataset.submission));
            return;
        }

        if (e.target.closest('.js-open-bulk-grade')) {
            openBulkGradeModal();
            return;
        }

        const bulkActionButton = e.target.closest('.js-bulk-action');
        if (bulkActionButton) {
            handleBulkAction(bulkActionButton.dataset.status);
            return;
        }

        if (e.target.closest('.js-bulk-zero')) {
            handleBulkZero();
            return;
        }

        if (e.target.closest('.js-clear-selection')) {
            clearSelection();
            return;
        }

        if (e.target.closest('.js-save-bulk-grading')) {
            saveBulkGrading();
            return;
        }

        const saveButton = e.target.closest('.js-save-grading');
        if (saveButton) {
            saveGrading(saveButton);
        }
    });

    window.exportToCSV = function() {
        const fd = new FormData();
        fd.append('export', 'csv');
        fd.append('csrf_token', <?php echo json_encode($_SESSION['csrf_token']); // nosemgrep ?>);
        const exportUrl = typeof getAjaxTargetUrl === 'function'
            ? getAjaxTargetUrl('homework_review.php?id=<?php echo (int)$hw_id; ?>') // nosemgrep
            : 'homework_review.php?id=<?php echo (int)$hw_id; ?>'; // nosemgrep
        fetch(exportUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(async response => {
                if (!response.ok) throw new Error((await response.text()).trim() || 'Export failed');
                return response.blob();
            })
            .then(blob => {
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = 'homework_submissions.csv';
                document.body.appendChild(link);
                link.click();
                link.remove();
                URL.revokeObjectURL(url);
                if (typeof showToast === 'function') showToast('Submission data exported to CSV.', 'success');
            })
            .catch(() => {
                if (typeof showToast === 'function') showToast('Submission export failed.', 'danger');
            });
    };

    window.exportToPDF = function() {

        try {
            const { jsPDF } = window.jspdf;
            const doc = new jsPDF();
            const body = <?php 
                $pdfData = [];
                foreach($submissions as $s) {
                    $statusText = 'Waiting';
                    if ($s['submission_id']) {
                        $statusText = ucfirst($s['status'] ?? 'submitted');
                    }
                    $pdfData[] = [
                        'name' => $s['name'] . ' (Roll: ' . $s['roll_no'] . ')',
                        'status' => $statusText,
                        'at' => $s['submitted_at'] ? date('d M, h:i A', strtotime($s['submitted_at'])) : '-',
                        'grade' => $s['grade'] ? $s['grade'] . ' / 100' : '-'
                    ];
                }
                echo json_encode($pdfData); 
            ?>;

            // Add Header
            doc.setFontSize(18);
            doc.setTextColor(40, 40, 40);
            // 16. Unsanitized Output in JavaScript Fix
            doc.text("Homework Results: " + <?php echo json_encode($hw['title']); ?>, 14, 20);
            
            doc.setFontSize(11);
            doc.setTextColor(100, 100, 100);
            doc.text("Class: " + <?php echo json_encode($hw['class_name'] . ($hw['section'] ? ' - Section ' . $hw['section'] : '')); ?>, 14, 28);
            doc.text("Subject: " + <?php echo json_encode($hw['subject_name'] ?? 'General'); ?>, 14, 34);
            doc.text("Date Exported: " + new Date().toLocaleDateString(), 14, 40);
            
            // AutoTable
            doc.autoTable({
                startY: 50,
                head: [['Student Name', 'Status', 'Submitted At', 'Grade']],
                body: body.map(row => [row.name, row.status, row.at, row.grade]),
                styles: { fontSize: 9, cellPadding: 4 },
                headStyles: { fillColor: [78, 115, 223], textColor: 255, fontStyle: 'bold' },
                alternateRowStyles: { fillColor: [248, 249, 252] },
                margin: { top: 50 }
            });

            const filename = "Homework_Results_<?php echo preg_replace('/[^a-zA-Z0-9]/', '_', $hw['title']); ?>.pdf";
            doc.save(filename);
            
            if (typeof showToast === 'function') {
                showToast('Report generated! Your PDF is ready.', 'success');
            }
        } catch (error) {

            console.error("PDF Export Error:", error);
            if (typeof showToast === 'function') showToast("Failed to generate PDF: " + error.message, 'danger');
        }
    };
})();
</script>

