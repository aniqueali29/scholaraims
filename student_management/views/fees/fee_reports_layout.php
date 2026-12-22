<?php
/**
 * ScholarAIMS - Dedicated Fee Report Presentation Shell
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
$feeReportsCssFile = __DIR__ . '/../../assets/css/fee_reports.css';
$feeReportsJsFile = __DIR__ . '/../../assets/js/fee_reports.js';
$feeReportsCssVersion = getAssetVersion() . '_' . (file_exists($feeReportsCssFile) ? filemtime($feeReportsCssFile) : '1');
$feeReportsJsVersion = getAssetVersion() . '_' . (file_exists($feeReportsJsFile) ? filemtime($feeReportsJsFile) : '1');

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
    <link rel="stylesheet" href="assets/css/fee_reports.css?v=<?php echo $feeReportsCssVersion; ?>">
</head>
<body class="bg-light">
<?php else: ?>
<link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
<link rel="stylesheet" href="assets/css/fee_reports.css?v=<?php echo $feeReportsCssVersion; ?>">
<?php endif; ?>

<link rel="stylesheet" href="assets/css/finance_workspace.css?v=<?= filemtime(__DIR__ . '/../../assets/css/finance_workspace.css') ?>">
<div class="sa-module-page finance-workspace fee-reports-page-wrap" data-tour="reports-container" data-active-report="<?= htmlspecialchars($active_report) ?>">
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
        <a href="<?= getAppBaseUrl() ?>fee-reports/student-fee-position<?= htmlspecialchars($navQuerySuffix, ENT_QUOTES, 'UTF-8') ?>" data-module="fee_reports.php?report=student-fee-position<?= htmlspecialchars($navAmpSuffix, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-sm <?= $active_report === 'student-fee-position' ? 'btn-primary active text-white' : 'btn-outline-secondary' ?> rounded-pill font-size-12 fw-semibold px-3 py-1.5 d-inline-flex align-items-center gap-1.5">
            <i class="fas fa-user-check"></i><span>Student Fee Position</span>
        </a>
        <a href="<?= getAppBaseUrl() ?>fee-reports/technology-summary<?= htmlspecialchars($navQuerySuffix, ENT_QUOTES, 'UTF-8') ?>" data-module="fee_reports.php?report=technology-summary<?= htmlspecialchars($navAmpSuffix, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-sm <?= $active_report === 'technology-summary' ? 'btn-primary active text-white' : 'btn-outline-secondary' ?> rounded-pill font-size-12 fw-semibold px-3 py-1.5 d-inline-flex align-items-center gap-1.5">
            <i class="fas fa-chart-column"></i><span>Technology Summary</span>
        </a>
        <a href="<?= getAppBaseUrl() ?>fee-reports/payments<?= htmlspecialchars($navQuerySuffix, ENT_QUOTES, 'UTF-8') ?>" data-module="fee_reports.php?report=payments<?= htmlspecialchars($navAmpSuffix, ENT_QUOTES, 'UTF-8') ?>" id="tab-collections-btn" class="btn btn-sm <?= $active_report === 'payments' ? 'btn-primary active text-white' : 'btn-outline-secondary' ?> rounded-pill font-size-12 fw-semibold px-3 py-1.5 d-inline-flex align-items-center gap-1.5" data-tour="reports-tab-collections">
            <i class="fas fa-receipt"></i><span>Collections</span>
        </a>
        <a href="<?= getAppBaseUrl() ?>fee-reports/challan-register<?= htmlspecialchars($navQuerySuffix, ENT_QUOTES, 'UTF-8') ?>" data-module="fee_reports.php?report=challan-register<?= htmlspecialchars($navAmpSuffix, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-sm <?= $active_report === 'challan-register' ? 'btn-primary active text-white' : 'btn-outline-secondary' ?> rounded-pill font-size-12 fw-semibold px-3 py-1.5 d-inline-flex align-items-center gap-1.5">
            <i class="fas fa-file-invoice"></i><span>Invoice Register</span>
        </a>
        <a href="<?= getAppBaseUrl() ?>fee-reports/defaulters<?= htmlspecialchars($navQuerySuffix, ENT_QUOTES, 'UTF-8') ?>" data-module="fee_reports.php?report=defaulters<?= htmlspecialchars($navAmpSuffix, ENT_QUOTES, 'UTF-8') ?>" id="tab-defaulters-btn" class="btn btn-sm <?= $active_report === 'defaulters' ? 'btn-primary active text-white' : 'btn-outline-secondary' ?> rounded-pill font-size-12 fw-semibold px-3 py-1.5 d-inline-flex align-items-center gap-1.5" data-tour="reports-tab-defaulters">
            <i class="fas fa-user-clock"></i><span>Outstanding &amp; Overdue</span>
        </a>
        <a href="<?= getAppBaseUrl() ?>fee-reports/fee-heads<?= htmlspecialchars($navQuerySuffix, ENT_QUOTES, 'UTF-8') ?>" data-module="fee_reports.php?report=fee-heads<?= htmlspecialchars($navAmpSuffix, ENT_QUOTES, 'UTF-8') ?>" id="tab-fee-heads-btn" class="btn btn-sm <?= $active_report === 'fee-heads' ? 'btn-primary active text-white' : 'btn-outline-secondary' ?> rounded-pill font-size-12 fw-semibold px-3 py-1.5 d-inline-flex align-items-center gap-1.5" data-tour="reports-tab-fee-heads">
            <i class="fas fa-layer-group"></i><span>Fee Analysis</span>
        </a>
        <a href="<?= getAppBaseUrl() ?>fee-reports/student-ledger<?= htmlspecialchars($navQuerySuffix, ENT_QUOTES, 'UTF-8') ?>" data-module="fee_reports.php?report=student-ledger<?= htmlspecialchars($navAmpSuffix, ENT_QUOTES, 'UTF-8') ?>" id="tab-ledger-btn" class="btn btn-sm <?= $active_report === 'student-ledger' ? 'btn-primary active text-white' : 'btn-outline-secondary' ?> rounded-pill font-size-12 fw-semibold px-3 py-1.5 d-inline-flex align-items-center gap-1.5" data-tour="reports-tab-ledger">
            <i class="fas fa-book-open"></i><span>Fee Audit &amp; Aging</span>
        </a>
    </div>

    <?php
    echo '<div id="fee-reports-dynamic-content">';

    $reportViews = [
        'daily-cash'           => ['tab-daily-cash', 'daily_cash_tab.php'],
        'payments'             => ['tab-collections', 'payments_table.php'],
        'student-fee-position' => ['tab-student-fee-position', 'student_fee_position_tab.php'],
        'technology-summary'   => ['tab-technology-summary', 'technology_collection_summary_tab.php'],
        'challan-register'     => ['tab-challans', 'challan_register_tab.php'],
        'defaulters'           => ['tab-defaulters', 'defaulters_table.php'],
        'installment-balances' => ['tab-installments', 'installment_balance_tab.php'],
        'fee-heads'            => ['tab-fee-heads', 'fee_heads_tab.php'],
        'concessions'          => ['tab-concessions', 'concession_tab.php'],
        'student-ledger'       => ['tab-ledger', 'ledger_tab.php'],
        'admit-card-clearance' => ['tab-clearance', 'admit_card_clearance_tab.php'],
    ];

    [$viewId, $viewFile] = $reportViews[$active_report] ?? $reportViews['student-fee-position'];
    ?>
    <section class="fee-report-single-view" id="<?= htmlspecialchars($viewId) ?>" aria-label="<?= htmlspecialchars($report_meta['title'] ?? 'Fee report') ?>">
        <?php if ($active_report === 'student-fee-position' && !empty($student_position_deferred)):
            $lazyParams = $_GET;
            unset($lazyParams['action']);
            $lazyParams['report'] = 'student-fee-position';
            $lazyParams['ajax'] = 1;
            $lazyParams['student_position_content'] = 1;
            $lazyUrl = getAppBaseUrl() . 'student_management/fee_reports.php?' . http_build_query($lazyParams);
        ?>
            <div id="studentFeePositionLazyRoot" data-url="<?= htmlspecialchars($lazyUrl, ENT_QUOTES, 'UTF-8') ?>" aria-live="polite">
                <div class="fee-position-loading-shell">
                    <div class="fee-position-loading-heading"><span></span><span></span></div>
                    <div class="fee-position-loading-summary"><?php for ($i = 0; $i < 6; $i++): ?><span></span><?php endfor; ?></div>
                    <div class="fee-position-loading-table"><?php for ($i = 0; $i < 7; $i++): ?><span></span><?php endfor; ?></div>
                    <div class="text-center text-muted small mt-3">Loading the fee register…</div>
                </div>
            </div>
        <?php else: ?>
            <?php include __DIR__ . '/../fee_reports/' . $viewFile; ?>
        <?php endif; ?>
    </section>
    <?php
    echo '</div>';
    ?>
</div>

<script nonce="<?php echo CSP_NONCE; ?>" src="assets/js/fee_reports.js?v=<?php echo $feeReportsJsVersion; ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
