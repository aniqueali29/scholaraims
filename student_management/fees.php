<?php
/**
 * ScholarAIMS - Finance & Fee Management Controller
 * Clean, decoupled controller handling routing, AJAX dispatching, and view orchestration.
 */

ob_start();

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');

if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl());
    exit;
}

require_once('../includes/app_context.php');
require_once('../includes/database_rate_limiter.php'); 
require_once('../includes/student_security_helpers.php'); 
require_once('../includes/FeeService.php'); 

$rateLimiter = new DatabaseRateLimiter($conn);
$securityHelper = new SecurityHelper($conn);
$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$active_session_id = !empty($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;

// Timezone Setup
$inst_tz_name = $institution['timezone'] ?? 'Asia/Karachi';
try {
    $inst_tz = new DateTimeZone($inst_tz_name);
} catch (Throwable $e) {
    $inst_tz = new DateTimeZone('Asia/Karachi');
    error_log("Invalid Timezone for Inst ID $institution_id: $inst_tz_name");
}

// Instantiate Service Layer
$feeService = new FeeService($conn, $institution_id, $active_session_id, $inst_tz);

// Global Attendance / Finance Settings
$sms_settings = $feeService->getFinanceSettings();

$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
if (isset($_GET['tab']) && $_GET['tab'] === 'settings') {
    $redirectRoute = function_exists('getCleanModuleRoute') ? getCleanModuleRoute('finance_settings') : 'finance_settings.php';
    header("Location: " . $redirectRoute . "?tab=voucher_bank", true, 302);
    exit;
}

$active_tab = trim($_GET['tab'] ?? 'structures');
if (!in_array($active_tab, ['structures', 'expenses', 'bank_scroll'], true)) {
    $active_tab = 'structures';
}
$userEmail = $_SESSION['email'] ?? '';
$userId = (int)($_SESSION['user_id'] ?? 0);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// RBAC Permission Check
$can_manage_finance = checkPermission('finance') || checkPermission('fee_invoices');
if (!$can_manage_finance) {
    if ($isAjax || ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']))) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized access. Finance permission required.']);
        exit;
    }
    header("Location: index.php?error=unauthorized");
    exit;
}

// ==========================================
// AJAX ACTION DISPATCHER (POST)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = trim($_POST['action'] ?? '');

    // CSRF Verification
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        header('Content-Type: application/json');
        die(json_encode([
            'status' => 'error',
            'message' => 'Invalid or expired security token. Please try again.',
            'new_csrf' => $_SESSION['csrf_token'] ?? '',
        ]));
    }

    // Rate Limiting on search & lookup
    if (in_array($action, ['find_invoice_by_ref', 'search_students'])) {
        $ip_hash = md5($_SERVER['REMOTE_ADDR'] ?? '');
        $limit_check = $rateLimiter->check($ip_hash, 'fees_' . $action, 60, 60);
        if (!$limit_check['allowed']) {
            header('Content-Type: application/json');
            die(json_encode(['status' => 'error', 'message' => 'Too many requests. Please wait a minute.']));
        }
    }

    $response = ['status' => 'error', 'message' => 'Invalid action'];

    switch ($action) {
        // --- Structures & Quick Fee Types ---
        case 'save_structure':
            $dt_parts = explode('_', $_POST['department_technology'] ?? '');
            $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
            $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;
            $response = $feeService->saveStructure(
                trim($_POST['title'] ?? ''),
                floatval($_POST['amount'] ?? 0),
                $_POST['frequency'] ?? 'monthly',
                $_POST['class_name'] ?? null,
                $dept_id,
                $tech_id,
                $userEmail
            );
            break;

        case 'update_structure':
            $dt_parts = explode('_', $_POST['department_technology'] ?? '');
            $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
            $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;
            $response = $feeService->updateStructure(
                intval($_POST['id'] ?? 0),
                trim($_POST['title'] ?? ''),
                floatval($_POST['amount'] ?? 0),
                $_POST['frequency'] ?? 'monthly',
                trim($_POST['category'] ?? 'General'),
                trim($_POST['description'] ?? ''),
                $_POST['class_name'] ?? null,
                $dept_id,
                $tech_id,
                $userEmail
            );
            break;

        case 'delete_structure':
            $response = $feeService->deleteStructure(intval($_POST['id'] ?? 0), $userEmail);
            break;

        case 'toggle_structure':
            $response = $feeService->toggleStructure(intval($_POST['id'] ?? 0));
            break;

        // --- Fee Plans ---
        case 'save_plan':
            $dt_parts = explode('_', $_POST['department_technology'] ?? '');
            $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
            $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;
            $response = $feeService->savePlan(
                intval($_POST['plan_id'] ?? 0),
                trim($_POST['name'] ?? ''),
                $_POST['plan_type'] ?? 'custom',
                trim($_POST['description'] ?? ''),
                trim($_POST['applies_to_class'] ?? '') ?: null,
                $dept_id,
                $tech_id,
                !empty($_POST['plan_session_id']) ? intval($_POST['plan_session_id']) : null,
                $_POST['item_label'] ?? [],
                $_POST['item_amount'] ?? [],
                $_POST['item_notes'] ?? [],
                $_POST['item_mandatory'] ?? [],
                $userEmail
            );
            break;

        case 'get_plan_details':
            $response = $feeService->getPlanDetails(intval($_POST['id'] ?? 0));
            break;

        case 'delete_plan':
            $response = $feeService->deletePlan(intval($_POST['id'] ?? 0), $userEmail);
            break;

        case 'clone_fee_plan':
            $response = $feeService->clonePlan(
                intval($_POST['source_id'] ?? 0),
                intval($_POST['target_session_id'] ?? 0),
                trim($_POST['new_name'] ?? ''),
                $userEmail
            );
            break;

        // --- Invoicing & Payments ---
        case 'create_invoice':
            $response = $feeService->createInvoice(
                intval($_POST['student_id'] ?? 0),
                trim($_POST['title'] ?? ''),
                floatval($_POST['amount'] ?? 0),
                $_POST['due_date'] ?? date('Y-m-d'),
                !empty($_POST['fee_plan_id']) ? intval($_POST['fee_plan_id']) : null,
                $userId,
                $userEmail,
                $institution,
                $sms_settings
            );
            break;

        case 'record_payment':
            $response = $feeService->recordPayment(
                intval($_POST['invoice_id'] ?? 0),
                floatval($_POST['amount'] ?? 0),
                $_POST['method'] ?? 'cash',
                $userId,
                $userEmail,
                $institution
            );
            break;

        case 'void_payment':
            $response = $feeService->voidPayment(intval($_POST['payment_id'] ?? 0), $userEmail);
            break;

        case 'find_invoice_by_ref':
            $response = $feeService->findInvoiceByRef(trim($_POST['ref'] ?? ''));
            break;

        case 'search_students':
            $response = [
                'status' => 'success',
                'students' => $feeService->searchStudents(trim($_POST['q'] ?? '')),
            ];
            break;

        case 'get_student_ledger':
            $response = $feeService->getStudentLedger(intval($_POST['student_id'] ?? 0));
            break;

        case 'get_bulk_student_count':
            $dt_parts = explode('_', $_POST['target_dept_tech'] ?? '');
            $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
            $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;
            $count = $feeService->getBulkStudentCount($_POST['target_class'] ?? 'All', $dept_id, $tech_id);
            header('Content-Type: application/json');
            echo json_encode(['status' => 'success', 'count' => $count]);
            exit;

        case 'get_fee_plan_details':
            $response = $feeService->getFeePlanDetails(intval($_POST['plan_id'] ?? 0));
            break;

        case 'bulk_generate':
            $dt_parts = explode('_', $_POST['target_dept_tech'] ?? '');
            $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
            $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;
            $response = $feeService->bulkGenerateInvoices(
                $_POST['billing_mode'] ?? 'auto',
                !empty($_POST['fee_plan_id']) ? intval($_POST['fee_plan_id']) : null,
                !empty($_POST['structure_id']) ? intval($_POST['structure_id']) : null,
                floatval($_POST['custom_amount'] ?? 0),
                $_POST['target_class'] ?? 'All',
                $dept_id,
                $tech_id,
                trim($_POST['due_date'] ?? ''),
                $userId,
                $userEmail,
                $institution,
                $sms_settings
            );
            break;

        case 'delete_invoice':
            $response = $feeService->deleteInvoice(intval($_POST['id'] ?? 0), $userId, $userEmail);
            break;

        case 'bulk_delete_invoices':
            $response = $feeService->bulkDeleteInvoices($_POST['ids'] ?? [], $userId, $userEmail);
            break;

        case 'bulk_mark_paid':
            $response = $feeService->bulkMarkPaid($_POST['ids'] ?? [], $userId, $userEmail, $institution);
            break;

        case 'bulk_get_tokens':
            $response = $feeService->bulkGetTokens($_POST['ids'] ?? []);
            break;

        case 'resend_invoice_email':
            $response = $feeService->resendInvoiceEmail(intval($_POST['id'] ?? 0), $institution);
            break;

        case 'resend_invoice_sms':
            $response = $feeService->resendInvoiceSMS(intval($_POST['id'] ?? 0), $institution, $sms_settings);
            break;

        case 'apply_discount':
            $response = $feeService->applyDiscount(
                intval($_POST['invoice_id'] ?? 0),
                floatval($_POST['discount_amount'] ?? 0),
                trim($_POST['discount_reason'] ?? $_POST['reason'] ?? ''),
                $userEmail
            );
            break;

        case 'split_invoice':
            $response = $feeService->splitInvoice(
                intval($_POST['invoice_id'] ?? 0),
                intval($_POST['parts'] ?? 2),
                $_POST['due_dates'] ?? [],
                $userEmail
            );
            break;

        case 'scan_late_fees':
            $response = $feeService->scanLateFees();
            break;

        case 'apply_late_fees':
            $response = $feeService->applyLateFees($userId, $userEmail, $sms_settings);
            break;

        case 'export_invoices':
            $feeService->exportInvoicesCsv($_POST);
            exit;

        // --- Expenses ---
        case 'add_expense':
            $response = $feeService->addExpense(
                trim($_POST['title'] ?? ''),
                substr(strip_tags(trim($_POST['category'] ?? 'General')), 0, 100),
                floatval($_POST['amount'] ?? 0),
                $_POST['expense_date'] ?? date('Y-m-d'),
                trim($_POST['description'] ?? ''),
                $userId,
                $userEmail
            );
            break;

        case 'delete_expense':
            $response = $feeService->deleteExpense(intval($_POST['id'] ?? 0), $userEmail);
            break;

        // --- Finance Settings ---
        case 'save_settings':
            $response = $feeService->saveFinanceSettings($_POST);
            break;

        // --- Bank Scroll Reconciliation ---
        case 'upload_bank_scroll':
            $bankName = trim($_POST['bank_name'] ?? '') ?: null;
            $statementDate = trim($_POST['statement_date'] ?? '') ?: null;
            if (!isset($_FILES['scroll_file'])) {
                $response = ['status' => 'error', 'message' => 'Please select a CSV file to upload.'];
            } else {
                $response = $feeService->uploadBankScroll($_FILES['scroll_file'], $userId, $bankName, $statementDate);
            }
            break;

        case 'get_bank_scroll_batches':
            $limit = intval($_POST['limit'] ?? 20);
            $offset = intval($_POST['offset'] ?? 0);
            $data = $feeService->getBankScrollBatches($limit, $offset);
            $response = ['status' => 'success', 'data' => $data];
            break;

        case 'get_bank_scroll_batch_rows':
            $batchId = intval($_POST['batch_id'] ?? 0);
            $statusFilter = !empty($_POST['status']) ? trim($_POST['status']) : null;
            $batch = $feeService->getBankScrollBatchDetails($batchId);
            if (!$batch) {
                $response = ['status' => 'error', 'message' => 'Batch not found'];
            } else {
                $rows = $feeService->getBankScrollBatchRows($batchId, $statusFilter);
                $response = ['status' => 'success', 'batch' => $batch, 'rows' => $rows];
            }
            break;

        case 'post_bank_scroll_rows':
            $batchId = intval($_POST['batch_id'] ?? 0);
            $rowIds = !empty($_POST['row_ids']) && is_array($_POST['row_ids']) ? $_POST['row_ids'] : [];
            $response = $feeService->postBankScrollRows($batchId, $rowIds, $userId, $userEmail, $institution);
            break;

        case 'export_bank_scroll_exceptions':
            $batchId = intval($_POST['batch_id'] ?? 0);
            $csv = $feeService->exportBankScrollExceptions($batchId);
            if ($csv === null) {
                $response = ['status' => 'error', 'message' => 'Batch not found.'];
                break;
            }
            header('Content-Type: text/csv');
            header('Content-Disposition: attachment; filename="bank_scroll_exceptions_batch_' . $batchId . '.csv"');
            echo $csv;
            exit;
    }

    $response['new_csrf'] = $_SESSION['csrf_token'] ?? '';

    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

// ==========================================
// DATA AGGREGATION & VIEW PRESENTATION
// ==========================================
$f_sess = trim($_GET['session'] ?? 'all');
$dashboardData = $feeService->getDashboardData($f_sess, $active_tab);

$structures         = $dashboardData['structures'];
$fee_plans          = $dashboardData['fee_plans'];
$sessions           = $dashboardData['sessions'];
$departments        = $dashboardData['departments'];
$class_list         = $dashboardData['class_list'];
$expenses           = $dashboardData['expenses'];
$staff_list         = $dashboardData['staff_list'];
$payroll_history    = $dashboardData['payroll_history'];
$sal_stats          = $dashboardData['sal_stats'];
$months             = $dashboardData['months'];
$billed_data        = $dashboardData['billed_data'];
$collected_data     = $dashboardData['collected_data'];
$expense_chart_data = $dashboardData['expense_chart_data'];
$stats              = $dashboardData['stats'];

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Finance &amp; Fees - ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <script src="assets/vendors/chart.js/chart.umd.js"></script>
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time() ?>">
    <link rel="stylesheet" href="assets/css/fees.css?v=<?= getAssetVersion() ?>">
</head>
<body>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time() ?>">
    <link rel="stylesheet" href="assets/css/fees.css?v=<?= getAssetVersion() ?>">
<?php endif; ?>

<?php if (!$isAjax) include('../includes/layout/nav.php'); ?>

<div class="sa-module-page finance-container">

    <!-- Overview Metrics & Chart Partial -->
    <?php include(__DIR__ . '/views/fees/overview_metrics.php'); ?>

    <!-- Tabs Navigation -->
    <ul class="nav nav-pills mb-4 payroll-tabbar finance-tabbar" id="financeTabs" role="tablist">
        <li class="nav-item">
            <button class="nav-link <?= $active_tab == 'structures' ? 'active' : '' ?> rounded-pill px-4" data-bs-toggle="tab" data-bs-target="#structures">
                <i class="fas fa-layer-group me-2"></i>Fee Structures
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab == 'expenses' ? 'active' : '' ?> rounded-pill px-4" data-bs-toggle="tab" data-bs-target="#expenses">
                <i class="fas fa-receipt me-2"></i>Expenses
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab == 'bank_scroll' ? 'active' : '' ?> rounded-pill px-4" data-bs-toggle="tab" data-bs-target="#bank_scroll">
                <i class="fas fa-university me-2"></i>Bank Scroll
            </button>
        </li>
    </ul>

    <div class="tab-content">
        <!-- Fee Plans & Structures Tab -->
        <?php include(__DIR__ . '/views/fees/tab_plans.php'); ?>

        <!-- Expenses Tab -->
        <?php include(__DIR__ . '/views/fees/tab_expenses.php'); ?>

        <!-- Bank Scroll Reconciliation Tab -->
        <?php if (file_exists(__DIR__ . '/views/fees/tab_bank_scroll.php')) include(__DIR__ . '/views/fees/tab_bank_scroll.php'); ?>
    </div>

</div>

<!-- Modals Partial -->
<?php include(__DIR__ . '/views/fees/modals.php'); ?>

<!-- Externalized Client JavaScript -->
<script nonce="<?= CSP_NONCE ?>">
window.INST_CURRENCY_SYMBOL = <?= json_encode(defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'PKR') ?>;
window.INST_CURRENCY_CODE = <?= json_encode(defined('INST_CURRENCY_CODE') ? INST_CURRENCY_CODE : 'PKR') ?>;
window.currentCsrfToken = <?= json_encode($_SESSION['csrf_token'] ?? '') ?>;
</script>
<script nonce="<?= CSP_NONCE ?>" src="assets/js/fees.js?v=<?= time() ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
<?php ob_end_flush(); ?>
