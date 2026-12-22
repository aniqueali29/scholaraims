<?php
/**
 * ScholarAIMS - Finance Settings Main Layout Shell
 */
defined('APP_SECURE') or define('APP_SECURE', true);
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finance Settings &amp; Policies — ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/ui_typography.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/ui_components.css?v=<?= getAssetVersion() ?>">
    <?php include __DIR__ . '/../layout/direct_entry_tour_head.php'; ?>
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time() ?>">
    <link rel="stylesheet" href="assets/css/fees.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/finance_settings.css?v=<?= file_exists('assets/css/finance_settings.css') ? filemtime('assets/css/finance_settings.css') : time() ?>">
</head>
<body>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time() ?>">
    <link rel="stylesheet" href="assets/css/fees.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/finance_settings.css?v=<?= file_exists('assets/css/finance_settings.css') ? filemtime('assets/css/finance_settings.css') : time() ?>">
<?php endif; ?>

<?php if (!$isAjax) include(__DIR__ . '/../../../includes/layout/nav.php'); ?>

<link rel="stylesheet" href="assets/css/finance_workspace.css?v=<?= filemtime(__DIR__ . '/../../assets/css/finance_workspace.css') ?>">
<div class="sa-module-page finance-workspace finance-settings-container">

    <?php
    require_once __DIR__ . '/../layout/page_header.php';
    renderPageHeader([
        'icon' => 'ti ti-settings',
        'title' => 'Finance settings',
        'subtitle' => 'Set banking details, challan layouts, due dates and payroll rules.',
    ]);
    ?>

    <!-- Navigation Pills Bar -->
    <ul class="nav nav-pills mb-4 payroll-tabbar finance-tabbar sa-pill-tabbar" id="financeSettingsTabs" role="tablist">
        <li class="nav-item">
            <button class="nav-link <?= $active_tab === 'voucher_bank' ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#tab-voucher-bank" data-tab-name="voucher_bank" type="button" role="tab">
                <i class="fas fa-university me-2"></i>Voucher &amp; Bank
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab === 'challan_print' ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#tab-challan-print" data-tab-name="challan_print" type="button" role="tab">
                <i class="fas fa-print me-2"></i>Challan &amp; Print
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab === 'due_date_defaults' ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#tab-due-date-defaults" data-tab-name="due_date_defaults" type="button" role="tab">
                <i class="fas fa-calendar-check me-2"></i>Due Dates
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab === 'accounting_period' ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#tab-accounting-period" data-tab-name="accounting_period" type="button" role="tab">
                <i class="fas fa-lock me-2"></i>Period Lock
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab === 'salary_policy' ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#tab-salary-policy" data-tab-name="salary_policy" type="button" role="tab">
                <i class="fas fa-sliders-h me-2"></i>Salary &amp; Deductions
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab === 'tax_statutory' ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#tab-tax-statutory" data-tab-name="tax_statutory" type="button" role="tab">
                <i class="fas fa-file-invoice-dollar me-2"></i>Tax &amp; Statutory
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab === 'eobi_policy' ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#tab-eobi-policy" data-tab-name="eobi_policy" type="button" role="tab">
                <i class="fas fa-receipt me-2"></i>EOBI Policies
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab === 'data_import' ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#tab-data-import" data-tab-name="data_import" type="button" role="tab">
                <i class="fas fa-file-csv me-2"></i>Data Import
            </button>
        </li>
    </ul>

    <!-- Tab Panes -->
    <div class="tab-content" id="financeSettingsTabsContent">
        <?php include(__DIR__ . '/partials/tab_voucher_bank.php'); ?>
        <?php include(__DIR__ . '/partials/tab_challan_print.php'); ?>
        <?php include(__DIR__ . '/partials/tab_due_date_defaults.php'); ?>
        <?php include(__DIR__ . '/partials/tab_accounting_period.php'); ?>
        <?php include(__DIR__ . '/partials/tab_salary_policy.php'); ?>
        <?php include(__DIR__ . '/partials/tab_tax_statutory.php'); ?>
        <?php include(__DIR__ . '/partials/tab_eobi.php'); ?>
        <?php include(__DIR__ . '/partials/tab_data_import.php'); ?>
    </div>

</div>

<!-- Modal Partials -->
<?php include(__DIR__ . '/partials/modals.php'); ?>

<script nonce="<?= CSP_NONCE ?>">
window.currentCsrfToken = <?= json_encode($_SESSION['csrf_token'] ?? '') ?>;
window.csrfToken = window.currentCsrfToken;
window.INST_CURRENCY_SYMBOL = <?= json_encode(defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.') ?>;
</script>
<script nonce="<?= CSP_NONCE ?>" src="assets/js/finance_settings.js?v=<?= time() ?>"></script>

<?php if (!$isAjax): ?>
<?php include __DIR__ . '/../layout/direct_entry_tour_footer.php'; ?>
</body>
</html>
<?php endif; ?>
