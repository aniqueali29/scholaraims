<?php
/**
 * ScholarAIMS - Homework Review & Grading Controller
 * Modular Controller Layer delegating to HomeworkService
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/HomeworkService.php');
require_once('../includes/security.php');

if (empty($_SESSION['user_id'])) {
    header("location: ../auth/login.php?redirect=" . urlencode($_SERVER['REQUEST_URI'] ?? ''));
    exit;
}
if (($_SESSION['role'] ?? '') === 'student') {
    header("Location: student_portal.php");
    exit;
}

$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = (int)$institution['id'];
$active_session_id = (int)($institution['active_session_id'] ?? 0);
$user_id = (int)$_SESSION['user_id'];
$is_admin = in_array($_SESSION['role'] ?? '', ['admin', 'owner'], true);
$isAjax = isset($_GET['ajax']);

$hw_id = intval($_GET['id'] ?? 0);
if ($hw_id <= 0) {
    if ($isAjax) { echo json_encode(['error' => 'Invalid Homework ID.']); exit; }
    exit("<div class='alert alert-danger m-4'>Invalid Homework ID.</div>");
}

if (!checkPermission('homework')) {
    if ($isAjax) { echo json_encode(['error' => 'Permission Denied']); exit; }
    exit("<div class='alert alert-danger m-4'>You do not have permission to access this module.</div><script>window.location.href='index.php';</script>");
}

$homeworkService = new HomeworkService($conn, $institution_id, $active_session_id, $user_id);
$hw = $homeworkService->getHomeworkDetails($hw_id);

if (!$hw) {
    if ($isAjax) { echo json_encode(['error' => 'Homework not found']); exit; }
    exit("<div class='alert alert-danger m-4'>Homework not found or unauthorized access.</div>");
}

$user_role = strtolower($_SESSION['role'] ?? '');
$user_tech_id = intval($_SESSION['technology_id'] ?? 0);
$is_restricted_role = in_array($user_role, ['teacher', 'staff', 'hod', 'coordinator'], true);

if ($is_restricted_role && $user_tech_id > 0 && intval($hw['technology_id']) !== $user_tech_id) {
    if ($isAjax) { echo json_encode(['error' => 'Access Denied: You can only review homework for your assigned program.']); exit; }
    exit("<div class='alert alert-danger m-4'>Access Denied: You can only review homework for your assigned program.</div>");
}

if (!$is_admin && intval($hw['created_by']) !== $user_id) {
    if ($isAjax) { echo json_encode(['error' => 'Unauthorized: You can only review homework you created.']); exit; }
    exit("<div class='alert alert-danger m-4'>Unauthorized: You can only review homework you created.</div>");
}

// Handle AJAX Grading Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['update_homework_submission', 'bulk_update_submissions'], true)) {
    header('Content-Type: application/json');
    if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        exit(json_encode(['error' => 'CSRF Verification Failed']));
    }
    exit(json_encode($homeworkService->handleGradingAction($_POST['action'], $_POST, $hw_id, $_SERVER['REMOTE_ADDR'] ?? '')));
}

// Session Lock Validation
if ($active_session_id > 0 && !empty($hw['session_id']) && intval($hw['session_id']) !== $active_session_id) {
    if (!$isAjax) {
        header("Location: index.php?module=homework.php&error=session_mismatch");
        exit;
    }
    include('views/homework/session_restricted_card.php');
    exit;
}

$submissionsData = $homeworkService->getHomeworkSubmissions(
    $hw_id, $hw['class_name'], $hw['section'] ?? '', $hw['due_date'] ?? null,
    !empty($hw['technology_id']) ? intval($hw['technology_id']) : null,
    !empty($hw['department_id']) ? intval($hw['department_id']) : null,
    !empty($hw['session_id']) ? intval($hw['session_id']) : null
);
$submissions = $submissionsData['submissions'];
$stats = $submissionsData['stats'];

// Handle CSV Export
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['export'] ?? '') === 'csv') {
    if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        http_response_code(403);
        exit('Invalid security token.');
    }
    $homeworkService->exportSubmissionsCsv($submissions, $hw);
}

$pdfData = $homeworkService->formatSubmissionsPdfData($submissions);
?>

<link rel="stylesheet" href="assets/css/homework_review.css?v=<?= file_exists('assets/css/homework_review.css') ? filemtime('assets/css/homework_review.css') : time(); ?>">
<meta name="csrf-token" content="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

<?php include('views/homework/submission_review.php'); ?>
<?php include('views/homework/review_modals.php'); ?>

<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.2/jspdf.plugin.autotable.min.js"></script>
<script src="assets/js/homework_review.js?v=<?= file_exists('assets/js/homework_review.js') ? filemtime('assets/js/homework_review.js') : time(); ?>"></script>
<script>
if (typeof window.initHomeworkReview === 'function') {
    window.initHomeworkReview({
        hwId: <?= json_encode($hw_id) ?>,
        hwTitle: <?= json_encode($hw['title']) ?>,
        hwClass: <?= json_encode($hw['class_name'] . (!empty($hw['section']) ? ' - Section ' . $hw['section'] : '')) ?>,
        hwSubject: <?= json_encode($hw['subject_name'] ?? 'General') ?>,
        csrfToken: <?= json_encode($_SESSION['csrf_token'] ?? '') ?>,
        submissionsPdfData: <?= json_encode($pdfData) ?>
    });
}
</script>
