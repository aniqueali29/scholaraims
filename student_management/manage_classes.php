<?php
/**
 * ScholarAIMS - Grade & Class Management Controller
 * Part of ScholarAIMS ERP Architectural Modularization
 * Deconstructed from 694-line monolith into Service-Layer Architecture.
 */

ob_start();
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/TimetableService.php');

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php?redirect=" . urlencode($_SERVER['REQUEST_URI']));
    exit;
}

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

// Standard Dynamic Permission Check
if (!checkPermission('manage_classes')) {
    $_SESSION['error_message'] = "Access Denied: Specialized permission 'manage_classes' is required.";
    if (!$isAjax) {
        header("Location: ../dashboard/dashboard_home.php");
        exit;
    } else {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Access Denied: Permission manage_classes required.']);
        exit;
    }
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$active_session_id = (int)($institution['active_session_id'] ?? -1);
$timetableService = new TimetableService($conn, $institution_id, $active_session_id);
$user_email = $_SESSION['email'] ?? '';

$message = '';
$messageType = '';

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($isAjax) {
        header('Content-Type: application/json');
    }

    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $resp = ['status' => 'error', 'message' => 'Invalid CSRF token.'];
    } else {
        $action = $_POST['action'];

        if ($action === 'rename_class') {
            $old_name = trim($_POST['old_class_name'] ?? '');
            $new_name = trim($_POST['new_class_name'] ?? '');
            $resp = $timetableService->renameClass($old_name, $new_name, $user_email);
        } elseif ($action === 'rename_section') {
            $old_name = trim($_POST['old_section_name'] ?? '');
            $new_name = trim($_POST['new_section_name'] ?? '');
            $resp = $timetableService->renameSection($old_name, $new_name, $user_email);
        } else {
            $resp = ['status' => 'error', 'message' => 'Unknown action.'];
        }
    }

    if ($isAjax) {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');
        echo json_encode($resp);
        exit;
    }

    $message = $resp['message'];
    $messageType = $resp['status'];
}

// Fetch Overview Data
$overviewData = $timetableService->getClassManagementOverview();
$classes        = $overviewData['classes'];
$sections       = $overviewData['sections'];
$total_students = $overviewData['total_students'];
$total_subjects = $overviewData['total_subjects'];
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Classes — Student Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/classes.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
<?php endif; ?>

<!-- External Module Stylesheet -->
<link rel="stylesheet" href="assets/css/classes.css?v=<?php echo getAssetVersion(); ?>">

<div class="container-fluid px-4 py-4">
    <?php include(__DIR__ . '/views/classes/overview.php'); ?>

    <?php if (!empty($message)): ?>
    <div class="alert alert-<?php echo $messageType === 'success' ? 'success' : 'danger'; ?> rounded-4 mb-4 border-0 shadow-sm px-4 py-3">
        <i class="fas fa-<?php echo $messageType === 'success' ? 'check-circle text-success' : 'exclamation-triangle text-danger'; ?> me-2"></i>
        <span class="fw-600"><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>

    <div class="row g-4">
        <?php
        include(__DIR__ . '/views/classes/class_list.php');
        include(__DIR__ . '/views/classes/section_list.php');
        ?>
    </div>
</div>

<?php include(__DIR__ . '/views/classes/modals.php'); ?>

<!-- Module Client JavaScript -->
<script src="assets/js/classes.js?v=<?php echo getAssetVersion(); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>

<?php if (!$isAjax): ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php endif; ?>
