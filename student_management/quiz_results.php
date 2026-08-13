<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');

// REQUIRE LOGIN
if (empty($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

// Prevent student accounts from accessing this admin page
if (isset($_SESSION['role']) && $_SESSION['role'] === 'student') {
    header("Location: student_portal.php");
    exit;
}

$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = $institution['id'];

// PERMISSION CHECK
if (!checkPermission('quizzes')) {
    if (isset($_GET['ajax'])) { echo json_encode(['error' => 'Permission Denied']); exit; }
    header("Location: index.php");
    exit;
}

$quiz_id = (isset($_GET['quiz_id'])) ? intval($_GET['quiz_id']) : (isset($_POST['quiz_id']) ? intval($_POST['quiz_id']) : 0);
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

if (!$quiz_id) {
    if ($isAjax) { echo json_encode(['error' => 'Invalid Quiz ID']); exit; }
    header("Location: quizzes.php");
    exit;
}

// Fetch Quiz Details
$stmt = $conn->prepare("SELECT title, total_marks, start_time, class_name, department_id, technology_id, session_id FROM quizzes WHERE id = ? AND institution_id = ?");
$stmt->bind_param("ii", $quiz_id, $institution_id);
$stmt->execute();
$quiz = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$quiz) {
    if ($isAjax || $_SERVER['REQUEST_METHOD'] === 'POST') { echo json_encode(['error' => 'Quiz not found']); exit; }
    die("Quiz not found.");
}

// Access Restriction: Staff can only view results of quizzes in their Technology
$user_role = strtolower($_SESSION['role'] ?? '');
$user_tech_id = $_SESSION['technology_id'] ?? 0;
$is_restricted_role = in_array($user_role, ['teacher', 'staff', 'hod', 'coordinator']);

if ($is_restricted_role && $user_tech_id > 0) {
    if (intval($quiz['technology_id']) !== intval($user_tech_id)) {
        if ($isAjax || $_SERVER['REQUEST_METHOD'] === 'POST') { echo json_encode(['error' => 'Access Denied: You can only view results for your assigned program.']); exit; }
        die("Access Denied: You can only view results for your assigned program.");
    }
}

// Block access to quizzes from a different academic session
$active_sess = $institution['active_session_id'] ?? 0;
if ($active_sess > 0 && !empty($quiz['session_id']) && intval($quiz['session_id']) !== intval($active_sess)) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Academic Session Restricted. Please switch your session.']);
        exit;
    }
    if ($isAjax) {
        ?>
        <div class="container-fluid pt-3">
            <div class="card border-0 shadow-sm rounded-3 bg-white">
                <div class="card-body p-4 d-flex flex-column flex-md-row align-items-start align-items-md-center gap-3 gap-md-4">
                    <div class="flex-shrink-0 bg-primary-subtle text-primary rounded-3 d-flex align-items-center justify-content-center session-icon-box">
                        <i class="ti ti-lock-off fs-5"></i>
                    </div>
                    <div class="flex-grow-1 w-100">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                            <h5 class="fw-bold mb-0">Academic Session Restricted</h5>
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2 session-lock-badge">Session Lock</span>
                        </div>
                        <p class="text-muted mb-0 small">This record belongs to a different academic session. To maintain data integrity, you must switch your active session to the matching year to view or manage this content.</p>
                    </div>
                    <div class="d-flex w-100 w-md-auto gap-2 py-1 ms-md-auto">
                        <button class="btn btn-light btn-sm fw-bold flex-grow-1 flex-md-grow-0 px-md-4 border js-btn-load-module" data-module="quizzes.php">
                            <i class="ti ti-arrow-left me-1"></i> Back
                        </button>
                        <button class="btn btn-primary btn-sm fw-bold flex-grow-1 flex-md-grow-0 px-md-4 session-action-btn" id="btnOpenSessionModal">
                            <i class="ti ti-calendar-event me-1"></i> Switch Session
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <?php
    } else {
        header("Location: index.php?module=quizzes.php&error=session_mismatch");
    }
    exit;
}

// 1. Handle POST Actions (Bulk/Review)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    $action = $_POST['action'];

    // CSRF Check
    if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die(json_encode(['error' => 'CSRF Security Warning. Please refresh and try again.']));
    }

    // Rate Limiting
    require_once('../includes/database_rate_limiter.php');
    $rateLimiter = new DatabaseRateLimiter($conn);
    $ip_hash = md5($_SERVER['REMOTE_ADDR']);
    $limit_key = ($action === 'delete_attempts') ? 'bulk_quiz_delete' : 'quiz_review';
    $limit_check = $rateLimiter->check($ip_hash, $limit_key, 15, 60);
    if (!$limit_check['allowed']) {
        die(json_encode(['error' => 'Too many requests. Please wait ' . $limit_check['reset_in'] . 's.']));
    }

    if ($action === 'delete_attempts') {
        $student_ids = isset($_POST['ids']) ? array_values(array_map('intval', $_POST['ids'])) : [];
        if (empty($student_ids)) die(json_encode(['error' => 'No students selected']));

        // nosemgrep: php.lang.security.injection.tainted-sql-string -- $placeholders is '?' chars only; student IDs are cast via array_map('intval')
        $placeholders = implode(',', array_fill(0, count($student_ids), '?'));
        // DELETE quiz_attempts - note that quiz_answers should CASCADE delete via DB keys
        $sql = "DELETE qa FROM quiz_attempts qa JOIN students s ON qa.student_id = s.id WHERE qa.quiz_id = ? AND qa.student_id IN ($placeholders) AND s.institution_id = ?"; // nosemgrep

        
        $params = array_values(array_merge([$quiz_id], $student_ids, [$institution_id]));
        $types = 'i' . str_repeat('i', count($student_ids)) . 'i';
        
        $stmt = $conn->prepare($sql); // nosemgrep
        $stmt->bind_param($types, ...$params);
        if ($stmt->execute()) {
            $deletedCount = $stmt->affected_rows;
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'message' => 'Deleted ' . (int)$deletedCount . ' attempts.']); // nosemgrep
            logAdminAction($conn, $institution_id, $_SESSION['email'], "QUIZ_ATTEMPT_DELETE", "Deleted $deletedCount student attempts for quiz: " . $quiz['title']);
        } else {
            header('Content-Type: application/json');
            // nosemgrep: php.lang.security.taint-unsafe-echo-tag -- $conn->error is server-generated DB error string, not user input
            echo json_encode(['error' => 'Failed to delete attempts. ' . $conn->error]);
        }
        $stmt->close();
        exit;
    }

    if ($action === 'get_review_data') {
        $attempt_id = intval($_POST['attempt_id']);
        
        // Ownership Check
        $chk = $conn->prepare("SELECT qa.id FROM quiz_attempts qa JOIN students s ON qa.student_id = s.id WHERE qa.id = ? AND qa.quiz_id = ? AND s.institution_id = ?");
        $chk->bind_param("iii", $attempt_id, $quiz_id, $institution_id);
        $chk->execute();
        if (!$chk->get_result()->fetch_assoc()) die(json_encode(['error' => 'Attempt not found or access denied.']));
        $chk->close();

        $sql = "SELECT qq.question_text, qq.option_a, qq.option_b, qq.option_c, qq.option_d, qq.correct_option,
                       qa.selected_option, qa.is_correct
                FROM quiz_questions qq
                LEFT JOIN quiz_answers qa ON qq.id = qa.question_id AND qa.attempt_id = ?
                WHERE qq.quiz_id = ?
                ORDER BY qq.id ASC";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $attempt_id, $quiz_id);
        $stmt->execute();
        $answers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $logs_dir = dirname(__DIR__) . '/logs';
        if (!is_dir($logs_dir)) {
            mkdir($logs_dir, 0755, true);
        }
        error_log("[" . date('Y-m-d H:i:s') . "] [QUIZ_REVIEW_VIEW] User " . $_SESSION['user_id'] . " reviewed attempt $attempt_id\n", 3, $logs_dir . "/audit.log");
        echo json_encode(['success' => true, 'data' => $answers]);
        exit;
    }
    exit;
}

// standalone view is deprecated, always route through index.php
if (!$isAjax) {
    header("Location: index.php?module=quiz_results.php&quiz_id=" . $quiz_id);
    exit;
}

// Fetch All Target Students (Participation Tracking)
$target_class = $quiz['class_name'];
$target_dept = $quiz['department_id'] ?? 0;
$target_tech = $quiz['technology_id'] ?? 0;

$sql = "SELECT s.id as student_id, s.name, s.roll_no, s.class_name as student_class,
               qa.id as attempt_id, qa.score, qa.status, qa.start_time, qa.end_time, qa.violations_count
        FROM students s
        LEFT JOIN quiz_attempts qa ON s.id = qa.student_id AND qa.quiz_id = ?
        WHERE s.institution_id = ? AND s.status = 'active'";

$params = [$quiz_id, $institution_id];
$types = "ii";

if ($target_class && $target_class !== 'All') {
    $sql .= " AND s.class_name = ?";
    $params[] = $target_class;
    $types .= "s";
}
if ($target_dept) {
    $sql .= " AND s.department_id = ?";
    $params[] = $target_dept;
    $types .= "i";
}
if ($target_tech) {
    $sql .= " AND s.technology_id = ?";
    $params[] = $target_tech;
    $types .= "i";
}

$sql .= " ORDER BY qa.score DESC, s.name ASC LIMIT 2001";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$res = $stmt->get_result();
if ($res->num_rows > 2000) {
    echo json_encode(['error' => 'Student list too large (max 2000).']);
    exit;
}

$results = [];
while ($row = $res->fetch_assoc()) {
    $results[] = $row;
}
$stmt->close();

// Handle Export
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['export'] ?? '') === 'csv') {
    if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        http_response_code(403);
        exit('Invalid security token.');
    }
    if (!checkPermission('quizzes')) {
        http_response_code(403);
        exit("Permission Denied");
    }
    $sel_ids = isset($_POST['student_ids']) && is_array($_POST['student_ids']) ? array_map('intval', $_POST['student_ids']) : [];
    $csvCell = function ($value) {
        $value = str_replace(["\r", "\n", "\t"], ' ', (string)$value);
        return preg_match('/^[=+\-@]/', $value) ? "'" . $value : $value;
    };
    
    $filename = "Quiz_Results_" . preg_replace('/[^a-zA-Z0-9]/', '_', $quiz['title']) . "_" . date('Y-m-d') . ".csv";
    if (ob_get_level()) ob_end_clean();
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Rank', 'Student Name', 'Roll No', 'Class', 'Score', 'Total Marks', 'Status', 'Violations', 'Date Taken']);
    
    $rank = 1;
    foreach ($results as $r) {
        if (!empty($sel_ids) && !in_array(intval($r['student_id']), $sel_ids, true)) continue;
        if (empty($r['attempt_id']) || $r['status'] === 'pending') continue; // Only export actual attempts
        $fields = array_map($csvCell, [$rank++, $r['name'], $r['roll_no'], $r['student_class'], $r['score'], $quiz['total_marks'], ucfirst($r['status']), $r['violations_count'], $r['end_time'] ?? $r['start_time']]);
        fputcsv($output, $fields);
    }
    fclose($output);
    logAdminAction($conn, $institution_id, $_SESSION['email'], "QUIZ_RESULT_EXPORT", "Exported results to CSV for Quiz: " . $quiz['title'] . " ($filename)");
    exit;
}

// Stats Calculation
$counts = ['all' => 0, 'completed' => 0, 'ongoing' => 0, 'pending' => 0, 'violations' => 0];
$totalScore = 0;
$actualAttempts = 0;

foreach ($results as $r) {
    $counts['all']++;
    $status = $r['status'] ?? 'pending';
    if (!isset($counts[$status])) $counts[$status] = 0;
    $counts[$status]++;
    if ($r['violations_count'] > 0) $counts['violations']++;
    
    if ($r['status'] === 'completed') {
        $totalScore += $r['score'];
        $actualAttempts++;
    }
}
$avgPerformance = ($actualAttempts > 0) ? round(($totalScore / ($actualAttempts * $quiz['total_marks'] ?: 1)) * 100) : 0;
?>

<style nonce="<?php echo CSP_NONCE; ?>">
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
.session-icon-box { width: 50px; height: 50px; color: #2563eb !important; background-color: #eff6ff !important; }
.session-lock-badge { font-size: 10px; color: #2563eb !important; background-color: #eff6ff !important; border-color: #dbeafe !important; }
.session-action-btn { background: #2563eb !important; border-color: #1d4ed8 !important; }
.attempts-total { font-size: 1rem; }
.results-card-header { border-radius: 20px 20px 0 0; }
.results-search-wrap { max-width: 300px; }
.select-col { width: 40px; }
.result-avatar { width: 38px; height: 38px; }
.score-value { font-size: 1.1rem; }
.score-total { font-size: 0.8rem; }
.score-progress { height: 4px; width: 60px; }
.results-divider { height: 30px !important; }
.is-filter-hidden { display: none !important; }
<?php for ($i = 0; $i <= 100; $i++): ?>
.score-width-<?php echo $i; ?> { width: <?php echo $i; ?>%; }
<?php endfor; ?>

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
    <!-- Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-stretch align-items-md-center mb-4 gap-3">
        <div>
            <h2 class="head-header"><i class="fas fa-poll-h text-primary me-2"></i><?php echo htmlspecialchars($quiz['title']); ?></h2>
            <p class="text-secondary mb-0">
                Class: <?php echo htmlspecialchars($quiz['class_name'] ?: 'All'); ?> | Marks: <?php echo intval($quiz['total_marks']); ?>
            </p>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn-header-outline flex-grow-1 flex-md-grow-0 justify-content-center" id="btnExportCsv">
                <i class="fas fa-file-export"></i> Export
            </button>
            <button type="button" class="btn-header-primary flex-grow-1 flex-md-grow-0 justify-content-center js-btn-load-module" data-module="quizzes.php">
                <i class="fas fa-arrow-left"></i> Back
            </button>
        </div>
    </div>

    <!-- Quick Stats -->
    <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-4 g-3 mb-4">
        <div class="col">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100">
                <div class="small fw-bold text-muted mb-1 text-uppercase">Submissions</div>
                <div class="h3 fw-bold mb-0 text-primary"><?php echo $actualAttempts; ?> <small class="text-muted attempts-total">/ <?php echo $counts['all']; ?></small></div>
            </div>
        </div>
        <div class="col">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100">
                <div class="small fw-bold text-muted mb-1 text-uppercase">Avg Performance</div>
                <div class="h3 fw-bold mb-0 text-success"><?php echo $avgPerformance; ?>%</div>
            </div>
        </div>
        <div class="col">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100">
                <div class="small fw-bold text-muted mb-1 text-uppercase">Violations</div>
                <div class="h3 fw-bold mb-0 text-danger"><?php echo $counts['violations']; ?></div>
            </div>
        </div>
        <div class="col">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100">
                <div class="small fw-bold text-muted mb-1 text-uppercase">Pending</div>
                <div class="h3 fw-bold mb-0 text-secondary"><?php echo $counts['pending']; ?></div>
            </div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="filter-bar d-flex flex-wrap gap-2">
        <div class="filter-pill active" data-filter="all">
            All Students <span class="pill-count"><?php echo $counts['all']; ?></span>
        </div>
        <div class="filter-pill" data-filter="status-completed">
            Completed <span class="pill-count"><?php echo $counts['completed']; ?></span>
        </div>
        <div class="filter-pill" data-filter="status-ongoing">
            In Progress <span class="pill-count"><?php echo $counts['ongoing']; ?></span>
        </div>
        <div class="filter-pill" data-filter="has-violations">
            With Violations <span class="pill-count"><?php echo $counts['violations']; ?></span>
        </div>
    </div>

    <!-- Main Table -->
    <div class="custom-table-card">
        <div class="card-header bg-white py-3 border-bottom-0 results-card-header">
            <div class="row align-items-center">
                <div class="col">
                    <div class="position-relative ms-3 results-search-wrap">
                        <i class="fas fa-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                        <input type="text" id="quizStudentSearch" class="form-control form-control-sm rounded-pill ps-5 bg-light border-0" placeholder="Search roll no or name...">
                    </div>
                </div>

            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="quizResultsTable">
                <thead class="bg-light small fw-bold text-secondary">
                    <tr>
                        <th class="ps-4 select-col"><input type="checkbox" id="selectAllResults" class="form-check-input"></th>
                        <th>Student Details</th>
                        <th>Score</th>
                        <th>Status</th>
                        <th>Date & Time</th>
                        <th>Violations</th>
                        <th class="text-end pe-4">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($results)): ?>
                        <tr><td colspan="7" class="text-center py-5 text-muted">No students found matching this quiz criteria.</td></tr>
                    <?php else: ?>
                        <?php foreach ($results as $r): 
                            $status = $r['status'] ?? 'pending';
                            $statusClass = "status-" . $status;
                            $hasViolations = $r['violations_count'] > 0;
                            $percentage = ($quiz['total_marks'] > 0 && $r['score'] !== null) ? round(($r['score'] / $quiz['total_marks']) * 100) : 0;
                            $percentage = max(0, min(100, (int)$percentage));
                            $scoreColor = ($r['score'] === null) ? 'text-muted' : (($percentage >= 80) ? 'text-success' : (($percentage >= 40) ? 'text-warning' : 'text-danger'));
                        ?>
                            <tr class="result-item <?php echo $statusClass; ?> <?php echo $hasViolations ? 'has-violations' : ''; ?>" data-student-id="<?php echo $r['student_id']; ?>">
                                <td class="ps-4">
                                    <input type="checkbox" class="result-check form-check-input" value="<?php echo $r['student_id']; ?>">
                                </td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <div class="rounded-circle bg-light d-flex align-items-center justify-content-center me-3 result-avatar">
                                            <i class="fas fa-user text-primary opacity-50"></i>
                                        </div>
                                        <div>
                                            <div class="fw-bold text-dark"><?php echo htmlspecialchars($r['name']); ?></div>
                                            <div class="small text-muted">Roll: <?php echo htmlspecialchars($r['roll_no']); ?> • <?php echo htmlspecialchars($r['student_class']); ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($r['attempt_id']): ?>
                                        <div class="fw-bold <?php echo $scoreColor; ?> score-value">
                                            <?php echo $r['score'] !== null ? intval($r['score']) : 0; ?>
                                            <small class="text-muted fw-normal score-total">/ <?php echo intval($quiz['total_marks']); ?></small>
                                        </div>
                                        <div class="progress mt-1 score-progress">
                                            <div class="progress-bar <?php echo str_replace('text-', 'bg-', $scoreColor); ?> score-width-<?php echo $percentage; ?>"></div>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted small fw-medium">No Attempt</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="status-badge <?php echo $statusClass; ?>"><?php echo ($r['attempt_id'] === null) ? 'Unopened' : ucfirst($r['status']); ?></span>
                                </td>
                                <td class="small text-muted">
                                    <?php 
                                        if ($r['attempt_id']) {
                                            echo "Start: " . date('M d, H:i', strtotime($r['start_time']));
                                            if ($r['end_time']) echo "<br>End: " . date('M d, H:i', strtotime($r['end_time']));
                                        } else {
                                            echo "<span class='text-muted small'>—</span>";
                                        }
                                    ?>
                                </td>
                                <td>
                                    <?php if (!$r['attempt_id']): ?>
                                        <span class="text-muted small">—</span>
                                    <?php elseif ($hasViolations): ?>
                                        <span class="badge bg-danger rounded-pill"><i class="fas fa-exclamation-triangle me-1"></i><?php echo $r['violations_count']; ?></span>
                                    <?php else: ?>
                                        <span class="text-success small"><i class="fas fa-check-circle"></i> Clean</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-4">
                                    <?php if ($r['attempt_id']): ?>
                                        <button class="btn btn-sm btn-light border rounded-pill px-3 review-btn" data-attempt-id="<?php echo $r['attempt_id']; ?>" data-student-name="<?php echo htmlspecialchars($r['name'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <i class="fas fa-eye me-1"></i>Review
                                        </button>
                                    <?php else: ?>
                                        <span class="badge bg-light text-muted border rounded-pill px-3 py-1 small fw-bold">No Attempt</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Bulk Action Bar -->
<div class="bulk-action-bar" id="bulkActionBar">
    <div class="d-flex align-items-center gap-2 me-1">
        <span class="bulk-count" id="selectedCount">0</span>
        <span class="small fw-bold text-muted">Selected</span>
    </div>
    <div class="h-100 border-start border-light mx-2 results-divider"></div>
    <button class="bulk-btn js-btn-bulk-action" data-action="export">
        <i class="fas fa-file-csv text-success"></i> Export CSV
    </button>
    <button class="bulk-btn js-btn-bulk-action" data-action="delete">
        <i class="fas fa-trash-alt text-danger"></i> Delete Attempt
    </button>
    <button class="bulk-btn-close ms-2" id="btnClearSelection" title="Cancel">
        <i class="fas fa-times"></i>
    </button>
</div>

<!-- Review Modal -->
<div class="modal fade" id="reviewModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom-0 pb-0">
                <h5 class="modal-title fw-bold" id="reviewTitle">Student Review</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4" id="reviewContent">
                <!-- Data loaded via JS -->
            </div>
            <div class="modal-footer border-top-0">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script nonce="<?php echo CSP_NONCE; ?>">
(function() {
    const table = document.getElementById('quizResultsTable');
    const searchInput = document.getElementById('quizStudentSearch');
    const filterPills = document.querySelectorAll('.filter-pill');
    const selectAll = document.getElementById('selectAllResults');
    const checks = document.querySelectorAll('.result-check');
    const bulkBar = document.getElementById('bulkActionBar');

    // 1. Search Filter
    searchInput.addEventListener('input', function() {
        const term = this.value.toLowerCase();
        document.querySelectorAll('.result-item').forEach(tr => {
            const matches = tr.innerText.toLowerCase().includes(term);
            tr.setAttribute('data-search-hidden', matches ? '0' : '1');
            applyFilters();
        });
    });

    // 2. Tab Filters
    filterPills.forEach(pill => {
        pill.addEventListener('click', function() {
            filterPills.forEach(p => p.classList.remove('active'));
            this.classList.add('active');
            applyFilters();
        });
    });

    function applyFilters() {
        const activeTab = document.querySelector('.filter-pill.active').getAttribute('data-filter');
        document.querySelectorAll('.result-item').forEach(tr => {
            const isHiddenSearch = tr.getAttribute('data-search-hidden') === '1';
            const matchesTab = (activeTab === 'all' || tr.classList.contains(activeTab));
            tr.classList.toggle('is-filter-hidden', isHiddenSearch || !matchesTab);
        });
    }

    // 3. Selection Logic
    selectAll.addEventListener('change', function() {
        checks.forEach(c => {
            if (!c.closest('tr').classList.contains('is-filter-hidden')) {
                c.checked = this.checked;
            }
        });
        updateBulkBar();
    });

    checks.forEach(c => c.addEventListener('change', updateBulkBar));

    function updateBulkBar() {
        const count = document.querySelectorAll('.result-check:checked').length;
        document.getElementById('selectedCount').innerText = count;
        if(count > 0) bulkBar.classList.add('active');
        else bulkBar.classList.remove('active');
        selectAll.checked = (count > 0 && count === document.querySelectorAll('.result-check').length);
    }

    window.clearSelection = function() {
        selectAll.checked = false;
        checks.forEach(c => c.checked = false);
        updateBulkBar();
    };

    // 4. Actions
    window.bulkAction = function(type) {
        const selected = Array.from(document.querySelectorAll('.result-check:checked')).map(c => c.value);
        if (selected.length === 0) return;

        if (type === 'delete') {
            if (!confirm(`Are you sure you want to delete ${selected.length} attempts? This will allow students to retake the quiz.`)) return;
            
            toggleLoading(true);
            const formData = new FormData();
            formData.append('action', 'delete_attempts');
            formData.append('quiz_id', '<?php echo intval($quiz_id); // nosemgrep ?>');
            selected.forEach(id => formData.append('ids[]', id));
            formData.append('csrf_token', <?php echo json_encode($_SESSION['csrf_token'] ?? ''); ?>);

            fetch('quiz_results.php?ajax=1', { method: 'POST', body: formData })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        showToast(data.message, 'success');
                        reloadModule();
                    } else {
                        showToast(data.error || 'Server error', 'danger');
                    }
                })
                .finally(() => toggleLoading(false));
        } else if (type === 'export') {
            exportQuizResultsCsv(selected);
            clearSelection();
        }
    };

    window.reviewAttempt = function(attemptId, studentName) {
        document.getElementById('reviewTitle').innerText = `Answer Review: ${studentName}`;
        const container = document.getElementById('reviewContent');
        container.innerHTML = '<div class="text-center py-5"><div class="spinner-border text-primary"></div><p class="mt-2">Loading answers...</p></div>';
        
        const modal = new bootstrap.Modal(document.getElementById('reviewModal'));
        modal.show();

        const formData = new FormData();
        formData.append('action', 'get_review_data');
        formData.append('attempt_id', attemptId);
        formData.append('quiz_id', '<?php echo intval($quiz_id); // nosemgrep ?>');
        formData.append('csrf_token', <?php echo json_encode($_SESSION['csrf_token'] ?? ''); ?>);

        fetch('quiz_results.php?ajax=1', { method: 'POST', body: formData })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    renderReview(data.data);
                } else {
                    container.innerHTML = `<div class="alert alert-danger">${data.error}</div>`;
                }
            });
    };

    function renderReview(questions) {
        const container = document.getElementById('reviewContent');
        if (!questions.length) {
            container.innerHTML = '<div class="text-center text-muted py-4">No questions found.</div>';
            return;
        }

        let html = '';
        questions.forEach((q, i) => {
            html += `
                <div class="review-question-card p-3">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="fw-bold text-primary">Q${i+1}</span>
                        <span>${q.is_correct ? '<i class="fas fa-check-circle text-success"></i>' : (q.selected_option ? '<i class="fas fa-times-circle text-danger"></i>' : '<i class="fas fa-minus-circle text-muted"></i>')}</span>
                    </div>
                    <p class="mb-3 fw-medium">${escapeHtml(q.question_text)}</p>
                    <div class="row g-2">
                        ${renderOption('A', q.option_a, q.correct_option, q.selected_option)}
                        ${renderOption('B', q.option_b, q.correct_option, q.selected_option)}
                        ${renderOption('C', q.option_c, q.correct_option, q.selected_option)}
                        ${renderOption('D', q.option_d, q.correct_option, q.selected_option)}
                    </div>
                </div>
            `;
        });
        container.innerHTML = html;
    }

    function renderOption(key, text, correct, selected) {
        if (!text) return '';
        let cls = 'option-row ';
        if (key === correct) cls += 'option-correct ';
        else if (key === selected && key !== correct) cls += 'option-incorrect ';
        
        let label = '';
        if (key === selected) label = ' (Student Selected)';
        if (key === correct) label += ' ✓ Correct Answer';

        return `<div class="col-12"><div class="${cls} ${key === selected ? 'option-selected' : ''}"><strong>${key}:</strong> ${escapeHtml(text)}${label}</div></div>`;
    }

    function escapeHtml(text) {
        return text ? text.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;") : '';
    }

    const QUIZ_ID = <?php echo intval($quiz_id); // nosemgrep ?>;
    const QUIZ_CSRF = <?php echo json_encode($_SESSION['csrf_token'] ?? ''); ?>;
    function exportQuizResultsCsv(studentIds = []) {
        const formData = new FormData();
        formData.append('quiz_id', QUIZ_ID);
        formData.append('ajax', '1');
        formData.append('export', 'csv');
        formData.append('csrf_token', QUIZ_CSRF);
        studentIds.forEach(id => formData.append('student_ids[]', id));

        const exportUrl = typeof getAjaxTargetUrl === 'function' ? getAjaxTargetUrl('quiz_results.php') : 'quiz_results.php';
        fetch(exportUrl, { method: 'POST', body: formData, credentials: 'same-origin' })
            .then(async response => {
                if (!response.ok) throw new Error((await response.text()).trim() || 'Export failed');
                return response.blob();
            })
            .then(blob => {
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = 'quiz_results.csv';
                document.body.appendChild(link);
                link.click();
                link.remove();
                URL.revokeObjectURL(url);
                showToast('Quiz results exported.', 'success');
            })
            .catch(() => showToast('Quiz results export failed.', 'danger'));
    }
    window.exportToCSV = function() {
        exportQuizResultsCsv();
    };

    // Attach dynamic click listeners for review buttons
    document.querySelectorAll('.review-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const attemptId = this.getAttribute('data-attempt-id');
            const studentName = this.getAttribute('data-student-name');
            window.reviewAttempt(attemptId, studentName);
        });
    });

    // CSP Event Listener Bindings for quiz_results.php
    document.getElementById('btnOpenSessionModal')?.addEventListener('click', function() {
        if (typeof openSessionModal === 'function') openSessionModal();
    });
    document.getElementById('btnExportCsv')?.addEventListener('click', function() {
        if (typeof exportToCSV === 'function') exportToCSV();
    });
    document.getElementById('btnClearSelection')?.addEventListener('click', function() {
        if (typeof clearSelection === 'function') clearSelection();
    });

    document.addEventListener('click', function(e) {
        const modBtn = e.target.closest('.js-btn-load-module[data-module]');
        if (modBtn) {
            const modUrl = modBtn.dataset.module;
            if (modUrl && typeof loadModule === 'function') loadModule(modUrl, null);
            return;
        }

        const bulkBtn = e.target.closest('.js-btn-bulk-action[data-action]');
        if (bulkBtn) {
            const action = bulkBtn.dataset.action;
            if (action && typeof bulkAction === 'function') bulkAction(action);
            return;
        }
    });
})();
</script>


