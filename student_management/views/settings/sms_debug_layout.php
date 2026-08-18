<?php
/**
 * ScholarAIMS - SMS Monitoring & Delivery Diagnostics Presentation Layout Shell
 * Extracted View Partial (Step 81)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SMS Delivery Diagnostics - ScholarAIMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/sms_debug.css">
    <?php include __DIR__ . '/../../../includes/favicons.php'; ?>
</head>
<body class="bg-light">

<div class="container-fluid py-4 sms-debug-wrapper">
    <?php
    include __DIR__ . '/sms_debug_header.php';
    include __DIR__ . '/sms_debug_kpi.php';
    include __DIR__ . '/sms_debug_gateway.php';
    include __DIR__ . '/sms_debug_logs.php';
    ?>
</div>

<script src="assets/js/sms_debug.js"></script>
</body>
</html>
