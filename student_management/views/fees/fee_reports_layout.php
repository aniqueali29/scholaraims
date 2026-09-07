<?php
/**
 * ScholarAIMS - Fee Reports & Payment Analytics Presentation Layout Shell
 * Extracted View Partial (Step 80)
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
    <title>Fee Payment Reports - ScholarAIMS</title>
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

<div class="sa-module-page fee-reports-page-wrap" data-tour="reports-container">
    <?php
    include __DIR__ . '/../fee_reports/header.php';
    include __DIR__ . '/../fee_reports/filter_form.php';
    echo '<div id="fee-reports-dynamic-content">';
    include __DIR__ . '/../fee_reports/stat_cards.php';
    include __DIR__ . '/../fee_reports/breakdowns.php';
    ?>

    <!-- Report View Tabs: Collections vs Defaulters vs Rollup -->
    <div class="fee-reports-tabs-wrap mb-3">
        <ul class="nav nav-pills fee-reports-nav-pills" id="feeReportViewTabs" role="tablist" data-tour="reports-tabs">
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= ($active_tab ?? 'collections') === 'collections' ? 'active' : '' ?> fee-report-tab-btn" id="tab-collections-btn" data-bs-toggle="pill" data-bs-target="#tab-collections" type="button" role="tab" aria-controls="tab-collections" aria-selected="<?= ($active_tab ?? 'collections') === 'collections' ? 'true' : 'false' ?>" data-tour="reports-tab-collections">
                    <i class="fas fa-receipt me-2 text-primary"></i>Fee Collections <span class="badge bg-primary rounded-pill ms-1"><?php echo count($payments ?? []); ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= ($active_tab ?? '') === 'defaulters' ? 'active' : '' ?> fee-report-tab-btn" id="tab-defaulters-btn" data-bs-toggle="pill" data-bs-target="#tab-defaulters" type="button" role="tab" aria-controls="tab-defaulters" aria-selected="<?= ($active_tab ?? '') === 'defaulters' ? 'true' : 'false' ?>" data-tour="reports-tab-defaulters">
                    <i class="fas fa-user-clock me-2 text-danger"></i>Outstanding & Defaulters <span class="badge bg-danger rounded-pill ms-1"><?php echo count($defaulters ?? []); ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= ($active_tab ?? '') === 'reconciliation' ? 'active' : '' ?> fee-report-tab-btn" id="tab-reconciliation-btn" data-bs-toggle="pill" data-bs-target="#tab-reconciliation" type="button" role="tab" aria-controls="tab-reconciliation" aria-selected="<?= ($active_tab ?? '') === 'reconciliation' ? 'true' : 'false' ?>" data-tour="reports-tab-reconciliation">
                    <i class="fas fa-university me-2 text-info"></i>Bank Reconciliation <span class="badge bg-info rounded-pill ms-1"><?php echo count($bank_reconciliation['rows'] ?? []); ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= ($active_tab ?? '') === 'fee-heads' ? 'active' : '' ?> fee-report-tab-btn" id="tab-fee-heads-btn" data-bs-toggle="pill" data-bs-target="#tab-fee-heads" type="button" role="tab" aria-controls="tab-fee-heads" aria-selected="<?= ($active_tab ?? '') === 'fee-heads' ? 'true' : 'false' ?>" data-tour="reports-tab-fee-heads">
                    <i class="fas fa-layer-group me-2 text-warning"></i>Other Fees / Fee Heads <span class="badge bg-warning text-dark rounded-pill ms-1"><?php echo count($invoice_titles ?? []); ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= ($active_tab ?? '') === 'ledger' ? 'active' : '' ?> fee-report-tab-btn" id="tab-ledger-btn" data-bs-toggle="pill" data-bs-target="#tab-ledger" type="button" role="tab" aria-controls="tab-ledger" aria-selected="<?= ($active_tab ?? '') === 'ledger' ? 'true' : 'false' ?>" data-tour="reports-tab-ledger">
                    <i class="fas fa-book-open me-2 text-success"></i>General Ledger & Daybook <span class="badge bg-success rounded-pill ms-1"><?php echo (int)($ledger_analytics['voucher_summary']['total_vouchers'] ?? 0); ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= ($active_tab ?? '') === 'rollup' ? 'active' : '' ?> fee-report-tab-btn" id="tab-rollup-btn" data-bs-toggle="pill" data-bs-target="#tab-rollup" type="button" role="tab" aria-controls="tab-rollup" aria-selected="<?= ($active_tab ?? '') === 'rollup' ? 'true' : 'false' ?>" data-tour="reports-tab-rollup">
                    <?php
                    $rollupRawStatus = $finance_overview['reconciliation']['status'] ?? 'HEALTHY';
                    $rollupDisplayStatus = match ($rollupRawStatus) {
                        'HEALTHY' => 'Balanced',
                        'ACTION_REQUIRED' => 'Needs Review',
                        'WARNING' => 'Review',
                        default => $rollupRawStatus,
                    };
                    ?>
                    <i class="fas fa-chart-pie me-2 text-info"></i>Finance Rollup &amp; Overview <span class="badge bg-dark rounded-pill ms-1"><?php echo htmlspecialchars($rollupDisplayStatus); ?></span>
                </button>
            </li>
        </ul>
    </div>

    <!-- Tab Content -->
    <div class="tab-content" id="feeReportTabContent">
        <div class="tab-pane fade <?= ($active_tab ?? 'collections') === 'collections' ? 'show active' : '' ?>" id="tab-collections" role="tabpanel" aria-labelledby="tab-collections-btn">
            <?php include __DIR__ . '/../fee_reports/payments_table.php'; ?>
        </div>
        <div class="tab-pane fade <?= ($active_tab ?? '') === 'defaulters' ? 'show active' : '' ?>" id="tab-defaulters" role="tabpanel" aria-labelledby="tab-defaulters-btn">
            <?php include __DIR__ . '/../fee_reports/defaulters_table.php'; ?>
        </div>
        <div class="tab-pane fade <?= ($active_tab ?? '') === 'reconciliation' ? 'show active' : '' ?>" id="tab-reconciliation" role="tabpanel" aria-labelledby="tab-reconciliation-btn">
            <?php include __DIR__ . '/../fee_reports/reconciliation_tab.php'; ?>
        </div>
        <div class="tab-pane fade <?= ($active_tab ?? '') === 'fee-heads' ? 'show active' : '' ?>" id="tab-fee-heads" role="tabpanel" aria-labelledby="tab-fee-heads-btn">
            <?php include __DIR__ . '/../fee_reports/fee_heads_tab.php'; ?>
        </div>
        <div class="tab-pane fade <?= ($active_tab ?? '') === 'ledger' ? 'show active' : '' ?>" id="tab-ledger" role="tabpanel" aria-labelledby="tab-ledger-btn">
            <?php include __DIR__ . '/../fee_reports/ledger_tab.php'; ?>
        </div>
        <div class="tab-pane fade <?= ($active_tab ?? '') === 'rollup' ? 'show active' : '' ?>" id="tab-rollup" role="tabpanel" aria-labelledby="tab-rollup-btn">
            <?php include __DIR__ . '/../fee_reports/rollup_tab.php'; ?>
        </div>
    </div>
    <?php echo '</div>'; ?>
</div>

<script nonce="<?php echo CSP_NONCE; ?>" src="assets/js/fee_reports.js?v=<?php echo getAssetVersion(); ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
