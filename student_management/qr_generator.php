<?php
/**
 * ScholarAIMS - Bulk QR & Barcode Generator Controller
 * Part of ScholarAIMS ERP Architectural Modularization (optimized.md)
 * Deconstructed from monolithic script into Service-Layer Architecture.
 */

ob_start();

require_once('../includes/session_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/app_context.php');
require_once('../includes/security.php');
require_once('../connection/db_config.php');
require_once('../includes/QrService.php');

$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

if (!isset($_SESSION['user_id'])) {
    if ($isAjax) {
        http_response_code(401);
        exit(json_encode(['success' => false, 'message' => 'Unauthorized']));
    }
    header("Location: " . getLoginUrl());
    exit;
}

$institution = requireInstitutionApproval($conn, 'institution_register.php');
if (!isModuleEnabled('qr_generator', $institution)) {
    echo "<script>if(typeof showToast === 'function') showToast('Module Disabled: Bulk QR Generator is currently inactive.', 'warning'); window.location.href='index.php';</script>";
    exit;
}
if (!checkPermission('qr_generator') && !checkPermission('id_card_builder')) {
    http_response_code(403);
    die("Access denied.");
}
$institution_id = (int)$institution['id'];

// AJAX Handler for counting / fetching students
if (isset($_REQUEST['action'])) {
    if ($_REQUEST['action'] === 'count_db_students') {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json');
        echo json_encode(QrService::countStudents($conn, $institution_id, $_POST));
        exit;
    }
    if ($_REQUEST['action'] === 'fetch_db_students') {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json');
        echo json_encode(QrService::fetchStudents($conn, $institution_id, $_POST));
        exit;
    }
}

// Fetch Dropdown View Data
$data          = QrService::getQrGeneratorData($conn, $institution_id, $institution);
$departments   = $data['departments'];
$technologies  = $data['technologies'];
$sessions      = $data['sessions'];
$classes       = $data['classes'];
$sections      = $data['sections'];
$active_sess   = $data['active_sess'];
$initial_count = QrService::countStudents($conn, $institution_id, ['session_id' => $active_sess])['count'] ?? 0;

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Bulk QR & Sticker Studio | Admin</title>
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
    <link rel="stylesheet" href="assets/css/qr_generator.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
    <link rel="stylesheet" href="assets/css/qr_generator.css?v=<?php echo getAssetVersion(); ?>">
<?php endif; ?>

<div class="sa-module-page qr-studio-wrap" data-csrf-token="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
    <!-- Top Header Bar Partial -->
    <?php include(__DIR__ . '/views/tools/qr_generator/header.php'); ?>

    <!-- Main Studio Grid -->
    <div class="qr-studio-grid">
        <!-- Left Column: Generator Controls & Filters Partial -->
        <?php include(__DIR__ . '/views/tools/qr_generator/generator_controls.php'); ?>

        <!-- Right Column: Live A4 Sheet Canvas Preview Partial -->
        <?php include(__DIR__ . '/views/tools/qr_generator/preview_grid.php'); ?>
    </div>
</div>

<script src="assets/js/qr_generator.js?v=<?php echo getAssetVersion(); ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; 
ob_end_flush();
?>
