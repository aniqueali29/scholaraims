<?php
/**
 * ScholarAIMS - SMS Monitoring & Delivery Diagnostics Presentation Layout Shell
 * Modernized Diagnostics Workspace
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
$isAjax = !empty($isAjax);
$assetVersion = function_exists('getAssetVersion') ? getAssetVersion() : time();
$scriptNonce = defined('CSP_NONCE') ? CSP_NONCE : '';
$assetBase = (function_exists('getAppBaseUrl') ? getAppBaseUrl() : '../') . 'student_management/';
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SMS Delivery Diagnostics - ScholarAIMS</title>
    <link href="<?= htmlspecialchars($assetBase, ENT_QUOTES, 'UTF-8') ?>assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= htmlspecialchars($assetBase, ENT_QUOTES, 'UTF-8') ?>assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="<?= htmlspecialchars($assetBase, ENT_QUOTES, 'UTF-8') ?>assets/css/student_owner_portal.css?v=<?= htmlspecialchars((string)$assetVersion, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($assetBase, ENT_QUOTES, 'UTF-8') ?>assets/css/app_shell.css?v=<?= htmlspecialchars((string)$assetVersion, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($assetBase, ENT_QUOTES, 'UTF-8') ?>assets/css/email_center.css?v=<?= htmlspecialchars((string)$assetVersion, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($assetBase, ENT_QUOTES, 'UTF-8') ?>assets/css/sms_debug.css?v=<?= htmlspecialchars((string)$assetVersion, ENT_QUOTES, 'UTF-8') ?>">
<link rel="stylesheet" href="<?= htmlspecialchars($assetBase, ENT_QUOTES, 'UTF-8') ?>assets/css/communication_pages.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/communication_pages.css') ?>">
    <?php include __DIR__ . '/../../../includes/favicons.php'; ?>
</head>
<body class="bg-light">
    <?php include(__DIR__ . '/../../../includes/layout/nav.php'); ?>
<?php else: ?>
    <link rel="stylesheet" href="<?= htmlspecialchars($assetBase, ENT_QUOTES, 'UTF-8') ?>assets/css/email_center.css?v=<?= htmlspecialchars((string)$assetVersion, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($assetBase, ENT_QUOTES, 'UTF-8') ?>assets/css/sms_debug.css?v=<?= htmlspecialchars((string)$assetVersion, ENT_QUOTES, 'UTF-8') ?>">
<link rel="stylesheet" href="<?= htmlspecialchars($assetBase, ENT_QUOTES, 'UTF-8') ?>assets/css/communication_pages.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/communication_pages.css') ?>">
<?php endif; ?>

<div class="sa-module-page comm-page email-center sms-debug-wrapper" data-csrf-token="<?= htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8') ?>" data-page="<?= (int)($page ?? 1) ?>" data-per-page="<?= (int)($per_page ?? 10) ?>">
    <?php
    include __DIR__ . '/sms_debug_header.php';
    include __DIR__ . '/sms_debug_kpi.php';
    include __DIR__ . '/sms_debug_logs.php';
    ?>
</div>

<script src="<?= htmlspecialchars($assetBase, ENT_QUOTES, 'UTF-8') ?>assets/js/sms_debug.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/sms_debug.js') ?>" nonce="<?= htmlspecialchars($scriptNonce, ENT_QUOTES, 'UTF-8') ?>"></script>
<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
