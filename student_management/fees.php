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
$set_stmt = $conn->prepare("SELECT * FROM global_attendance_settings WHERE institution_id = ?");
$set_stmt->bind_param("i", $institution_id);
$set_stmt->execute();
$sms_settings = $set_stmt->get_result()->fetch_assoc() ?? [];
$set_stmt->close();

$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
$active_tab = trim($_GET['tab'] ?? 'structures');
$userEmail = $_SESSION['email'] ?? '';
$userId = (int)($_SESSION['user_id'] ?? 0);

// ==========================================
// AJAX ACTION DISPATCHER (POST)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = trim($_POST['action'] ?? '');

    // CSRF Verification
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        header('Content-Type: application/json');
        die(json_encode(['status' => 'error', 'message' => 'Invalid or expired security token. Please refresh.']));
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

        // --- Payroll ---
        case 'get_staff_base_salary':
            $user_id = intval($_POST['user_id'] ?? 0);
            $stmt = $conn->prepare("SELECT base_salary FROM users WHERE id = ? AND institution_id = ?");
            $stmt->bind_param("ii", $user_id, $institution_id);
            $stmt->execute();
            $res = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $response = ['status' => 'success', 'salary' => $res['base_salary'] ?? 0];
            break;

        case 'record_salary':
            $response = $feeService->recordSalary(
                intval($_POST['user_id'] ?? 0),
                intval($_POST['month'] ?? 0),
                intval($_POST['year'] ?? 0),
                floatval($_POST['net_salary'] ?? 0),
                trim($_POST['remarks'] ?? ''),
                $userId,
                $userEmail
            );
            break;

        case 'void_salary':
            $response = $feeService->voidSalary(intval($_POST['id'] ?? 0), $userEmail);
            break;

        // --- Finance Settings ---
        case 'save_settings':
            $enable_sms = isset($_POST['enable_sms']) ? 1 : 0;
            $msg_mode = $_POST['messaging_mode'] ?? 'sms';
            $sms_fees = isset($_POST['enable_sms_fees']) ? 1 : 0;
            $template_fees = trim($_POST['sms_template_fees'] ?? '');
            $late_fee_type = in_array($_POST['late_fee_type'] ?? '', ['fixed', 'percentage']) ? $_POST['late_fee_type'] : 'fixed';
            $late_fee_value = max(0, floatval($_POST['late_fee_value'] ?? 0));
            $grace_days = max(0, intval($_POST['late_fee_grace_days'] ?? 0));
            $bank_acc = trim($_POST['bank_account_info'] ?? '');
            $voucher_notes = trim($_POST['voucher_notes'] ?? '');

            $conn->begin_transaction();
            try {
                $chk = $conn->prepare("SELECT id FROM global_attendance_settings WHERE institution_id = ?");
                $chk->bind_param("i", $institution_id);
                $chk->execute();
                $exists = $chk->get_result()->num_rows > 0;
                $chk->close();

                if ($exists) {
                    $upd = $conn->prepare("UPDATE global_attendance_settings SET enable_sms=?, messaging_mode=?, enable_sms_fees=?, sms_template_fees=?, late_fee_type=?, late_fee_value=?, late_fee_grace_days=?, bank_account_info=?, voucher_notes=? WHERE institution_id=?");
                    $upd->bind_param("isisdsissi", $enable_sms, $msg_mode, $sms_fees, $template_fees, $late_fee_type, $late_fee_value, $grace_days, $bank_acc, $voucher_notes, $institution_id);
                    $upd->execute();
                    $upd->close();
                } else {
                    $ins = $conn->prepare("INSERT INTO global_attendance_settings (institution_id, enable_sms, messaging_mode, enable_sms_fees, sms_template_fees, late_fee_type, late_fee_value, late_fee_grace_days, bank_account_info, voucher_notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $ins->bind_param("iisisdsiss", $institution_id, $enable_sms, $msg_mode, $sms_fees, $template_fees, $late_fee_type, $late_fee_value, $grace_days, $bank_acc, $voucher_notes);
                    $ins->execute();
                    $ins->close();
                }
                $conn->commit();
                $response = ['status' => 'success', 'message' => 'Settings saved successfully.'];
            } catch (Throwable $e) {
                $conn->rollback();
                $response = ['status' => 'error', 'message' => 'Failed to save settings: ' . $e->getMessage()];
            }
            break;
    }

    // CSRF Token Rotation
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $response['new_csrf'] = $_SESSION['csrf_token'];

    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

// CSRF Token Initialization
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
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
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/fees.css?v=<?= getAssetVersion() ?>">
    <link href="https://fonts.googleapis.com/css2?family=Signika:wght@300;400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>
<?php endif; ?>

<?php if (!$isAjax) include('../includes/layout/nav.php'); ?>

<link rel="stylesheet" href="assets/css/fees.css?v=<?= getAssetVersion() ?>">

<div class="finance-container">
<div class="container-fluid px-2 px-md-4 pt-4">

    <!-- Overview Metrics & Chart Partial -->
    <?php include(__DIR__ . '/views/fees/overview_metrics.php'); ?>

    <!-- Tabs Navigation -->
    <ul class="nav nav-pills mb-4 gap-2" id="financeTabs" role="tablist">
        <li class="nav-item">
            <button class="nav-link <?= $active_tab == 'structures' ? 'active' : '' ?> rounded-pill px-4" data-bs-toggle="tab" data-bs-target="#structures">Fee Structures</button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab == 'expenses' ? 'active' : '' ?> rounded-pill px-4" data-bs-toggle="tab" data-bs-target="#expenses">Expenses</button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab == 'salary' ? 'active' : '' ?> rounded-pill px-4" data-bs-toggle="tab" data-bs-target="#salary">Staff Salary</button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab == 'settings' ? 'active' : '' ?> rounded-pill px-4" data-bs-toggle="tab" data-bs-target="#settings">Payment Settings</button>
        </li>
    </ul>

    <div class="tab-content">
        <!-- Fee Plans & Structures Tab -->
        <?php include(__DIR__ . '/views/fees/tab_plans.php'); ?>

        <!-- Expenses Tab -->
        <?php include(__DIR__ . '/views/fees/tab_expenses.php'); ?>

        <!-- Staff Salary Tab -->
        <?php include(__DIR__ . '/views/fees/tab_payroll.php'); ?>

        <!-- Payment Settings Tab -->
        <?php include(__DIR__ . '/views/fees/tab_settings.php'); ?>
    </div>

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

<?php ob_end_flush(); ?>
