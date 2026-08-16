<?php
/**
 * ScholarAIMS - Campus Announcements & Multi-Channel Notice Board Controller
 * Part of ScholarAIMS ERP Architectural Modularization (optimized.md)
 * Deconstructed from monolithic script into Service-Layer Architecture.
 */

ob_start();

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/security.php');
require_once('../includes/AnnouncementService.php');

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

if (!isset($_SESSION['user_id'])) {
    if ($isAjax) {
        http_response_code(401);
        exit(json_encode(['status' => 'error', 'message' => 'Unauthorized']));
    }
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

// Prevent student accounts from accessing this admin management page
if (isset($_SESSION['role']) && $_SESSION['role'] === 'student' && !empty($_SESSION['student_id'])) {
    header("Location: student_portal.php");
    exit;
}

$institution    = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = (int)$institution['id'];

if (!checkPermission('announcements')) {
    if ($isAjax) {
        http_response_code(403);
        exit(json_encode(['status' => 'error', 'message' => 'Access Denied.']));
    }
    $_SESSION['error_message'] = "Access Denied.";
    header("Location: index.php");
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$user_email = $_SESSION['email'] ?? 'System';
$message = '';
$messageType = '';

// Pre-fetch Data via Service Layer
$ann_data      = AnnouncementService::getAnnouncementsData($conn, $institution_id);
$sms_settings  = $ann_data['sms_settings'];
$classes       = $ann_data['classes'];
$announcements = $ann_data['announcements'];

// Handle POST actions via Service Layer
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $message = "Invalid CSRF token.";
        $messageType = 'error';
    } else {
        $action = $_POST['action'];
        if ($action === 'add_announcement') {
            $resp = AnnouncementService::addAnnouncement($conn, $institution_id, $_POST, $_FILES['attachment'] ?? null, $sms_settings, $institution, $user_email);
            $message = $resp['message'];
            $messageType = $resp['status'];
            // Refresh list
            $ann_data = AnnouncementService::getAnnouncementsData($conn, $institution_id);
            $announcements = $ann_data['announcements'];
        } elseif ($action === 'delete_announcement') {
            $id = (int)($_POST['id'] ?? 0);
            $resp = AnnouncementService::deleteAnnouncement($conn, $institution_id, $id, $user_email);
            $message = $resp['message'];
            $messageType = $resp['status'];
            // Refresh list
            $ann_data = AnnouncementService::getAnnouncementsData($conn, $institution_id);
            $announcements = $ann_data['announcements'];
        }
    }
}

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Announcements - Institute Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/announcements.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/announcements.css?v=<?php echo getAssetVersion(); ?>">
<?php endif; ?>

<div class="container-fluid pt-4 mb-5 px-4">
    <!-- Header Partial -->
    <?php include(__DIR__ . '/views/announcements/header.php'); ?>

    <?php if (!empty($message)): ?>
        <script nonce="<?= CSP_NONCE ?>">
            (function() {
                const msg = <?php echo json_encode($message); ?>;
                const type = "<?php echo $messageType === 'success' ? 'success' : 'error'; ?>";
                if (typeof window.showToast === 'function') {
                    window.showToast(msg, type);
                }
            })();
        </script>
    <?php endif; ?>

    <!-- Notice List Partial -->
    <?php include(__DIR__ . '/views/announcements/notice_list.php'); ?>
</div>

<!-- Modal & FAB Partial -->
<?php include(__DIR__ . '/views/announcements/create_modal.php'); ?>

<?php if (!$isAjax): ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php endif; ?>
<script src="assets/js/announcements.js?v=<?php echo getAssetVersion(); ?>"></script>

<?php if (!$isAjax): ?>
    <?php require_once('../includes/layout/footer.php'); ?>
</body>
</html>
<?php endif; 
ob_end_flush();
?>
