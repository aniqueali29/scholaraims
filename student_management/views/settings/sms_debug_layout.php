<?php
/**
 * ScholarAIMS - SMS Monitoring & Delivery Diagnostics Presentation Layout Shell
 * Extracted View Partial (Step 81)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
$isAjax = !empty($isAjax);
$assetVersion = function_exists('getAssetVersion') ? getAssetVersion() : time();
$scriptNonce = defined('CSP_NONCE') ? CSP_NONCE : '';
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SMS Delivery Diagnostics - ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?= htmlspecialchars((string)$assetVersion, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="assets/css/sms_debug.css?v=<?= htmlspecialchars((string)$assetVersion, ENT_QUOTES, 'UTF-8') ?>">
    <?php include __DIR__ . '/../../../includes/favicons.php'; ?>
</head>
<body class="bg-light">
<?php else: ?>
<link rel="stylesheet" href="assets/css/sms_debug.css?v=<?= htmlspecialchars((string)$assetVersion, ENT_QUOTES, 'UTF-8') ?>">
<?php endif; ?>

<div class="container-fluid py-4 sms-debug-wrapper">
    <?php
    include __DIR__ . '/sms_debug_header.php';
    include __DIR__ . '/sms_debug_kpi.php';
    include __DIR__ . '/sms_debug_gateway.php';
    include __DIR__ . '/sms_debug_logs.php';
    ?>
</div>

<script src="assets/js/sms_debug.js?v=<?= htmlspecialchars((string)$assetVersion, ENT_QUOTES, 'UTF-8') ?>" nonce="<?= htmlspecialchars($scriptNonce, ENT_QUOTES, 'UTF-8') ?>"></script>
<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
