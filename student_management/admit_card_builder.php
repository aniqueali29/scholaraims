<?php
/**
 * ScholarAIMS - Examination Admit Card Designer Controller
 * Part of ScholarAIMS ERP Architectural Modularization (optimized.md)
 * Deconstructed from monolithic script into Service-Layer Architecture.
 */

ob_start();

require_once('../connection/db_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/app_context.php');
require_once('../includes/security.php');
require_once('../includes/AdmitCardService.php');
require_once('../includes/phpqrcode.php');

$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

function admitCardBuilderDeny(string $message = 'Access denied.', int $statusCode = 403): void {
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

if (empty($_SESSION['user_id']) || (($_SESSION['role'] ?? '') === 'student')) {
    admitCardBuilderDeny('Please sign in with a staff account.', 401);
}

$institution = requireInstitutionApproval($conn);
if (!isModuleEnabled('admit_card_builder', $institution)) {
    header('Location: index.php');
    exit;
}
$inst_id = (int)$institution['id'];
$userEmail = $_SESSION['email'] ?? 'Unknown Admin';

if (!checkPermission('admit_card_builder')) {
    admitCardBuilderDeny('You do not have permission to manage admit card settings.');
}

// Fetch Initial Data
$data        = AdmitCardService::getAdmitCardBuilderData($conn, $inst_id, $institution);
$config      = $data['config'];
$instName    = $data['instName'];
$instAddress = $data['instAddress'];
$instPhone   = $data['instPhone'];
$instLogo    = $data['instLogo'];
$mainLogo    = $data['mainLogo'];
$smallLogo   = $data['smallLogo'];

// Generate Live Preview QR Code
if (!function_exists('admitCardQrBase64')) {
    function admitCardQrBase64(string $data): string {
        if (empty($data)) return '';
        ob_start();
        QRcode::png($data, null, QR_ECLEVEL_L, 4, 1);
        $imageData = ob_get_clean();
        if (!$imageData) return '';
        return 'data:image/png;base64,' . base64_encode($imageData);
    }
}
$sampleVerifyUrl = rtrim(getAppBaseUrl(), '/') . '/registration-portal/track/SA-2026-9901';
$sampleQrBase64 = admitCardQrBase64($sampleVerifyUrl);

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($isAjax) {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json');
    }

    $csrfToken = $_POST['csrf_token'] ?? '';
    if (empty($csrfToken) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrfToken)) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token.']);
        exit;
    }

    if (isset($_POST['reset_to_default'])) {
        echo json_encode(AdmitCardService::resetToDefault($conn, $inst_id, (int)$config['id'], $userEmail));
        exit;
    }

    if (isset($_POST['save_config'])) {
        echo json_encode(AdmitCardService::saveConfig($conn, $inst_id, $_POST, (int)$config['id'], $userEmail));
        exit;
    }
}

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admit Card Designer | Admin</title>
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
    <link rel="stylesheet" href="assets/css/admit_card_builder.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
    <link rel="stylesheet" href="assets/css/admit_card_builder.css?v=<?php echo getAssetVersion(); ?>">
<?php endif; ?>

<div data-csrf-token="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
    <!-- Top Header Bar Partial -->
    <?php include(__DIR__ . '/views/admit_cards/header.php'); ?>

    <!-- Main 2-Column Grid -->
    <div class="admit-designer-grid">
        <!-- Left Column: Controls Studio Tabs Partial -->
        <?php include(__DIR__ . '/views/admit_cards/designer_tabs.php'); ?>

        <!-- Right Column: Live Admit Card Canvas Preview Partial -->
        <?php include(__DIR__ . '/views/admit_cards/preview_stage.php'); ?>
    </div>
</div>

<script src="assets/js/admit_card_builder.js?v=<?php echo getAssetVersion(); ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; 
ob_end_flush();
?>
