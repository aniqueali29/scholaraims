<?php
/**
 * ScholarAIMS - Student Admissions Management Controller
 * Part of ScholarAIMS ERP Architectural Modularization
 * Deconstructed from monolithic script into Service-Layer Architecture.
 */

ob_start();

require_once __DIR__ . '/../includes/bootstrap.php';
require_once('../includes/license_helper.php');
require_once('../includes/AdmissionsService.php');

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

function admissionsDeny($message = 'Access denied.', $statusCode = 403) {
    global $isAjax;
    http_response_code($statusCode);
    if ($isAjax || $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => $message]);
    } else {
        echo "<div class='alert alert-danger m-4'>" . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . "</div>";
    }
    exit;
}

requireLogin(
    $_SERVER['REQUEST_URI'] ?? null,
    $isAjax || $_SERVER['REQUEST_METHOD'] === 'POST',
    ['success' => false, 'message' => 'Please sign in with a staff account.'],
    "<div class='alert alert-danger m-4'>Please sign in with a staff account.</div>"
);

if (($_SESSION['role'] ?? '') === 'student') {
    admissionsDeny('Please sign in with a staff account.', 401);
}

$institution = requireInstitutionApproval($conn);
$inst_id = (int)$institution['id'];
$active_session_id = isset($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;
$userEmail = $_SESSION['email'] ?? 'Unknown Admin';
$currentUserId = (int)$_SESSION['user_id'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if (!checkPermission('registration_records')) {
    admissionsDeny('You do not have permission to manage admission records.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (empty($csrfToken) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrfToken)) {
        admissionsDeny('Invalid security token.');
    }
}

$admissionsService = new AdmissionsService($conn, $inst_id, $active_session_id, $currentUserId);

// Handle Actions (Approve/Reject/Delete/Enroll/Export)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = trim($_POST['action']);
    $submissionId = intval($_POST['id'] ?? $_POST['submission_id'] ?? 0);

    if ($action === 'update_status') {
        $targetTechId = isset($_POST['technology_id']) ? (int)$_POST['technology_id'] : null;
        $overrideQuota = !empty($_POST['override_quota']);
        $result = $admissionsService->updateStatus($submissionId, trim($_POST['status'] ?? 'pending'), $_POST['reason'] ?? null, $userEmail, $targetTechId, $overrideQuota);
        header('Content-Type: application/json');
        echo json_encode($result);
        exit;
    }

    if ($action === 'get_funnel') {
        $result = $admissionsService->getAdmissionsFunnel($_POST);
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'funnel' => $result]);
        exit;
    }

    if ($action === 'get_quotas') {
        $sessFilter = isset($_POST['session_id']) ? (int)$_POST['session_id'] : $active_session_id;
        $result = $admissionsService->getProgramSeatQuotas($sessFilter);
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'quotas' => $result]);
        exit;
    }

    if ($action === 'set_archived') {
        $result = $admissionsService->setArchived($submissionId, ($_POST['archived'] ?? '0') === '1', $userEmail);
        header('Content-Type: application/json');
        echo json_encode($result);
        exit;
    }

    if ($action === 'update_document_status') {
        $result = $admissionsService->updateDocumentStatus($submissionId, $_POST['document_status'] ?? 'pending', $userEmail);
        header('Content-Type: application/json');
        echo json_encode($result);
        exit;
    }

    if ($action === 'add_internal_note') {
        $result = $admissionsService->addInternalNote($submissionId, $_POST['note'] ?? '', $userEmail);
        header('Content-Type: application/json');
        echo json_encode($result);
        exit;
    }

    if ($action === 'assign_reviewer') {
        $result = $admissionsService->assignReviewer($submissionId, (int)($_POST['reviewer_id'] ?? 0), $userEmail);
        header('Content-Type: application/json');
        echo json_encode($result);
        exit;
    }

    if ($action === 'view_details') {
        $result = $admissionsService->getSubmissionDetails($submissionId);
        header('Content-Type: application/json');
        echo json_encode($result);
        exit;
    }

    if ($action === 'prepare_enrollment') {
        $result = $admissionsService->prepareEnrollment($submissionId, $active_session_id);
        header('Content-Type: application/json');
        echo json_encode($result);
        exit;
    }

    if ($action === 'complete_enrollment') {
        $result = $admissionsService->completeEnrollment($_POST, $userEmail, $institution);
        header('Content-Type: application/json');
        echo json_encode($result);
        exit;
    }
}

// Pagination & Query Overview
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = in_array((int)($_GET['per_page'] ?? 25), [25, 50, 100], true) ? (int)($_GET['per_page'] ?? 25) : 25;
$overview = $admissionsService->getOverview($_GET, $page, $per_page);

$submissions        = $overview['submissions'];
$total_records      = $overview['total_records'];
$total_pages        = $overview['total_pages'];
$page               = $overview['page'];
$per_page           = $overview['per_page'];
$offset             = $overview['offset'];
$total_overall      = $overview['total_overall'];
$pending_count      = $overview['pending_count'];
$under_review_count = $overview['under_review_count'];
$approved_count     = $overview['approved_count'];
$enrolled_count     = $overview['enrolled_count'];
$avg_score          = $overview['avg_score'];
$available_sessions = $overview['available_sessions'];
$search             = $overview['search'];
$status_filter      = $overview['status_filter'];
$archive_filter     = $overview['archive_filter'];
$assignee_filter    = $overview['assignee_filter'];
$reviewers          = $overview['reviewers'];
$document_filter    = $overview['document_filter'];
$date_from          = $overview['date_from'];
$date_to            = $overview['date_to'];
$score_min          = $overview['score_min'];
$score_max          = $overview['score_max'];
$session_filter     = $overview['session_filter'];
$funnel             = $overview['funnel'] ?? [];
$seat_quotas        = $overview['seat_quotas'] ?? [];

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Student Admissions | Admin</title>
    <link rel="stylesheet" href="assets/vendors/bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
    <link rel="stylesheet" href="assets/css/responsive_filter_drawer.css?v=<?php echo file_exists('assets/css/responsive_filter_drawer.css') ? filemtime('assets/css/responsive_filter_drawer.css') : getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/student_admissions.css?v=<?= filemtime(__DIR__ . '/assets/css/student_admissions.css') ?>">
</head>
<body>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
    <link rel="stylesheet" href="assets/css/responsive_filter_drawer.css?v=<?php echo file_exists('assets/css/responsive_filter_drawer.css') ? filemtime('assets/css/responsive_filter_drawer.css') : getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/student_admissions.css?v=<?= filemtime(__DIR__ . '/assets/css/student_admissions.css') ?>">
<?php endif; ?>

<div class="sa-module-page admissions-container" data-csrf-token="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
    <!-- Header Partial -->
    <?php include(__DIR__ . '/views/admissions/header.php'); ?>

    <!-- KPI Analytics Cards Partial -->
    <?php include(__DIR__ . '/views/admissions/stats_cards.php'); ?>

    <!-- Program Seat Quota Widget Partial -->
    <?php include(__DIR__ . '/views/admissions/quota_widget.php'); ?>

    <!-- Filter Bar Partial -->
    <?php include(__DIR__ . '/views/admissions/filter_bar.php'); ?>

    <!-- Submissions Table Partial -->
    <?php include(__DIR__ . '/views/admissions/table.php'); ?>
</div>

<!-- Details Modal Partial -->
<?php include(__DIR__ . '/views/admissions/details_modal.php'); ?>

<!-- Enrollment Modal Partial -->
<?php include(__DIR__ . '/views/admissions/enroll_modal.php'); ?>

<script src="assets/js/student_admissions.js?v=<?php echo getAssetVersion(); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>

<?php 
if (!$isAjax): ?>
</body>
</html>
<?php endif; 
ob_end_flush();
?>
