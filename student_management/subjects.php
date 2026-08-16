<?php
/**
 * ScholarAIMS - Academic Subjects Controller
 * Part of ScholarAIMS ERP Architectural Modularization
 * Deconstructed from 984-line monolith into Service-Layer Architecture.
 */

ob_start();
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/TimetableService.php');

// REQUIRE LOGIN
if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

// Prevent student accounts from accessing this admin page
if (isset($_SESSION['role']) && $_SESSION['role'] === 'student' && !empty($_SESSION['student_id'])) {
    header("Location: student_portal.php");
    exit;
}

// CHECK INSTITUTION APPROVAL
$check = checkInstitutionApproval($conn);
$is_suspended = false;
$suspension_message = '';

if (!$check['approved']) {
    if ($check['institution'] && $check['institution']['approval_status'] === 'suspended') {
        $is_suspended = true;
        $suspension_message = $check['message'];
        $institution = $check['institution'];
    } else {
        $_SESSION['error_message'] = $check['message'];
        header("Location: institution_register.php");
        exit;
    }
} else {
    $institution = $check['institution'];
}

// PERMISSION CHECK
if (!checkPermission('subjects')) {
    $_SESSION['error_message'] = "Access Denied: You do not have permission to manage subjects.";
    header("Location: ../dashboard/dashboard_home.php");
    exit;
}

$institution_id = (int)$institution['id'];
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$active_session_id = (int)($institution['active_session_id'] ?? -1);
$timetableService = new TimetableService($conn, $institution_id, $active_session_id);

$user_id = (int)($_SESSION['user_id'] ?? 0);
$user_role = strtolower($_SESSION['role'] ?? '');
$user_email = $_SESSION['email'] ?? '';

$dropdownData       = $timetableService->getSubjectDropdownData($user_id, $user_role);
$all_technologies   = $dropdownData['all_technologies'];
$all_sections       = $dropdownData['all_sections'];
$all_classes        = $dropdownData['all_classes'];
$is_restricted_role = $dropdownData['is_restricted_role'];
$user_tech_ids      = $dropdownData['user_tech_ids'];

$message = '';
$messageType = '';

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && !$is_suspended) {
    if ($isAjax) {
        header('Content-Type: application/json');
    }

    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $resp = ['status' => 'error', 'message' => 'Invalid CSRF token.'];
    } else {
        $action = $_POST['action'];

        if ($action === 'add_subject') {
            $resp = $timetableService->addSubject($user_id, $user_email, $_POST, $is_restricted_role, $user_tech_ids);
        } elseif ($action === 'delete_subject') {
            $subject_id = (int)($_POST['subject_id'] ?? 0);
            $resp = $timetableService->deleteSubject($subject_id, $user_email);
        } elseif ($action === 'force_delete_subject') {
            $subject_id = (int)($_POST['subject_id'] ?? 0);
            $resp = $timetableService->forceDeleteSubject($subject_id, $user_email);
        } else {
            $resp = ['status' => 'error', 'message' => 'Invalid action.'];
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

// Fetch Filtered Subjects
$class_filter = $_GET['class'] ?? '';
$section_filter = $_GET['section'] ?? '';
$technology_filter = !empty($_GET['technology']) ? (int)$_GET['technology'] : 0;

$subjects = $timetableService->getSubjectsList([
    'class'      => $class_filter,
    'section'    => $section_filter,
    'technology' => $technology_filter
], $is_restricted_role, $user_tech_ids);
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Subjects - Students Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/subjects.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php endif; ?>

<!-- External Module Stylesheets -->
<link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
<link rel="stylesheet" href="assets/css/subjects.css?v=<?php echo getAssetVersion(); ?>">

<div class="container pt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="head-header mb-0"><i class="fas fa-book me-2 text-primary"></i>Academic Subjects</h2>
            <p class="text-secondary mb-0"><i class="fas fa-globe me-1"></i> Global Configuration: Applies to all academic sessions</p>
        </div>
    </div>

    <?php if (!empty($message)): ?>
        <script nonce="<?php echo CSP_NONCE; ?>">
            (function() {
                const msg = <?php echo json_encode($message); ?>;
                const type = "<?php echo $messageType === 'success' ? 'success' : 'danger'; ?>";
                if (typeof window.showToast === 'function') {
                    window.showToast(msg, type);
                }
            })();
        </script>
    <?php endif; ?>

    <div class="row g-4">
        <?php
        include(__DIR__ . '/views/subjects/form.php');
        include(__DIR__ . '/views/subjects/list.php');
        ?>
    </div>
</div>

<!-- Module JavaScript Asset -->
<script src="assets/js/subjects.js?v=<?php echo getAssetVersion(); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>

<?php if (!$isAjax): ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php endif; ?>
