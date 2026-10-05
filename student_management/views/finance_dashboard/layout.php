<?php
/**
 * ScholarAIMS - Executive Financial Command Center View Layout
 * Standardized Presentation Partial for Cross-Module Finance Overview
 */
defined('APP_SECURE') or define('APP_SECURE', true);
require_once __DIR__ . '/../layout/page_header.php';

$curr = $currencySymbol ?? 'PKR';
$currentPreset = $period['preset'] ?? 'this_month';

// Calculate Collection Efficiency Rate
$totalBilled = max(0.0, (float)($fees['total_billed'] ?? 0));
$totalCollected = (float)($fees['total_collected'] ?? 0);
$collectionRate = ($totalBilled > 0) ? min(100.0, round(($totalCollected / $totalBilled) * 100, 1)) : 0.0;

// Calculate Total Ready Liquid Reserves
$totalReserves = $cashClosingBalance + $bankClosingBalance;

// Prepare Expense Donut Data
$expenseCategories = $expenses['categories'] ?? [];
$donutLabels = [];
$donutData = [];
foreach ($expenseCategories as $ec) {
    $donutLabels[] = $ec['category'];
    $donutData[] = (float)$ec['amount'];
}

// Build Header Actions Partial (Preset Filter & Export)
ob_start();
?>
<div class="d-flex align-items-center gap-2 flex-wrap">
    <form method="GET" action="finance_dashboard.php" class="d-inline-flex align-items-center gap-2 m-0" data-tour="fd-filter-form">
        <select name="preset" class="form-select form-select-sm rounded-pill fd-filter-select" onchange="this.form.submit()">
            <option value="today" <?= $currentPreset === 'today' ? 'selected' : '' ?>>Today</option>
            <option value="this_week" <?= $currentPreset === 'this_week' ? 'selected' : '' ?>>This Week</option>
            <option value="this_month" <?= $currentPreset === 'this_month' ? 'selected' : '' ?>>This Month</option>
            <option value="last_month" <?= $currentPreset === 'last_month' ? 'selected' : '' ?>>Last Month</option>
            <option value="this_year" <?= $currentPreset === 'this_year' ? 'selected' : '' ?>>This Year</option>
            <option value="all" <?= $currentPreset === 'all' ? 'selected' : '' ?>>All Time</option>
        </select>
    </form>
    <a href="finance_dashboard.php?action=export_finance_rollup&preset=<?= urlencode($currentPreset) ?>" 
       class="btn btn-sm btn-outline-secondary rounded-pill px-3 shadow-sm d-inline-flex align-items-center gap-2"
       title="Export Complete Financial Overview to CSV">
        <i class="ti ti-download"></i>
        <span>Export CSV</span>
    </a>
</div>
<?php
$headerActions = ob_get_clean();
?>

<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finance Dashboard — ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/ui_typography.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/ui_components.css?v=<?= getAssetVersion() ?>">
    <?php include __DIR__ . '/../layout/direct_entry_tour_head.php'; ?>
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time() ?>">
    <link rel="stylesheet" href="assets/css/fees.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/finance_dashboard.css?v=<?= file_exists(__DIR__ . '/../../assets/css/finance_dashboard.css') ? filemtime(__DIR__ . '/../../assets/css/finance_dashboard.css') : getAssetVersion() ?>">
    <script src="assets/vendors/chart.js/chart.umd.js"></script>
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time() ?>">
    <link rel="stylesheet" href="assets/css/fees.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/finance_dashboard.css?v=<?= file_exists(__DIR__ . '/../../assets/css/finance_dashboard.css') ? filemtime(__DIR__ . '/../../assets/css/finance_dashboard.css') : getAssetVersion() ?>">
<?php endif; ?>

<div class="sa-module-page finance-container finance-dashboard-wrap" data-tour="finance-dashboard-container">

    <!-- Canonical Page Header -->
    <?php
    renderPageHeader([
        'icon' => 'ti ti-dashboard',
        'title' => 'Finance Dashboard',
        'subtitle' => 'Executive overview of institutional billing, collections, expenses, payroll, and banking liquidity.',
        'actions' => $headerActions,
    ]);
    ?>

    <!-- Reconciliation & Audit Warning Banners -->
    <?php if (!empty($warnings) || ($recon['unposted_fee_payments'] ?? 0) > 0 || ($recon['unposted_payroll_runs'] ?? 0) > 0): ?>
        <div class="fd-alerts-container">
            <?php if (($recon['unposted_fee_payments'] ?? 0) > 0): ?>
                <div class="fd-alert-banner warning">
                    <div class="fd-alert-content">
                        <i class="ti ti-alert-triangle fd-alert-icon"></i>
                        <span>
                            <strong>Unposted Fee Collections:</strong> <?= (int)$recon['unposted_fee_payments'] ?> payment(s) totaling 
                            <?= $curr ?> <?= number_format($recon['unposted_fee_amount'], 2) ?> are awaiting receipt voucher posting in Daybook.
                        </span>
                    </div>
                    <a href="daybook.php" class="btn btn-sm btn-outline-dark rounded-pill px-3">Review Daybook</a>
                </div>
            <?php endif; ?>

            <?php if (($recon['unposted_payroll_runs'] ?? 0) > 0): ?>
                <div class="fd-alert-banner warning">
                    <div class="fd-alert-content">
                        <i class="ti ti-receipt-tax fd-alert-icon"></i>
                        <span>
                            <strong>Unposted Payroll Disbursements:</strong> <?= (int)$recon['unposted_payroll_runs'] ?> finalized run(s) totaling 
                            <?= $curr ?> <?= number_format($recon['unposted_payroll_amount'], 2) ?> have not been posted to the Daybook.
                        </span>
                    </div>
                    <a href="daybook.php" class="btn btn-sm btn-outline-dark rounded-pill px-3">Post Vouchers</a>
                </div>
            <?php endif; ?>

            <?php if (($expenses['pending_count'] ?? 0) > 0): ?>
                <div class="fd-alert-banner info">
                    <div class="fd-alert-content">
                        <i class="ti ti-file-certificate fd-alert-icon"></i>
                        <span>
                            <strong>Pending Expense Approvals:</strong> <?= (int)$expenses['pending_count'] ?> expense bill(s) totaling 
                            <?= $curr ?> <?= number_format($expenses['pending_amount'], 2) ?> require approval.
                        </span>
                    </div>
                    <a href="expense_management.php" class="btn btn-sm btn-outline-primary rounded-pill px-3">Review Expenses</a>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- TIER 1: 4 UNIFIED EXECUTIVE HERO KPI CARDS -->
    <div class="fd-hero-grid" data-tour="fd-hero-grid">
        <!-- 1. Net Operating Surplus / Cashflow -->
        <div class="fd-hero-card hero-surplus">
            <div class="fd-hero-header">
                <span class="fd-hero-title">Operating Surplus</span>
                <span class="fd-hero-badge <?= ($kpis['net_operating_cashflow'] ?? 0) >= 0 ? 'badge-success' : 'badge-danger' ?>">
                    <i class="ti ti-trending-<?= ($kpis['net_operating_cashflow'] ?? 0) >= 0 ? 'up' : 'down' ?>"></i>
                    <span><?= number_format($kpis['operating_margin'] ?? 0, 1) ?>% Margin</span>
                </span>
            </div>
            <div class="fd-hero-value <?= ($kpis['net_operating_cashflow'] ?? 0) >= 0 ? 'text-success' : 'text-danger' ?>">
                <?= $curr ?> <?= number_format($kpis['net_operating_cashflow'] ?? 0, 2) ?>
            </div>
            <div class="fd-hero-footer">
                <span>Inflows: <?= $curr ?> <?= number_format($kpis['total_operating_inflows'] ?? 0, 0) ?></span>
                <span>Outflows: <?= $curr ?> <?= number_format($kpis['total_operating_outflows'] ?? 0, 0) ?></span>
            </div>
        </div>

        <!-- 2. Total Collected & Collection Rate -->
        <div class="fd-hero-card hero-collected">
            <div class="fd-hero-header">
                <span class="fd-hero-title">Total Collected</span>
                <span class="fd-hero-badge badge-primary">
                    <span><?= $collectionRate ?>% Collected</span>
                </span>
            </div>
            <div class="fd-hero-value text-primary">
                <?= $curr ?> <?= number_format($totalCollected, 2) ?>
            </div>
            <div class="fd-hero-footer">
                <span>Billed: <?= $curr ?> <?= number_format($totalBilled, 0) ?></span>
                <span>Today: <?= $curr ?> <?= number_format($todayCollections, 0) ?></span>
            </div>
        </div>

        <!-- 3. Liquid Cash & Bank Reserves -->
        <div class="fd-hero-card hero-liquidity">
            <div class="fd-hero-header">
                <span class="fd-hero-title">Liquid Reserves</span>
                <span class="fd-hero-badge badge-info">
                    <i class="ti ti-wallet"></i>
                    <span>Available</span>
                </span>
            </div>
            <div class="fd-hero-value text-dark">
                <?= $curr ?> <?= number_format($totalReserves, 2) ?>
            </div>
            <div class="fd-hero-footer">
                <span><i class="ti ti-cash text-success"></i> Cash: <?= $curr ?> <?= number_format($cashClosingBalance, 0) ?></span>
                <span><i class="ti ti-building-bank text-primary"></i> Bank: <?= $curr ?> <?= number_format($bankClosingBalance, 0) ?></span>
            </div>
        </div>

        <!-- 4. Pending Receivables & Defaulters -->
        <div class="fd-hero-card hero-receivables">
            <div class="fd-hero-header">
                <span class="fd-hero-title">Pending Dues</span>
                <span class="fd-hero-badge badge-danger" title="<?= $curr ?> <?= number_format($receivables['overdue_amount'] ?? 0, 2) ?> Overdue">
                    <i class="ti ti-clock-exclamation"></i>
                    <span><?= $curr ?> <?= number_format($receivables['overdue_amount'] ?? 0, 0) ?> Overdue</span>
                </span>
            </div>
            <div class="fd-hero-value text-danger">
                <?= $curr ?> <?= number_format($receivables['total_pending'] ?? 0, 2) ?>
            </div>
            <div class="fd-hero-footer">
                <span>Unpaid: <?= (int)($receivables['unpaid_invoices_count'] ?? 0) ?></span>
                <span>Defaulters: <?= (int)($receivables['defaulters_count'] ?? 0) ?></span>
            </div>
        </div>
    </div>

    <!-- TIER 2: CORE VISUAL ANALYTICS (Cashflow Trend Area Chart + Donut Breakdown) -->
    <div class="fd-analytics-grid">
        <!-- Main Cashflow Trends (Area Chart) -->
        <div class="fd-chart-card">
            <div class="fd-card-header-clean">
                <h6 class="fd-card-title">
                    <i class="ti ti-chart-line text-primary"></i>
                    <span>Cashflow &amp; Operating Trends (6 Months)</span>
                </h6>
                <span class="badge rounded-pill fw-normal px-3 py-1.5 bg-light text-muted border">Realtime Dynamic</span>
            </div>
            <div class="fd-chart-container">
                <canvas id="cashflowTrendChart"></canvas>
            </div>
        </div>

        <!-- Expense Heads & Outflow Distribution -->
        <div class="fd-chart-card">
            <div class="fd-card-header-clean">
                <h6 class="fd-card-title">
                    <i class="ti ti-chart-pie text-primary"></i>
                    <span>Expense Distribution</span>
                </h6>
                <span class="text-muted small">Top Outflows</span>
            </div>
            <?php if (empty($donutData) || array_sum($donutData) <= 0): ?>
                <div class="d-flex flex-column align-items-center justify-content-center h-100 py-4 text-muted">
                    <i class="ti ti-receipt-off fs-1 opacity-50 mb-2"></i>
                    <p class="small mb-0">No approved expenses recorded in period.</p>
                </div>
            <?php else: ?>
                <div class="fd-donut-container">
                    <canvas id="expenseDonutChart"></canvas>
                </div>
                <div class="fd-channel-list">
                    <?php 
                    $catTotal = array_sum($donutData);
                    foreach (array_slice($expenseCategories, 0, 3) as $cat): 
                        $pct = ($catTotal > 0) ? round(($cat['amount'] / $catTotal) * 100, 1) : 0;
                    ?>
                        <div class="fd-channel-item">
                            <div class="fd-channel-meta">
                                <span class="fd-channel-name"><?= htmlspecialchars($cat['category']) ?></span>
                                <span class="fd-channel-val"><?= $curr ?> <?= number_format($cat['amount'], 2) ?> (<?= $pct ?>%)</span>
                            </div>
                            <div class="fd-channel-bar-bg">
                                <div class="fd-channel-bar-fill" style="width: <?= $pct ?>%;"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- TIER 3: LIVE OPERATIONS PULSE (Banking Liquidity | Compliance Tracker | Activity Stream) -->
    <div class="fd-operations-grid">
        <!-- 1. Banking & Liquidity Pod -->
        <div class="fd-pod-card">
            <div class="fd-card-header-clean">
                <h6 class="fd-card-title">
                    <i class="ti ti-building-bank text-primary"></i>
                    <span>Banking &amp; Cashbook</span>
                </h6>
                <span class="badge rounded-pill px-2.5 py-1 <?= ($recon['health_status'] ?? '') === 'HEALTHY' ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-dark' ?>">
                    <?= ($recon['health_status'] ?? '') === 'HEALTHY' ? 'Reconciled' : 'Action Req.' ?>
                </span>
            </div>

            <!-- Cash in Hand -->
            <div class="fd-liquidity-box">
                <div>
                    <div class="fd-liquidity-label">
                        <i class="ti ti-wallet text-success"></i>
                        <span>Cash in Hand (Cashbook)</span>
                    </div>
                    <div class="fd-liquidity-flow">
                        +<?= $curr ?> <?= number_format($daybook['cash_inflow'] ?? 0, 0) ?> | -<?= $curr ?> <?= number_format($daybook['cash_outflow'] ?? 0, 0) ?>
                    </div>
                </div>
                <div class="fd-liquidity-balance">
                    <?= $curr ?> <?= number_format($cashClosingBalance, 2) ?>
                </div>
            </div>

            <!-- Bank Accounts -->
            <div class="fd-liquidity-box">
                <div>
                    <div class="fd-liquidity-label">
                        <i class="ti ti-building-bank text-primary"></i>
                        <span>Bank Accounts (Bankbook)</span>
                    </div>
                    <div class="fd-liquidity-flow">
                        +<?= $curr ?> <?= number_format($daybook['bank_inflow'] ?? 0, 0) ?> | -<?= $curr ?> <?= number_format($daybook['bank_outflow'] ?? 0, 0) ?>
                    </div>
                </div>
                <div class="fd-liquidity-balance">
                    <?= $curr ?> <?= number_format($bankClosingBalance, 2) ?>
                </div>
            </div>

            <div class="mt-auto pt-2 d-flex justify-content-between align-items-center">
                <span class="text-muted small">Posting Rate: <?= number_format($recon['fee_posting_rate'] ?? 100, 1) ?>%</span>
                <a href="daybook.php" class="btn btn-sm btn-link text-decoration-none p-0">Daybook Details &rarr;</a>
            </div>
        </div>

        <!-- 2. Statutory Liabilities & Compliance Pod -->
        <div class="fd-pod-card">
            <div class="fd-card-header-clean">
                <h6 class="fd-card-title">
                    <i class="ti ti-receipt-tax text-primary"></i>
                    <span>Statutory Compliance</span>
                </h6>
                <span class="text-muted small">Monthly Remittance</span>
            </div>

            <div class="fd-stat-item">
                <div>
                    <div class="fd-stat-name">EOBI Pension</div>
                    <div class="fd-stat-sub">Emp: <?= $curr ?> <?= number_format($statutory['eobi_employee'] ?? 0, 0) ?> | Org: <?= $curr ?> <?= number_format($statutory['eobi_employer'] ?? 0, 0) ?></div>
                </div>
                <div class="fd-stat-val"><?= $curr ?> <?= number_format($statutory['total_eobi'] ?? 0, 2) ?></div>
            </div>

            <div class="fd-stat-item">
                <div>
                    <div class="fd-stat-name">SESSI Social Security</div>
                    <div class="fd-stat-sub">Emp: <?= $curr ?> <?= number_format($statutory['sessi_employee'] ?? 0, 0) ?> | Org: <?= $curr ?> <?= number_format($statutory['sessi_employer'] ?? 0, 0) ?></div>
                </div>
                <div class="fd-stat-val"><?= $curr ?> <?= number_format($statutory['total_sessi'] ?? 0, 2) ?></div>
            </div>

            <div class="fd-stat-item">
                <div>
                    <div class="fd-stat-name">Income Tax (FBR)</div>
                    <div class="fd-stat-sub">Staff salary withholding</div>
                </div>
                <div class="fd-stat-val"><?= $curr ?> <?= number_format($statutory['income_tax'] ?? 0, 2) ?></div>
            </div>

            <div class="fd-stat-total-box mt-auto">
                <span class="fw-bold text-dark small">Total Statutory Obligation:</span>
                <span class="fw-bold text-primary"><?= $curr ?> <?= number_format($statutory['total_statutory'] ?? 0, 2) ?></span>
            </div>
        </div>

        <!-- 3. Recent Daybook Activity Stream -->
        <div class="fd-pod-card">
            <div class="fd-card-header-clean">
                <h6 class="fd-card-title">
                    <i class="ti ti-history text-primary"></i>
                    <span>Live Voucher Stream</span>
                </h6>
                <a href="daybook.php" class="btn btn-sm btn-link text-decoration-none p-0">View All</a>
            </div>

            <div class="fd-stream-list">
                <?php if (empty($recentVouchers)): ?>
                    <div class="text-center text-muted py-4">
                        <i class="ti ti-notes-off fs-2 d-block mb-1 opacity-50"></i>
                        <span class="small">No recent daybook vouchers found.</span>
                    </div>
                <?php else: ?>
                    <?php foreach (array_slice($recentVouchers, 0, 5) as $v): 
                        $vType = strtolower($v['type_code'] ?? 'jv');
                        $amt = max((float)($v['total_debit'] ?? 0), (float)($v['total_credit'] ?? 0));
                    ?>
                        <div class="fd-stream-item">
                            <div class="fd-stream-main">
                                <span class="fd-voucher-badge <?= htmlspecialchars($vType) ?>">
                                    <?= htmlspecialchars($v['type_code'] ?? 'JV') ?>
                                </span>
                                <div>
                                    <div class="fd-stream-desc" title="<?= htmlspecialchars($v['description'] ?? '') ?>">
                                        <?= htmlspecialchars($v['description'] ?: $v['voucher_no']) ?>
                                    </div>
                                    <div class="fd-stream-date">
                                        <?= htmlspecialchars($v['voucher_no']) ?> &bull; <?= htmlspecialchars(date('M d', strtotime($v['voucher_date'] ?? 'now'))) ?>
                                    </div>
                                </div>
                            </div>
                            <div class="fd-stream-amount">
                                <?= $curr ?> <?= number_format($amt, 2) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- TIER 4: FINANCE LAUNCHPAD DOCK -->
    <div class="fd-launchpad-card">
        <div class="fd-card-header-clean mb-3">
            <h6 class="fd-card-title">
                <i class="ti ti-apps text-primary"></i>
                <span>Finance Workspace Quick Links</span>
            </h6>
            <span class="text-muted small">Direct Access</span>
        </div>

        <div class="fd-launchpad-grid">
            <a href="fees.php" class="fd-launch-tile" data-module="fees.php">
                <div class="fd-launch-icon"><i class="ti ti-cash"></i></div>
                <div>
                    <div class="fd-launch-label">Fee Management</div>
                    <div class="fd-launch-desc">Structures, plans &amp; scroll</div>
                </div>
            </a>

            <a href="fee_invoices.php" class="fd-launch-tile" data-module="fee_invoices.php">
                <div class="fd-launch-icon"><i class="ti ti-file-invoice"></i></div>
                <div>
                    <div class="fd-launch-label">Invoices</div>
                    <div class="fd-launch-desc">Generate, issue &amp; collect</div>
                </div>
            </a>

            <a href="admission_form_vouchers.php" class="fd-launch-tile" data-module="admission_form_vouchers.php">
                <div class="fd-launch-icon"><i class="ti ti-file-dollar"></i></div>
                <div>
                    <div class="fd-launch-label">Admission Intake</div>
                    <div class="fd-launch-desc">Pre-admission forms and payments</div>
                </div>
            </a>

            <a href="fee_reports.php" class="fd-launch-tile" data-module="fee_reports.php">
                <div class="fd-launch-icon"><i class="ti ti-report-money"></i></div>
                <div>
                    <div class="fd-launch-label">Fee Reports</div>
                    <div class="fd-launch-desc">Collections &amp; defaulters</div>
                </div>
            </a>

            <a href="expense_management.php" class="fd-launch-tile" data-module="expense_management.php">
                <div class="fd-launch-icon"><i class="ti ti-receipt"></i></div>
                <div>
                    <div class="fd-launch-label">Expense Management</div>
                    <div class="fd-launch-desc">Bills, vendors &amp; categories</div>
                </div>
            </a>

            <a href="payroll.php" class="fd-launch-tile" data-module="payroll.php">
                <div class="fd-launch-icon"><i class="ti ti-receipt-tax"></i></div>
                <div>
                    <div class="fd-launch-label">Payroll &amp; EOBI</div>
                    <div class="fd-launch-desc">Cycles &amp; disbursements</div>
                </div>
            </a>

            <a href="daybook.php" class="fd-launch-tile" data-module="daybook.php">
                <div class="fd-launch-icon"><i class="ti ti-book-2"></i></div>
                <div>
                    <div class="fd-launch-label">Accounting Daybook</div>
                    <div class="fd-launch-desc">General ledger &amp; vouchers</div>
                </div>
            </a>

            <a href="finance_settings.php" class="fd-launch-tile" data-module="finance_settings">
                <div class="fd-launch-icon"><i class="ti ti-settings"></i></div>
                <div>
                    <div class="fd-launch-label">Finance Settings</div>
                    <div class="fd-launch-desc">Bank accounts &amp; policies</div>
                </div>
            </a>
        </div>
    </div>

</div>

<!-- Client-Side Dynamic Chart Initializers -->
<script nonce="<?= CSP_NONCE ?>">
(function() {
    const initFinanceDashboardCharts = () => {
        // 1. Cashflow & Operating Trends Area Chart
        const cashflowCanvas = document.getElementById('cashflowTrendChart');
        if (cashflowCanvas && typeof Chart !== 'undefined') {
            const ctx1 = cashflowCanvas.getContext('2d');
            
            let gradeInflow = ctx1.createLinearGradient(0, 0, 0, 280);
            gradeInflow.addColorStop(0, 'rgba(16, 185, 129, 0.28)');
            gradeInflow.addColorStop(1, 'rgba(16, 185, 129, 0.01)');

            let gradeOutflow = ctx1.createLinearGradient(0, 0, 0, 280);
            gradeOutflow.addColorStop(0, 'rgba(239, 68, 68, 0.22)');
            gradeOutflow.addColorStop(1, 'rgba(239, 68, 68, 0.01)');

            new Chart(ctx1, {
                type: 'line',
                data: {
                    labels: <?= json_encode($monthlyTrends['months'] ?? []) ?>,
                    datasets: [
                        {
                            label: 'Inflows (Collections)',
                            data: <?= json_encode($monthlyTrends['inflows'] ?? []) ?>,
                            borderColor: '#10b981',
                            backgroundColor: gradeInflow,
                            borderWidth: 2.5,
                            fill: true,
                            tension: 0.35,
                            pointRadius: 4,
                            pointBackgroundColor: '#10b981'
                        },
                        {
                            label: 'Outflows (Expenses + Payroll)',
                            data: <?= json_encode($monthlyTrends['outflows'] ?? []) ?>,
                            borderColor: '#ef4444',
                            backgroundColor: gradeOutflow,
                            borderWidth: 2.5,
                            fill: true,
                            tension: 0.35,
                            pointRadius: 4,
                            pointBackgroundColor: '#ef4444'
                        },
                        {
                            label: 'Net Operating Cashflow',
                            data: <?= json_encode($monthlyTrends['net'] ?? []) ?>,
                            borderColor: '#6366f1',
                            borderWidth: 2,
                            borderDash: [5, 5],
                            fill: false,
                            tension: 0.35,
                            pointRadius: 3,
                            pointBackgroundColor: '#6366f1'
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'top',
                            align: 'end',
                            labels: {
                                boxWidth: 10,
                                boxHeight: 10,
                                usePointStyle: true,
                                font: { size: 12 },
                                color: '#64748b'
                            }
                        },
                        tooltip: {
                            backgroundColor: '#ffffff',
                            titleColor: '#0f172a',
                            bodyColor: '#334155',
                            borderColor: '#e2e8f0',
                            borderWidth: 1,
                            padding: 10,
                            callbacks: {
                                label: function(c) {
                                    return c.dataset.label + ': <?= $curr ?> ' + Number(c.raw).toLocaleString();
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: { borderDash: [3, 3], color: '#f1f5f9' },
                            ticks: {
                                color: '#64748b',
                                font: { size: 11 },
                                callback: function(v) {
                                    return '<?= $curr ?> ' + (v >= 1000 ? (v / 1000) + 'k' : v);
                                }
                            }
                        },
                        x: {
                            grid: { display: false },
                            ticks: { color: '#64748b', font: { size: 11 } }
                        }
                    }
                }
            });
        }

        // 2. Expense Heads Donut Chart
        const donutCanvas = document.getElementById('expenseDonutChart');
        const donutDataArr = <?= json_encode($donutData) ?>;
        if (donutCanvas && typeof Chart !== 'undefined' && donutDataArr.length > 0) {
            const ctx2 = donutCanvas.getContext('2d');
            new Chart(ctx2, {
                type: 'doughnut',
                data: {
                    labels: <?= json_encode($donutLabels) ?>,
                    datasets: [{
                        data: donutDataArr,
                        backgroundColor: ['#4f46e5', '#10b981', '#f59e0b', '#ef4444', '#06b6d4', '#8b5cf6'],
                        borderWidth: 2,
                        borderColor: '#ffffff',
                        hoverOffset: 4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '70%',
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: '#ffffff',
                            titleColor: '#0f172a',
                            bodyColor: '#334155',
                            borderColor: '#e2e8f0',
                            borderWidth: 1,
                            padding: 8,
                            callbacks: {
                                label: function(c) {
                                    return ' ' + c.label + ': <?= $curr ?> ' + Number(c.raw).toLocaleString();
                                }
                            }
                        }
                    }
                }
            });
        }
    };

    setTimeout(initFinanceDashboardCharts, 120);
})();
</script>

<?php if (!$isAjax): ?>
<?php include __DIR__ . '/../layout/direct_entry_tour_footer.php'; ?>
</body>
</html>
<?php endif; ?>
