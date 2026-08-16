<?php
/**
 * ScholarAIMS - Homework Review & Grading Controller
 * Modular Controller Layer
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/HomeworkService.php');
require_once('../includes/security.php');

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
$institution_id = (int)$institution['id'];
$active_session_id = (int)($institution['active_session_id'] ?? 0);
$user_id = (int)$_SESSION['user_id'];
$is_admin = ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'owner');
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

$homeworkService = new HomeworkService($conn, $institution_id, $active_session_id, $user_id);
$hw = $homeworkService->getHomeworkDetails($hw_id);

if (!$hw) {
    if ($isAjax) { echo json_encode(['error' => 'Homework not found']); exit; }
    echo "<div class='alert alert-danger m-4'>Homework not found or unauthorized access.</div>";
    exit;
}

// Access Restriction: Staff can only review homework in their Technology
$user_role = strtolower($_SESSION['role'] ?? '');
$user_tech_id = intval($_SESSION['technology_id'] ?? 0);
$is_restricted_role = in_array($user_role, ['teacher', 'staff', 'hod', 'coordinator']);

if ($is_restricted_role && $user_tech_id > 0 && intval($hw['technology_id']) !== $user_tech_id) {
    if ($isAjax) { echo json_encode(['error' => 'Access Denied: You can only review homework for your assigned program.']); exit; }
    echo "<div class='alert alert-danger m-4'>Access Denied: You can only review homework for your assigned program.</div>";
    exit;
}

if (!$is_admin && intval($hw['created_by']) !== $user_id) {
    if ($isAjax) { echo json_encode(['error' => 'Unauthorized: You can only review homework you created.']); exit; }
    echo "<div class='alert alert-danger m-4'>Unauthorized: You can only review homework you created.</div>";
    exit;
}

// Handle AJAX Single Grading Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_homework_submission') {
    header('Content-Type: application/json');
    if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        echo json_encode(['error' => 'CSRF Verification Failed']);
        exit;
    }

    // Rate Limiting
    require_once('../includes/database_rate_limiter.php');
    $rateLimiter = new DatabaseRateLimiter($conn);
    $ip_hash = md5($_SERVER['REMOTE_ADDR'] ?? '');
    $limit_check = $rateLimiter->check($ip_hash, 'grade_homework', 30, 60);
    if (!$limit_check['allowed']) {
        echo json_encode(['error' => 'Too many requests. Wait ' . $limit_check['reset_in'] . 's']);
        exit;
    }

    $sub_id = intval($_POST['submission_id'] ?? 0);
    $status = $_POST['status'] ?? 'submitted';
    $grade = isset($_POST['grade']) && $_POST['grade'] !== '' ? $_POST['grade'] : null;
    $feedback = trim($_POST['feedback'] ?? '');

    if ($grade !== null && (!is_numeric($grade) || $grade < 0 || $grade > 100)) {
        echo json_encode(['error' => 'Grade must be between 0 and 100']);
        exit;
    }
    if (strlen($feedback) > 2000) {
        echo json_encode(['error' => 'Feedback too long (max 2000 chars)']);
        exit;
    }

    $res = $homeworkService->updateSubmissionGrade($sub_id, $hw_id, $status, $grade, $feedback);
    echo json_encode($res);
    exit;
}

// Handle AJAX Bulk Grading Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'bulk_update_submissions') {
    header('Content-Type: application/json');
    if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        echo json_encode(['error' => 'CSRF Verification Failed']);
        exit;
    }

    require_once('../includes/database_rate_limiter.php');
    $rateLimiter = new DatabaseRateLimiter($conn);
    $ip_hash = md5($_SERVER['REMOTE_ADDR'] ?? '');
    $limit_check = $rateLimiter->check($ip_hash, 'bulk_grade_homework', 15, 60);
    if (!$limit_check['allowed']) {
        echo json_encode(['error' => 'Too many requests. Wait ' . $limit_check['reset_in'] . 's']);
        exit;
    }

    $student_ids = $_POST['student_ids'] ?? [];
    $status = $_POST['status'] ?? 'submitted';
    $grade = isset($_POST['grade']) && $_POST['grade'] !== '' ? $_POST['grade'] : null;
    $feedback = trim($_POST['feedback'] ?? '');

    if ($grade !== null && (!is_numeric($grade) || $grade < 0 || $grade > 100)) {
        echo json_encode(['error' => 'Invalid grade value']);
        exit;
    }
    if (strlen($feedback) > 2000) {
        echo json_encode(['error' => 'Feedback too long']);
        exit;
    }

    $res = $homeworkService->bulkUpdateSubmissions($hw_id, $student_ids, $status, $grade, $feedback);
    echo json_encode($res);
    exit;
}

// Check Academic Session Restriction
if ($active_session_id > 0 && !empty($hw['session_id']) && intval($hw['session_id']) !== $active_session_id) {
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
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2">Session Lock</span>
                        </div>
                        <p class="text-muted mb-0 small">This record belongs to a different academic session. Please switch your active session to the matching year to view or manage this content.</p>
                    </div>
                    <div class="d-flex w-100 w-md-auto gap-2 py-1 ms-md-auto">
                        <button type="button" class="btn btn-light btn-sm fw-bold flex-grow-1 flex-md-grow-0 px-md-4 border js-load-homework">
                            <i class="fas fa-arrow-left me-1"></i> Back
                        </button>
                        <button type="button" class="btn btn-primary btn-sm fw-bold flex-grow-1 flex-md-grow-0 px-md-4 js-open-session-modal">
                            <i class="fas fa-calendar-alt me-1"></i> Switch Session
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <?php
        exit;
    }
}

// Fetch Submissions and Statistics via Service with Targeted Scope
$tech_filter_id = !empty($hw['technology_id']) ? intval($hw['technology_id']) : null;
$dept_filter_id = !empty($hw['department_id']) ? intval($hw['department_id']) : null;
$session_filter_id = !empty($hw['session_id']) ? intval($hw['session_id']) : null;

$submissionsData = $homeworkService->getHomeworkSubmissions(
    $hw_id,
    $hw['class_name'],
    $hw['section'] ?? '',
    $hw['due_date'] ?? null,
    $tech_filter_id,
    $dept_filter_id,
    $session_filter_id
);
$submissions = $submissionsData['submissions'];
$stats = $submissionsData['stats'];

// Handle CSV Export
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['export'] ?? '') === 'csv') {
    if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        http_response_code(403);
        exit('Invalid security token.');
    }
    
    $filename = "Homework_Submissions_" . preg_replace('/[^a-zA-Z0-9]/', '_', $hw['title']) . "_" . date('Y-m-d') . ".csv";
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Student Name', 'Roll No', 'Section', 'Status', 'Submitted At', 'Grade', 'Feedback']);
    
    foreach ($submissions as $s) {
        $status = !empty($s['submission_id']) ? ucfirst($s['status'] ?? 'submitted') : 'Waiting';
        $fields = [
            'name' => $s['name'],
            'roll' => $s['roll_no'],
            'section' => $s['student_section'] ?? '',
            'status' => $status,
            'grade' => ($s['grade'] !== null && $s['grade'] !== '') ? $s['grade'] . '/100' : '-',
            'feedback' => $s['feedback'] ?: '-'
        ];
        foreach ($fields as $k => $v) {
            if (preg_match('/^[=\+\-@]/', (string)$v)) $fields[$k] = "'" . $v;
        }
        
        fputcsv($output, [
            $fields['name'],
            $fields['roll'],
            $fields['section'],
            $fields['status'],
            !empty($s['submitted_at']) ? date('Y-m-d h:i A', strtotime($s['submitted_at'])) : '-',
            $fields['grade'],
            $fields['feedback']
        ]);
    }
    fclose($output);
    exit;
}

// Generate PDF data payload for client
$pdfData = [];
foreach ($submissions as $s) {
    $pdfData[] = [
        'name' => $s['name'] . ' (Roll: ' . $s['roll_no'] . ')',
        'status' => !empty($s['submission_id']) ? ucfirst($s['status'] ?? 'submitted') : 'Waiting',
        'at' => !empty($s['submitted_at']) ? date('d M, h:i A', strtotime($s['submitted_at'])) : '-',
        'grade' => ($s['grade'] !== null && $s['grade'] !== '') ? $s['grade'] . ' / 100' : '-'
    ];
}
?>

<link rel="stylesheet" href="assets/css/homework_review.css?v=<?php echo file_exists('assets/css/homework_review.css') ? filemtime('assets/css/homework_review.css') : time(); ?>">
<meta name="csrf-token" content="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

<!-- Submissions Review Partial -->
<?php include('views/homework/submission_review.php'); ?>

<!-- Review & Bulk Grading Modals Partial -->
<?php include('views/homework/review_modals.php'); ?>

<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.2/jspdf.plugin.autotable.min.js"></script>
<script src="assets/js/homework_review.js?v=<?php echo file_exists('assets/js/homework_review.js') ? filemtime('assets/js/homework_review.js') : time(); ?>"></script>
<script>
if (typeof window.initHomeworkReview === 'function') {
    window.initHomeworkReview({
        hwId: <?php echo json_encode($hw_id); ?>,
        hwTitle: <?php echo json_encode($hw['title']); ?>,
        hwClass: <?php echo json_encode($hw['class_name'] . (!empty($hw['section']) ? ' - Section ' . $hw['section'] : '')); ?>,
        hwSubject: <?php echo json_encode($hw['subject_name'] ?? 'General'); ?>,
        csrfToken: <?php echo json_encode($_SESSION['csrf_token'] ?? ''); ?>,
        submissionsPdfData: <?php echo json_encode($pdfData); ?>
    });
}
</script>
