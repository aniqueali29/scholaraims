<?php
/**
 * ScholarAIMS - Student ID Card Designer Controller
 * Part of ScholarAIMS ERP Architectural Modularization (optimized.md)
 * Deconstructed from monolithic script into Service-Layer Architecture.
 */

ob_start();

require_once('../connection/db_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/IdCardService.php');

$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

function idCardBuilderDeny(string $message = 'Access denied.', int $statusCode = 403): void {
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
    idCardBuilderDeny('Please sign in with a staff account.', 401);
}

$institution = requireInstitutionApproval($conn);
if (!isModuleEnabled('id_cards', $institution)) {
    header('Location: index.php');
    exit;
}
$inst_id = (int)$institution['id'];
$userEmail = $_SESSION['email'] ?? 'Unknown Admin';

if (!checkPermission('id_card_builder')) {
    idCardBuilderDeny('You do not have permission to manage ID card settings.');
}

// Handle AJAX Actions via IdCardService
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($isAjax) {
        error_reporting(0);
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json');
    }

    $csrfToken = $_POST['csrf_token'] ?? '';
    if (empty($csrfToken) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrfToken)) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token.']);
        exit;
    }

    if ($_POST['action'] === 'save_config') {
        echo json_encode(IdCardService::saveConfig($conn, $inst_id, $_POST, $_FILES, $userEmail));
        exit;
    }

    if ($_POST['action'] === 'count_students') {
        $dept_id    = (int)($_POST['dept_id'] ?? 0);
        $tech_id    = (int)($_POST['tech_id'] ?? 0);
        $sess_id    = (int)($_POST['sess_id'] ?? 0);
        $class_name = trim($_POST['class_name'] ?? '');
        $section    = trim($_POST['section'] ?? '');
        $cardStatus = (string)($_POST['card_status'] ?? '');
        echo json_encode(IdCardService::countStudents($conn, $inst_id, $dept_id, $tech_id, $sess_id, $class_name, $section, $cardStatus));
        exit;
    }

    if ($_POST['action'] === 'load_students') {
        $dept_id    = (int)($_POST['dept_id'] ?? 0);
        $tech_id    = (int)($_POST['tech_id'] ?? 0);
        $sess_id    = (int)($_POST['sess_id'] ?? 0);
        $fee_filter = $_POST['fee_filter'] ?? '';
        $class_name = trim($_POST['class_name'] ?? '');
        $section    = trim($_POST['section'] ?? '');
        $cardStatus = (string)($_POST['card_status'] ?? '');
        echo json_encode(IdCardService::loadStudents($conn, $inst_id, $institution, $dept_id, $tech_id, $sess_id, $fee_filter, $class_name, $section, $cardStatus));
        exit;
    }

    if ($_POST['action'] === 'mark_card_status') {
        echo json_encode(IdCardService::markCardStatus($conn, $inst_id, (array)($_POST['student_ids'] ?? []), (string)($_POST['card_status'] ?? ''), $userEmail));
        exit;
    }
}

// Fetch View Data
$data = IdCardService::getIdCardBuilderData($conn, $inst_id, $institution);
$config       = $data['config'];
$departments  = $data['departments'];
$technologies = $data['technologies'];
$sessions     = $data['sessions'];
$classes      = $data['classes'];
$sections     = $data['sections'];
$fee_structs  = $data['fee_structs'];
$main_logo    = $data['main_logo'];
$small_logo   = $data['small_logo'];
$current_logo = $data['current_logo'];
$id_card_css_version = getAssetVersion() . '-' . (file_exists(__DIR__ . '/assets/css/id_card_builder.css') ? filemtime(__DIR__ . '/assets/css/id_card_builder.css') : '1');
$id_card_js_version = getAssetVersion() . '-' . (file_exists(__DIR__ . '/assets/js/id_card_builder.js') ? filemtime(__DIR__ . '/assets/js/id_card_builder.js') : '1');

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Student ID Card Designer | Admin</title>
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
    <link rel="stylesheet" href="assets/css/id_card_builder.css?v=<?php echo htmlspecialchars($id_card_css_version, ENT_QUOTES, 'UTF-8'); ?>">
</head>
<body>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
    <link rel="stylesheet" href="assets/css/id_card_builder.css?v=<?php echo htmlspecialchars($id_card_css_version, ENT_QUOTES, 'UTF-8'); ?>">
<?php endif; ?>

<div class="sa-module-page academic-workspace id-builder-wrap" data-csrf-token="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
    <!-- Top Header Bar Partial -->
    <?php include(__DIR__ . '/views/id_cards/header.php'); ?>

    <div class="id-grid">
        <!-- Left Column: Designer Form Tabs Partial -->
        <?php include(__DIR__ . '/views/id_cards/designer_tabs.php'); ?>

        <!-- Right Column: Live Studio Preview Stage Partial -->
        <?php include(__DIR__ . '/views/id_cards/preview_stage.php'); ?>
    </div>

    <!-- Full-Width Batch Print & Student Roster Panel Partial -->
    <?php include(__DIR__ . '/views/id_cards/batch_print_panel.php'); ?>
</div>

<style nonce="<?= CSP_NONCE ?>" id="idCardPreviewTheme"></style>
<script src="assets/js/id_card_builder.js?v=<?php echo htmlspecialchars($id_card_js_version, ENT_QUOTES, 'UTF-8'); ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; 
ob_end_flush();
?>
