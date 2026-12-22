<?php
/**
 * View Composition: Unified Two-Mode Finance Dashboard
 * Combines Executive Financial Command Center (Macro) with Fee Operations Desk (Micro)
 * under a seamless client-side toggle.
 */

// 1. Unpack Executive Overview Data
$execReport         = $execReport ?? [];
$kpis               = $execReport['kpis'] ?? [];
$fees               = $execReport['fees'] ?? [];
$receivables        = $execReport['receivables'] ?? [];
$expenses           = $execReport['expenses'] ?? [];
$payroll            = $execReport['payroll'] ?? [];
$statutory          = $execReport['statutory'] ?? [];
$daybook            = $execReport['daybook'] ?? [];
$recon              = $execReport['recon'] ?? [];
$warnings           = $execReport['warnings'] ?? [];

$curr               = htmlspecialchars($currency ?? 'Rs.');
$todayCollections   = (float)($execTodayCollections ?? 0.0);
$monthlyTrends      = $execMonthlyTrends ?? ['labels' => [], 'inflows' => [], 'outflows' => [], 'net' => []];

$totalCollected     = (float)($fees['total_collected'] ?? 0.0);
$totalBilled        = (float)($fees['total_billed'] ?? 0.0);
$collectionRate     = ($totalBilled > 0) ? round(($totalCollected / $totalBilled) * 100, 1) : 0;

$cashClosingBalance = (float)($cashClosingBalance ?? 0.0);
$bankClosingBalance = (float)($bankClosingBalance ?? 0.0);
$totalReserves      = $cashClosingBalance + $bankClosingBalance;
$liquidityReady     = (bool)($liquidityReady ?? false);
$execDeferred      = (bool)($execDeferred ?? false);

$donutLabels        = [];
$donutData          = [];
$expenseCategories  = $expenses['top_categories'] ?? [];
if (!empty($expenseCategories)) {
    foreach ($expenseCategories as $cat) {
        $donutLabels[] = $cat['name'];
        $donutData[]   = (float)$cat['amount'];
    }
}
$recentVouchers     = $recentVouchers ?? [];
$currentPreset      = $currentPreset ?? 'this_month';
$financeMode        = $financeMode ?? 'executive';
?>

<link rel="stylesheet" href="assets/css/finance_workspace.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/finance_workspace.css') ?>">
<div class="finance-dashboard-unified finance-workspace" data-current-finance-mode="<?= htmlspecialchars($financeMode) ?>">

    <!-- SUB-MODE TOOLBAR: TWO-MODE SEGMENTED TOGGLE + EXECUTIVE CONTROLS -->
    <div class="finance-mode-toolbar" data-tour="finance-mode-toolbar">
        <div class="finance-mode-switch-group" role="group" aria-label="Finance Dashboard Mode">
            <button type="button"
                    class="finance-mode-btn <?= $financeMode === 'executive' ? 'active' : '' ?>"
                    data-finance-mode="executive"
                    id="btnFinanceModeExecutive">
                <i class="ti ti-chart-pie"></i>
                <span>Executive Overview</span>
            </button>
            <button type="button"
                    class="finance-mode-btn <?= $financeMode === 'desk' ? 'active' : '' ?>"
                    data-finance-mode="desk"
                    id="btnFinanceModeDesk">
                <i class="ti ti-cash"></i>
                <span>Fee Operations Desk</span>
            </button>
        </div>

        <!-- Executive Filter & Rollup Export Controls -->
        <div class="finance-exec-controls d-flex align-items-center gap-2 <?= $financeMode === 'desk' ? 'd-none' : '' ?>" id="execControlsWrap">
            <form method="GET" action="dashboard.php" class="d-inline-flex align-items-center gap-2 m-0" id="execFilterForm">
                <input type="hidden" name="view" value="finance">
                <input type="hidden" name="mode" value="executive">
                <select name="preset" class="form-select form-select-sm rounded-pill fd-filter-select" onchange="this.form.submit()">
                    <option value="today" <?= $currentPreset === 'today' ? 'selected' : '' ?>>Today</option>
                    <option value="this_week" <?= $currentPreset === 'this_week' ? 'selected' : '' ?>>This Week</option>
                    <option value="this_month" <?= $currentPreset === 'this_month' ? 'selected' : '' ?>>This Month</option>
                    <option value="last_month" <?= $currentPreset === 'last_month' ? 'selected' : '' ?>>Last Month</option>
                    <option value="this_year" <?= $currentPreset === 'this_year' ? 'selected' : '' ?>>This Year</option>
                    <option value="all" <?= $currentPreset === 'all' ? 'selected' : '' ?>>All Time</option>
                </select>
            </form>
            <a href="dashboard.php?view=finance&mode=executive&action=export_finance_rollup&preset=<?= urlencode($currentPreset) ?>"
               class="btn btn-sm btn-outline-secondary rounded-pill px-3 shadow-sm d-inline-flex align-items-center gap-2"
               title="Export Complete Financial Overview to CSV">
                <i class="ti ti-download"></i>
                <span>Export CSV</span>
            </a>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- MODE 1: EXECUTIVE FINANCIAL COMMAND CENTER PANEL                     -->
    <!-- ===================================================================== -->
    <div id="financeModeExecutive" class="finance-mode-panel <?= $financeMode === 'executive' ? 'active' : '' ?>">
        <div class="finance-dashboard-wrap">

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
                        <span id="count_exec_today_collections">Today: <?= $execDeferred ? 'Calculating...' : $curr . ' ' . number_format($todayCollections, 0) ?></span>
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
                    <div class="fd-hero-value text-dark" id="count_total_reserves">
                        <?= $liquidityReady ? $curr . ' ' . number_format($totalReserves, 2) : 'Calculating...' ?>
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
                            <span id="count_cash_balance"><?= $liquidityReady ? $curr . ' ' . number_format($cashClosingBalance, 2) : 'Calculating...' ?></span>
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
                            <span id="count_bank_balance"><?= $liquidityReady ? $curr . ' ' . number_format($bankClosingBalance, 2) : 'Calculating...' ?></span>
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
                                                <?= htmlspecialchars($v['voucher_no']) ?> &bull; <?= htmlspecialchars(formatDisplayDate($v['voucher_date'] ?? 'now')) ?>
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
    </div>

    <!-- ===================================================================== -->
    <!-- MODE 2: FEE OPERATIONS & CASHIER DESK PANEL                         -->
    <!-- ===================================================================== -->
    <div id="financeModeDesk" class="finance-mode-panel <?= $financeMode === 'desk' ? 'active' : '' ?>">
        <!-- Finance 4-Column Cashier KPI Cards -->
        <?php include(__DIR__ . '/../finance_kpi_cards.php'); ?>

        <!-- Row 1: Finance Quick Actions (Left) & Payment Method Distribution (Right) -->
        <div class="grid-main" style="margin-bottom: 1.25rem; align-items: stretch;">
            <div class="db-card" style="margin-bottom: 0; height: 100%;">
                <?php include(__DIR__ . '/../finance_quick_actions.php'); ?>
            </div>
            <div style="height: 100%;">
                <?php include(__DIR__ . '/../finance_payment_methods.php'); ?>
            </div>
        </div>

        <!-- Row 2: Financial Health Chart (Left) & Payroll & Expenses (Right) -->
        <div class="grid-main" style="margin-bottom: 1.25rem; align-items: stretch;">
            <div style="height: 100%;">
                <?php include(__DIR__ . '/../finance_collection_chart.php'); ?>
            </div>
            <div style="height: 100%;">
                <?php include(__DIR__ . '/../finance_payroll_summary.php'); ?>
            </div>
        </div>

        <!-- Row 3: Overdue Defaulter Watchlist (Left) & Recent Fee Transactions (Right) -->
        <div class="grid-main" style="margin-bottom: 1.25rem; align-items: stretch;">
            <div style="height: 100%;">
                <?php include(__DIR__ . '/../finance_defaulter_watchlist.php'); ?>
            </div>
            <div style="height: 100%;">
                <?php include(__DIR__ . '/../finance_recent_transactions.php'); ?>
            </div>
        </div>
    </div>

</div>

<!-- Client-Side Dynamic Charts & Switcher Logic -->
<script nonce="<?= CSP_NONCE ?>">
(function() {
    // 1. Two-Mode Segmented Toggle Controller
    const btnExecutive = document.getElementById('btnFinanceModeExecutive');
    const btnDesk      = document.getElementById('btnFinanceModeDesk');
    const panelExec    = document.getElementById('financeModeExecutive');
    const panelDesk    = document.getElementById('financeModeDesk');
    const execControls = document.getElementById('execControlsWrap');
    const dashboardRoot = document.querySelector('.finance-dashboard-unified');

    function setFinanceMode(mode, updateUrl = true) {
        if (!panelExec || !panelDesk) return;

        const currentMode = dashboardRoot?.dataset.currentFinanceMode || 'executive';
        if (mode !== currentMode) {
            try {
                localStorage.setItem('scholaraims_finance_mode', mode);
            } catch(e) {}

            const target = 'dashboard_home.php?view=finance&mode=' + encodeURIComponent(mode);
            if (typeof window.loadModule === 'function') {
                window.loadModule(target);
            } else {
                window.location.href = target;
            }
            return;
        }

        if (mode === 'desk') {
            if (btnDesk) btnDesk.classList.add('active');
            if (btnExecutive) btnExecutive.classList.remove('active');
            panelDesk.classList.add('active');
            panelExec.classList.remove('active');
            if (execControls) execControls.classList.add('d-none');
        } else {
            if (btnExecutive) btnExecutive.classList.add('active');
            if (btnDesk) btnDesk.classList.remove('active');
            panelExec.classList.add('active');
            panelDesk.classList.remove('active');
            if (execControls) execControls.classList.remove('d-none');
        }

        try {
            localStorage.setItem('scholaraims_finance_mode', mode);
        } catch(e) {}

        if (updateUrl && window.history && window.history.replaceState) {
            const url = new URL(window.location.href);
            url.searchParams.set('view', 'finance');
            url.searchParams.set('mode', mode);
            window.history.replaceState({}, '', url.toString());
        }

        // Trigger chart rendering / resize
        setTimeout(() => {
            window.dispatchEvent(new Event('resize'));
            if (mode === 'executive') {
                initExecCharts();
            } else if (typeof window.initFinanceCharts === 'function') {
                window.initFinanceCharts();
            }
        }, 60);
    }

    if (btnExecutive) {
        btnExecutive.addEventListener('click', () => setFinanceMode('executive'));
    }
    if (btnDesk) {
        btnDesk.addEventListener('click', () => setFinanceMode('desk'));
    }

    // Check stored mode if not explicitly in URL
    const urlParams = new URLSearchParams(window.location.search);
    if (!urlParams.has('mode')) {
        try {
            const savedMode = localStorage.getItem('scholaraims_finance_mode');
            if (savedMode === 'desk' || savedMode === 'executive') {
                setFinanceMode(savedMode, true);
            }
        } catch(e) {}
    }

    // 2. Executive Charts Initializer
    function initExecCharts(trendOverride = null) {
        if (typeof Chart === 'undefined') return;

        const trendData = trendOverride || <?= json_encode($monthlyTrends) ?>;

        // Cashflow Area Chart
        const cashflowCanvas = document.getElementById('cashflowTrendChart');
        if (cashflowCanvas) {
            const existing = Chart.getChart(cashflowCanvas);
            if (existing) {
                if (trendOverride) {
                    existing.data.labels = trendData.labels || [];
                    existing.data.datasets[0].data = trendData.inflows || [];
                    existing.data.datasets[1].data = trendData.outflows || [];
                    existing.data.datasets[2].data = trendData.net || [];
                    existing.update();
                }
                existing.resize();
            } else {
                const ctx1 = cashflowCanvas.getContext('2d');
                let gradeInflow = ctx1.createLinearGradient(0, 0, 0, 280);
                gradeInflow.addColorStop(0, 'rgba(16, 185, 129, 0.28)');
                gradeInflow.addColorStop(1, 'rgba(16, 185, 129, 0.00)');

                let gradeOutflow = ctx1.createLinearGradient(0, 0, 0, 280);
                gradeOutflow.addColorStop(0, 'rgba(239, 68, 68, 0.22)');
                gradeOutflow.addColorStop(1, 'rgba(239, 68, 68, 0.00)');

                new Chart(ctx1, {
                    type: 'line',
                    data: {
                        labels: trendData.labels || [],
                        datasets: [
                            {
                                label: 'Inflows (Collections)',
                                data: trendData.inflows || [],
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
                                data: trendData.outflows || [],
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
                                data: trendData.net || [],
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
                                labels: { boxWidth: 10, boxHeight: 10, usePointStyle: true, font: { size: 12 }, color: '#64748b' }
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
                                    callback: function(v) { return '<?= $curr ?> ' + (v >= 1000 ? (v / 1000) + 'k' : v); }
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
        }

        // Expense Donut Chart
        const donutCanvas = document.getElementById('expenseDonutChart');
        const donutDataArr = <?= json_encode($donutData) ?>;
        if (donutCanvas && donutDataArr.length > 0) {
            const existingDonut = Chart.getChart(donutCanvas);
            if (existingDonut) {
                existingDonut.resize();
            } else {
                new Chart(donutCanvas.getContext('2d'), {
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
        }
    }

    setTimeout(() => {
        if (panelExec && panelExec.classList.contains('active')
            && typeof currentModule !== 'undefined'
            && currentModule.includes('dashboard_home.php')) {
            initExecCharts();
            $.get('../api/finance_dashboard_live.php', function(response) {
                if (!response || !response.success || !response.liquidity) return;
                const currency = response.currency || 'Rs.';
                const cash = Number(response.liquidity.cash_closing_balance || 0);
                const bank = Number(response.liquidity.bank_closing_balance || 0);
                const money = value => currency + ' ' + value.toLocaleString(undefined, {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                });
                $('#count_cash_balance').text(money(cash));
                $('#count_bank_balance').text(money(bank));
                $('#count_total_reserves').text(money(cash + bank));
                $('#count_exec_today_collections').text('Today: ' + money(Number(response.today_collections || 0)));
                if (response.monthly_trends) initExecCharts(response.monthly_trends);
            });
        }
    }, 750);
})();
</script>
