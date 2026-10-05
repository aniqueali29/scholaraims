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
    ?>

    <?php
    $navQueryParams = [];
    if (!empty($_GET['filter'])) {
        $navQueryParams['filter'] = $_GET['filter'];
    }
    if (!empty($_GET['start_date'])) {
        $navQueryParams['start_date'] = $_GET['start_date'];
    }
    if (!empty($_GET['end_date'])) {
        $navQueryParams['end_date'] = $_GET['end_date'];
    }
    if (!empty($selected_session_val) && $selected_session_val !== 'all') {
        $navQueryParams['session_id'] = $selected_session_val;
    }
    $navQuerySuffix = !empty($navQueryParams) ? ('?' . http_build_query($navQueryParams)) : '';
    $navAmpSuffix = !empty($navQueryParams) ? ('&' . http_build_query($navQueryParams)) : '';
    ?>

    <div class="fee-reports-quick-nav mb-3 d-flex flex-wrap gap-2 align-items-center" data-tour="reports-tabs" id="feeReportViewTabs">
        <a href="<?= getAppBaseUrl() ?>fee-reports/payments<?= htmlspecialchars($navQuerySuffix, ENT_QUOTES, 'UTF-8') ?>" data-module="fee_reports.php?report=payments<?= htmlspecialchars($navAmpSuffix, ENT_QUOTES, 'UTF-8') ?>" id="tab-collections-btn" class="btn btn-sm <?= in_array($active_report, ['payments', 'overview'], true) ? 'btn-primary active text-white' : 'btn-outline-secondary' ?> rounded-pill font-size-12 fw-semibold px-3 py-1.5 d-inline-flex align-items-center gap-1.5" data-tour="reports-tab-collections">
            <i class="fas fa-receipt"></i><span>Collections</span>
        </a>
        <a href="<?= getAppBaseUrl() ?>fee-reports/defaulters<?= htmlspecialchars($navQuerySuffix, ENT_QUOTES, 'UTF-8') ?>" data-module="fee_reports.php?report=defaulters<?= htmlspecialchars($navAmpSuffix, ENT_QUOTES, 'UTF-8') ?>" id="tab-defaulters-btn" class="btn btn-sm <?= $active_report === 'defaulters' ? 'btn-primary active text-white' : 'btn-outline-secondary' ?> rounded-pill font-size-12 fw-semibold px-3 py-1.5 d-inline-flex align-items-center gap-1.5" data-tour="reports-tab-defaulters">
            <i class="fas fa-user-clock"></i><span>Defaulters</span>
        </a>
        <a href="<?= getAppBaseUrl() ?>fee-reports/fee-heads<?= htmlspecialchars($navQuerySuffix, ENT_QUOTES, 'UTF-8') ?>" data-module="fee_reports.php?report=fee-heads<?= htmlspecialchars($navAmpSuffix, ENT_QUOTES, 'UTF-8') ?>" id="tab-fee-heads-btn" class="btn btn-sm <?= $active_report === 'fee-heads' ? 'btn-primary active text-white' : 'btn-outline-secondary' ?> rounded-pill font-size-12 fw-semibold px-3 py-1.5 d-inline-flex align-items-center gap-1.5" data-tour="reports-tab-fee-heads">
            <i class="fas fa-layer-group"></i><span>Fee Heads</span>
        </a>
        <a href="<?= getAppBaseUrl() ?>fee-reports/reconciliation<?= htmlspecialchars($navQuerySuffix, ENT_QUOTES, 'UTF-8') ?>" data-module="fee_reports.php?report=reconciliation<?= htmlspecialchars($navAmpSuffix, ENT_QUOTES, 'UTF-8') ?>" id="tab-reconciliation-btn" class="btn btn-sm <?= $active_report === 'reconciliation' ? 'btn-primary active text-white' : 'btn-outline-secondary' ?> rounded-pill font-size-12 fw-semibold px-3 py-1.5 d-inline-flex align-items-center gap-1.5" data-tour="reports-tab-reconciliation">
            <i class="fas fa-university"></i><span>Bank Reconciliation</span>
        </a>
        <a href="<?= getAppBaseUrl() ?>fee-reports/student-ledger<?= htmlspecialchars($navQuerySuffix, ENT_QUOTES, 'UTF-8') ?>" data-module="fee_reports.php?report=student-ledger<?= htmlspecialchars($navAmpSuffix, ENT_QUOTES, 'UTF-8') ?>" id="tab-ledger-btn" class="btn btn-sm <?= $active_report === 'student-ledger' ? 'btn-primary active text-white' : 'btn-outline-secondary' ?> rounded-pill font-size-12 fw-semibold px-3 py-1.5 d-inline-flex align-items-center gap-1.5" data-tour="reports-tab-ledger">
            <i class="fas fa-book-open"></i><span>General Ledger &amp; Daybook</span>
        </a>
    </div>

    <?php
    $usesPeriodFilter = ($active_report === 'overview');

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
    <?php
    if ($active_report === 'overview') {
        include __DIR__ . '/../fee_reports/payments_table.php';
    }
    echo '</div>';
    ?>
</div>

<script nonce="<?php echo CSP_NONCE; ?>" src="assets/js/fee_reports.js?v=<?php echo getAssetVersion(); ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
