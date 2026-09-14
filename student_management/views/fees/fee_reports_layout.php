<?php
/**
 * ScholarAIMS - Dedicated Fee Report Presentation Shell
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($report_meta['title'] ?? 'Fee Reports') ?> - ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
    <link rel="stylesheet" href="assets/css/fee_reports.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body class="bg-light">
<?php else: ?>
<link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
<link rel="stylesheet" href="assets/css/fee_reports.css?v=<?php echo getAssetVersion(); ?>">
<?php endif; ?>

<div class="sa-module-page fee-reports-page-wrap" data-tour="reports-container" data-active-report="<?= htmlspecialchars($active_report) ?>">
    <?php
    include __DIR__ . '/../fee_reports/header.php';

    $usesPeriodFilter = in_array($active_report, [
        'overview',
        'payments',
        'defaulters',
        'fee-heads',
        'student-ledger',
        'reconciliation',
    ], true);

    if ($usesPeriodFilter) {
        include __DIR__ . '/../fee_reports/filter_form.php';
    }

    echo '<div id="fee-reports-dynamic-content">';

    if ($active_report === 'overview') {
        include __DIR__ . '/../fee_reports/stat_cards.php';
        include __DIR__ . '/../fee_reports/breakdowns.php';
    }

    $reportViews = [
        'overview'             => ['tab-rollup', 'rollup_tab.php'],
        'daily-cash'           => ['tab-daily-cash', 'daily_cash_tab.php'],
        'payments'             => ['tab-collections', 'payments_table.php'],
        'challan-register'     => ['tab-challans', 'challan_register_tab.php'],
        'defaulters'           => ['tab-defaulters', 'defaulters_table.php'],
        'installment-balances' => ['tab-installments', 'installment_balance_tab.php'],
        'fee-heads'            => ['tab-fee-heads', 'fee_heads_tab.php'],
        'other-fees'           => ['tab-other-fees', 'other_fee_register_tab.php'],
        'concessions'          => ['tab-concessions', 'concession_tab.php'],
        'student-ledger'       => ['tab-ledger', 'ledger_tab.php'],
        'admit-card-clearance' => ['tab-clearance', 'admit_card_clearance_tab.php'],
        'reconciliation'       => ['tab-reconciliation', 'reconciliation_tab.php'],
    ];

    [$viewId, $viewFile] = $reportViews[$active_report] ?? $reportViews['overview'];
    ?>
    <section class="fee-report-single-view" id="<?= htmlspecialchars($viewId) ?>" aria-label="<?= htmlspecialchars($report_meta['title'] ?? 'Fee report') ?>">
        <?php include __DIR__ . '/../fee_reports/' . $viewFile; ?>
    </section>
    <?php echo '</div>'; ?>
</div>

<script nonce="<?php echo CSP_NONCE; ?>" src="assets/js/fee_reports.js?v=<?php echo getAssetVersion(); ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
