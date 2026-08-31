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
$admin_roles = ['admin', 'owner', 'super_admin', 'institution_admin'];
$is_admin = in_array($_SESSION['role'] ?? '', $admin_roles, true);
$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

function exitHomeworkReviewError(string $message, bool $isAjax, int $statusCode = 403): void {
    http_response_code($statusCode);
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'error', 'message' => $message]);
        exit;
    }
    exit("<div class='alert alert-danger m-4'>" . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . "</div>");
}

$hw_id = intval($_GET['id'] ?? 0);
if ($hw_id <= 0) {
    exitHomeworkReviewError('Invalid Homework ID.', $isAjax, 400);
}

if (!checkPermission('homework')) {
    exitHomeworkReviewError('You do not have permission to access this module.', $isAjax);
}

$homeworkService = new HomeworkService($conn, $institution_id, $active_session_id, $user_id);
$hw = $homeworkService->getHomeworkDetails($hw_id);

if (!$hw) {
    exitHomeworkReviewError('Homework not found or unauthorized access.', $isAjax, 404);
}

$user_role = strtolower($_SESSION['role'] ?? '');
$user_tech_id = intval($_SESSION['technology_id'] ?? 0);
$is_restricted_role = in_array($user_role, ['teacher', 'staff', 'hod', 'coordinator'], true);

if ($is_restricted_role && $user_tech_id > 0 && intval($hw['technology_id']) !== $user_tech_id) {
    exitHomeworkReviewError('Access Denied: You can only review homework for your assigned program.', $isAjax);
}

if (!$is_admin && intval($hw['created_by']) !== $user_id) {
    exitHomeworkReviewError('Unauthorized: You can only review homework you created.', $isAjax);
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

?>

<link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
<link rel="stylesheet" href="assets/css/homework_review.css?v=<?= file_exists('assets/css/homework_review.css') ? filemtime('assets/css/homework_review.css') : time(); ?>">
<meta name="csrf-token" content="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

<?php include('views/homework/submission_review.php'); ?>
<?php include('views/homework/review_modals.php'); ?>

<script src="assets/js/homework_review.js?v=<?= file_exists('assets/js/homework_review.js') ? filemtime('assets/js/homework_review.js') : time(); ?>"></script>
<script>
if (typeof window.initHomeworkReview === 'function') {
    window.initHomeworkReview({
        hwId: <?= json_encode($hw_id) ?>,
        csrfToken: <?= json_encode($_SESSION['csrf_token'] ?? '') ?>
    });
}
</script>
