<?php
/**
 * ScholarAIMS - Financial Accounting & Daybook Presentation Layout Shell
 * View Partial for Module F
 */
defined('APP_SECURE') or define('APP_SECURE', true);
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accounting Daybook &amp; General Ledger — ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/ui_typography.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/ui_components.css?v=<?= getAssetVersion() ?>">
    <?php include __DIR__ . '/../layout/direct_entry_tour_head.php'; ?>
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time() ?>">
    <link rel="stylesheet" href="assets/css/fees.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/daybook.css?v=<?= getAssetVersion() ?>">
</head>
<body>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time() ?>">
    <link rel="stylesheet" href="assets/css/fees.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/daybook.css?v=<?= getAssetVersion() ?>">
<?php endif; ?>

<?php if (!$isAjax) include('../includes/layout/nav.php'); ?>

<link rel="stylesheet" href="assets/css/finance_workspace.css?v=<?= filemtime(__DIR__ . '/../../assets/css/finance_workspace.css') ?>">
<div class="sa-module-page finance-workspace finance-container" data-tour="daybook-container">

    <?php
    require_once __DIR__ . '/../layout/page_header.php';
    ob_start();
    ?>
    <button type="button" class="btn btn-primary rounded-pill px-4 shadow-sm fw-bold" data-bs-toggle="modal" data-bs-target="#postVoucherModal" data-tour="daybook-btn-post">
        <i class="ti ti-plus me-1"></i>Post Voucher
    </button>
    <?php
    $daybookHeaderActions = ob_get_clean();
    renderPageHeader([
        'icon' => 'ti ti-book-2',
        'title' => 'Daybook & ledger',
        'subtitle' => 'Review daily balances, post vouchers and manage accounts.',
        'actions' => $daybookHeaderActions,
    ]);
    ?>

    <!-- Overview Metrics Cards -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="card daybook-card p-3" data-tour="daybook-kpi-cash">
                <div class="daybook-metric-title text-success mb-1">Cash in Hand</div>
                <div class="daybook-metric-value text-dark mb-1 font-monospace" id="metricCashClosing">
                    <?= $currency ?> <?= number_format((float)($summary['cash_closing'] ?? 0), 2) ?>
                </div>
                <div class="small text-muted metric-subtext">
                    <i class="ti ti-cash me-1 text-success"></i>Physical counter fund balance
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card daybook-card p-3" data-tour="daybook-kpi-bank">
                <div class="daybook-metric-title text-info mb-1">Bank Accounts</div>
                <div class="daybook-metric-value text-dark mb-1 font-monospace" id="metricBankClosing">
                    <?= $currency ?> <?= number_format((float)($summary['bank_closing'] ?? 0), 2) ?>
                </div>
                <div class="small text-muted metric-subtext">
                    <i class="ti ti-building-bank me-1 text-info"></i>Total operational bank balances
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card daybook-card p-3" data-tour="daybook-kpi-accounts">
                <div class="daybook-metric-title text-primary mb-1">Active Accounts</div>
                <div class="daybook-metric-value text-primary mb-1 font-monospace">
                    <?= count($accounts) ?>
                </div>
                <div class="small text-muted metric-subtext">
                    <i class="ti ti-chart-dots me-1 text-primary"></i>Configured chart of accounts
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card daybook-card p-3" data-tour="daybook-kpi-types">
                <div class="daybook-metric-title text-warning mb-1">Voucher Types</div>
                <div class="daybook-metric-value text-dark mb-1 font-monospace">
                    <?= count($voucher_types) ?>
                </div>
                <div class="small text-muted metric-subtext">
                    <i class="ti ti-tags me-1 text-warning"></i>Receipt &amp; payment sequences
                </div>
            </div>
        </div>
    </div>

    <!-- Navigation Pills Bar -->
    <ul class="nav nav-pills mb-4 payroll-tabbar finance-tabbar sa-pill-tabbar" id="daybookTabs" role="tablist" data-tour="daybook-tabs">
        <li class="nav-item">
            <button class="nav-link <?= $active_tab === 'daybook' ? 'active' : '' ?>"
                    id="tab-daybook-btn" data-bs-toggle="tab" data-bs-target="#pane-daybook" data-tab-name="daybook" type="button" role="tab" data-tour="daybook-tab-journal">
                <i class="fas fa-calendar-day me-2"></i>Daily Daybook
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab === 'vouchers' ? 'active' : '' ?>"
                    id="tab-vouchers-btn" data-bs-toggle="tab" data-bs-target="#pane-vouchers" data-tab-name="vouchers" type="button" role="tab" data-tour="daybook-tab-vouchers">
                <i class="fas fa-file-invoice-dollar me-2"></i>Posted Vouchers
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab === 'accounts' ? 'active' : '' ?>"
                    id="tab-accounts-btn" data-bs-toggle="tab" data-bs-target="#pane-accounts" data-tab-name="accounts" type="button" role="tab" data-tour="daybook-tab-accounts">
                <i class="fas fa-sitemap me-2"></i>Chart of Accounts
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab === 'types' ? 'active' : '' ?>"
                    id="tab-types-btn" data-bs-toggle="tab" data-bs-target="#pane-types" data-tab-name="types" type="button" role="tab" data-tour="daybook-tab-types">
                <i class="fas fa-tags me-2"></i>Voucher Types
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab === 'mappings' ? 'active' : '' ?>"
                    id="tab-mappings-btn" data-bs-toggle="tab" data-bs-target="#pane-mappings" data-tab-name="mappings" type="button" role="tab" data-tour="daybook-tab-mappings">
                <i class="fas fa-link me-2"></i>Automated Mappings
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab === 'reports' ? 'active' : '' ?>"
                    id="tab-reports-btn" data-bs-toggle="tab" data-bs-target="#pane-reports" data-tab-name="reports" type="button" role="tab" data-tour="daybook-tab-reports">
                <i class="fas fa-chart-line me-2"></i>Financial Reports
            </button>
        </li>
    </ul>

    <!-- Tab Content Panes -->
    <div class="tab-content" id="daybookTabsContent">
        <!-- Daily Daybook Pane -->
        <div class="tab-pane fade <?= $active_tab === 'daybook' ? 'show active' : '' ?>" id="pane-daybook" role="tabpanel">
            <?php include(__DIR__ . '/partials/summary_panel.php'); ?>
            <?php
            $allRecentVouchers = $recent_vouchers;
            $recent_vouchers = $daily_vouchers;
            include(__DIR__ . '/partials/vouchers_list.php');
            $recent_vouchers = $allRecentVouchers;
            ?>
        </div>

        <!-- Posted Vouchers Only Pane -->
        <div class="tab-pane fade <?= $active_tab === 'vouchers' ? 'show active' : '' ?>" id="pane-vouchers" role="tabpanel">
            <?php include(__DIR__ . '/partials/vouchers_list.php'); ?>
        </div>

        <!-- Chart of Accounts Pane -->
        <div class="tab-pane fade <?= $active_tab === 'accounts' ? 'show active' : '' ?>" id="pane-accounts" role="tabpanel">
            <?php include(__DIR__ . '/partials/accounts_tab.php'); ?>
        </div>

        <!-- Voucher Types Pane -->
        <div class="tab-pane fade <?= $active_tab === 'types' ? 'show active' : '' ?>" id="pane-types" role="tabpanel">
            <?php include(__DIR__ . '/partials/voucher_types_tab.php'); ?>
        </div>

        <!-- Automated Account Mappings Pane -->
        <div class="tab-pane fade <?= $active_tab === 'mappings' ? 'show active' : '' ?>" id="pane-mappings" role="tabpanel">
            <?php include(__DIR__ . '/partials/mappings_tab.php'); ?>
        </div>

        <!-- Financial Reports Pane -->
        <div class="tab-pane fade <?= $active_tab === 'reports' ? 'show active' : '' ?>" id="pane-reports" role="tabpanel">
            <?php include(__DIR__ . '/partials/reports_tab.php'); ?>
        </div>
    </div>

</div>

<!-- Modals Inclusion -->
<?php include(__DIR__ . '/partials/post_voucher_modal.php'); ?>
<?php include(__DIR__ . '/partials/account_modal.php'); ?>
<?php include(__DIR__ . '/partials/voucher_type_modal.php'); ?>
<?php include(__DIR__ . '/partials/voucher_view_modal.php'); ?>

<!-- Localized Client State & External JS -->
<script nonce="<?= CSP_NONCE ?>">
window.csrfToken = <?= json_encode($csrf_token) ?>;
window.currencySymbol = <?= json_encode($currency) ?>;
window.daybookAccounts = <?= json_encode($accounts, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
window.daybookVoucherTypes = <?= json_encode($voucher_types, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
</script>
<script nonce="<?= CSP_NONCE ?>" src="assets/js/daybook.js?v=<?= time() ?>"></script>

<?php if (!$isAjax): ?>
<?php include __DIR__ . '/../layout/direct_entry_tour_footer.php'; ?>
</body>
</html>
<?php endif; ?>
