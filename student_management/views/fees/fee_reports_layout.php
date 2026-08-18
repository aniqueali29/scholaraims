<?php
/**
 * ScholarAIMS - Fee Reports & Payment Analytics Presentation Layout Shell
 * Extracted View Partial (Step 80)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

if ($isAjax) {
    ob_end_clean();
    include __DIR__ . '/../fee_reports/stat_cards.php';
    include __DIR__ . '/../fee_reports/payments_table.php';
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fee Payment Reports - ScholarAIMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="../student_management/assets/css/fee_reports.css">
</head>
<body class="bg-light">

<div class="fee-reports-page-wrap">
    <?php
    include __DIR__ . '/../fee_reports/header.php';
    include __DIR__ . '/../fee_reports/filter_form.php';
    echo '<div id="fee-reports-dynamic-content">';
    include __DIR__ . '/../fee_reports/stat_cards.php';
    include __DIR__ . '/../fee_reports/payments_table.php';
    echo '</div>';
    ?>
</div>

<script src="../student_management/assets/js/fee_reports.js"></script>
</body>
</html>
