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
                <?php $dailyCashLoaded = !empty($daily_cash_report); ?>
                <?php if ($dailyCashLoaded): ?>
                    <button class="nav-link <?= ($active_tab ?? '') === 'daily_cash' ? 'active' : '' ?> fee-report-tab-btn" id="tab-daily-cash-btn" data-loaded="true" data-bs-toggle="pill" data-bs-target="#tab-daily-cash" type="button" role="tab" aria-controls="tab-daily-cash" aria-selected="<?= ($active_tab ?? '') === 'daily_cash' ? 'true' : 'false' ?>" data-tour="reports-tab-daily-cash">
                        <i class="fas fa-cash-register me-2 text-success"></i>Daily Collection Register <span class="badge bg-success rounded-pill ms-1"><?= (int)($daily_cash_report['transaction_count'] ?? 0) ?></span>
                    </button>
                <?php else: ?>
                    <a href="fee_reports.php?tab=daily_cash" class="nav-link <?= ($active_tab ?? '') === 'daily_cash' ? 'active' : '' ?> fee-report-tab-btn" id="tab-daily-cash-btn" data-loaded="false" role="tab" aria-controls="tab-daily-cash" aria-selected="false" data-tour="reports-tab-daily-cash">
                        <i class="fas fa-cash-register me-2 text-success"></i>Daily Collection Register
                    </a>
                <?php endif; ?>
            </li>
            <li class="nav-item" role="presentation">
                <?php $challanRegisterLoaded = !empty($challan_register); ?>
                <?php if ($challanRegisterLoaded): ?>
                    <button class="nav-link <?= ($active_tab ?? '') === 'challans' ? 'active' : '' ?> fee-report-tab-btn" id="tab-challans-btn" data-loaded="true" data-bs-toggle="pill" data-bs-target="#tab-challans" type="button" role="tab" aria-controls="tab-challans" aria-selected="<?= ($active_tab ?? '') === 'challans' ? 'true' : 'false' ?>">
                        <i class="fas fa-file-invoice-dollar me-2 text-primary"></i>Challan Register <span class="badge bg-primary rounded-pill ms-1"><?= (int)($challan_register['total_challans'] ?? 0) ?></span>
                    </button>
                <?php else: ?>
                    <a href="fee_reports.php?tab=challans" class="nav-link fee-report-tab-btn" id="tab-challans-btn" data-loaded="false" role="tab" aria-controls="tab-challans" aria-selected="false">
                        <i class="fas fa-file-invoice-dollar me-2 text-primary"></i>Challan Register
                    </a>
                <?php endif; ?>
            </li>
            <li class="nav-item" role="presentation">
                <?php $installmentBalancesLoaded = !empty($installment_balance_report); ?>
                <?php if ($installmentBalancesLoaded): ?>
                    <button class="nav-link <?= ($active_tab ?? '') === 'installments' ? 'active' : '' ?> fee-report-tab-btn" id="tab-installments-btn" data-loaded="true" data-bs-toggle="pill" data-bs-target="#tab-installments" type="button" role="tab" aria-controls="tab-installments" aria-selected="<?= ($active_tab ?? '') === 'installments' ? 'true' : 'false' ?>">
                        <i class="fas fa-list-ol me-2 text-info"></i>Installment Balances <span class="badge bg-info text-dark rounded-pill ms-1"><?= (int)($installment_balance_report['total_installments'] ?? 0) ?></span>
                    </button>
                <?php else: ?>
                    <a href="fee_reports.php?tab=installments" class="nav-link fee-report-tab-btn" id="tab-installments-btn" data-loaded="false" role="tab" aria-controls="tab-installments" aria-selected="false">
                        <i class="fas fa-list-ol me-2 text-info"></i>Installment Balances
                    </a>
                <?php endif; ?>
            </li>
            <li class="nav-item" role="presentation">
                <?php $clearanceLoaded = !empty($admit_card_clearance_report); ?>
                <?php if ($clearanceLoaded): ?>
                    <button class="nav-link <?= ($active_tab ?? '') === 'clearance' ? 'active' : '' ?> fee-report-tab-btn" id="tab-clearance-btn" data-loaded="true" data-bs-toggle="pill" data-bs-target="#tab-clearance" type="button" role="tab" aria-controls="tab-clearance" aria-selected="<?= ($active_tab ?? '') === 'clearance' ? 'true' : 'false' ?>">
                        <i class="fas fa-user-shield me-2 text-danger"></i>Exam Clearance <span class="badge bg-danger rounded-pill ms-1"><?= (int)($admit_card_clearance_report['blocked_count'] ?? 0) ?></span>
                    </button>
                <?php else: ?>
                    <a href="fee_reports.php?tab=clearance" class="nav-link fee-report-tab-btn" id="tab-clearance-btn" data-loaded="false" role="tab" aria-controls="tab-clearance" aria-selected="false">
                        <i class="fas fa-user-shield me-2 text-danger"></i>Exam Clearance
                    </a>
                <?php endif; ?>
            </li>
            <li class="nav-item" role="presentation">
                <?php $otherFeesLoaded = !empty($other_fee_report); ?>
                <?php if ($otherFeesLoaded): ?>
                    <button class="nav-link <?= ($active_tab ?? '') === 'other_fees' ? 'active' : '' ?> fee-report-tab-btn" id="tab-other-fees-btn" data-loaded="true" data-bs-toggle="pill" data-bs-target="#tab-other-fees" type="button" role="tab" aria-controls="tab-other-fees" aria-selected="<?= ($active_tab ?? '') === 'other_fees' ? 'true' : 'false' ?>">
                        <i class="fas fa-tags me-2 text-warning"></i>Other Fee Register <span class="badge bg-warning text-dark rounded-pill ms-1"><?= (int)($other_fee_report['total_charges'] ?? 0) ?></span>
                    </button>
                <?php else: ?>
                    <a href="fee_reports.php?tab=other_fees" class="nav-link fee-report-tab-btn" id="tab-other-fees-btn" data-loaded="false" role="tab" aria-controls="tab-other-fees" aria-selected="false">
                        <i class="fas fa-tags me-2 text-warning"></i>Other Fee Register
                    </a>
                <?php endif; ?>
            </li>
            <li class="nav-item" role="presentation">
                <?php $concessionsLoaded = !empty($concession_report); ?>
                <?php if ($concessionsLoaded): ?>
                    <button class="nav-link <?= ($active_tab ?? '') === 'concessions' ? 'active' : '' ?> fee-report-tab-btn" id="tab-concessions-btn" data-loaded="true" data-bs-toggle="pill" data-bs-target="#tab-concessions" type="button" role="tab" aria-controls="tab-concessions" aria-selected="<?= ($active_tab ?? '') === 'concessions' ? 'true' : 'false' ?>">
                        <i class="fas fa-hand-holding-usd me-2 text-info"></i>Concessions &amp; Freeship <span class="badge bg-info text-dark rounded-pill ms-1"><?= (int)($concession_report['total_students'] ?? 0) ?></span>
                    </button>
                <?php else: ?>
                    <a href="fee_reports.php?tab=concessions" class="nav-link fee-report-tab-btn" id="tab-concessions-btn" data-loaded="false" role="tab" aria-controls="tab-concessions" aria-selected="false">
                        <i class="fas fa-hand-holding-usd me-2 text-info"></i>Concessions &amp; Freeship
                    </a>
                <?php endif; ?>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= ($active_tab ?? '') === 'defaulters' ? 'active' : '' ?> fee-report-tab-btn" id="tab-defaulters-btn" data-bs-toggle="pill" data-bs-target="#tab-defaulters" type="button" role="tab" aria-controls="tab-defaulters" aria-selected="<?= ($active_tab ?? '') === 'defaulters' ? 'true' : 'false' ?>" data-tour="reports-tab-defaulters">
                    <i class="fas fa-user-clock me-2 text-danger"></i>Outstanding & Defaulters <span class="badge bg-danger rounded-pill ms-1"><?php echo count($defaulters ?? []); ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= ($active_tab ?? '') === 'reconciliation' ? 'active' : '' ?> fee-report-tab-btn" id="tab-reconciliation-btn" data-bs-toggle="pill" data-bs-target="#tab-reconciliation" type="button" role="tab" aria-controls="tab-reconciliation" aria-selected="<?= ($active_tab ?? '') === 'reconciliation' ? 'true' : 'false' ?>" data-tour="reports-tab-reconciliation">
                    <i class="fas fa-university me-2 text-secondary"></i>Bank Reconciliation <span class="badge bg-secondary rounded-pill ms-1 font-size-11">Retired</span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= ($active_tab ?? '') === 'fee-heads' ? 'active' : '' ?> fee-report-tab-btn" id="tab-fee-heads-btn" data-bs-toggle="pill" data-bs-target="#tab-fee-heads" type="button" role="tab" aria-controls="tab-fee-heads" aria-selected="<?= ($active_tab ?? '') === 'fee-heads' ? 'true' : 'false' ?>" data-tour="reports-tab-fee-heads">
                    <i class="fas fa-layer-group me-2 text-warning"></i>Fee Head Summary <span class="badge bg-warning text-dark rounded-pill ms-1"><?php echo count($invoice_titles ?? []); ?></span>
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
        <div class="tab-pane fade <?= ($active_tab ?? '') === 'daily_cash' ? 'show active' : '' ?>" id="tab-daily-cash" role="tabpanel" aria-labelledby="tab-daily-cash-btn">
            <?php include __DIR__ . '/../fee_reports/daily_cash_tab.php'; ?>
        </div>
        <div class="tab-pane fade <?= ($active_tab ?? '') === 'challans' ? 'show active' : '' ?>" id="tab-challans" role="tabpanel" aria-labelledby="tab-challans-btn">
            <?php include __DIR__ . '/../fee_reports/challan_register_tab.php'; ?>
        </div>
        <div class="tab-pane fade <?= ($active_tab ?? '') === 'installments' ? 'show active' : '' ?>" id="tab-installments" role="tabpanel" aria-labelledby="tab-installments-btn">
            <?php include __DIR__ . '/../fee_reports/installment_balance_tab.php'; ?>
        </div>
        <div class="tab-pane fade <?= ($active_tab ?? '') === 'clearance' ? 'show active' : '' ?>" id="tab-clearance" role="tabpanel" aria-labelledby="tab-clearance-btn">
            <?php include __DIR__ . '/../fee_reports/admit_card_clearance_tab.php'; ?>
        </div>
        <div class="tab-pane fade <?= ($active_tab ?? '') === 'other_fees' ? 'show active' : '' ?>" id="tab-other-fees" role="tabpanel" aria-labelledby="tab-other-fees-btn">
            <?php include __DIR__ . '/../fee_reports/other_fee_register_tab.php'; ?>
        </div>
        <div class="tab-pane fade <?= ($active_tab ?? '') === 'concessions' ? 'show active' : '' ?>" id="tab-concessions" role="tabpanel" aria-labelledby="tab-concessions-btn">
            <?php include __DIR__ . '/../fee_reports/concession_tab.php'; ?>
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
