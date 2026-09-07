<?php
/**
 * ScholarAIMS - Expense Management Controller & Presentation Orchestrator
 * Decoupled Controller -> Service Layer (FeeService) -> View Partials architecture.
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
require_once('../includes/security.php');
require_once('../includes/url_helpers.php');
require_once('../includes/FeeService.php');

// Canonical Clean URL Enforcement
enforceCleanAppRoute('expense_management.php');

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

$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
$userEmail = $_SESSION['email'] ?? '';
$userId = (int)($_SESSION['user_id'] ?? 0);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// RBAC Permission Check
$can_manage_finance = checkPermission('finance');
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
        echo json_encode([
            'status' => 'error',
            'message' => 'Invalid or expired security token. Please try again.',
            'new_csrf' => $_SESSION['csrf_token'] ?? '',
        ]);
        exit;
    }

    $response = ['status' => 'error', 'message' => 'Invalid action'];

    switch ($action) {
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
    }

    $response['new_csrf'] = $_SESSION['csrf_token'] ?? '';

    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

// ==========================================
// DATA AGGREGATION & VIEW PRESENTATION
// ==========================================
$expenses = $feeService->getExpenses();
$metrics  = $feeService->getExpenseMetrics();
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Expense Management - ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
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

    <!-- Page Header -->
    <?php
    require_once __DIR__ . '/views/layout/page_header.php';
    ob_start();
    ?>
    <button type="button" class="btn btn-primary rounded-pill shadow-sm px-4 py-2 d-inline-flex align-items-center gap-2 text-nowrap" data-fees-action="open-expense-modal">
        <i class="fas fa-plus"></i>
        <span>Record Expense</span>
    </button>
    <?php
    $expenseHeaderActions = ob_get_clean();

    renderPageHeader([
        'icon' => 'ti ti-receipt',
        'title' => 'Expense Management',
        'subtitle' => 'Track institutional operating expenditures, utilities, maintenance, and supplies',
        'actions' => $expenseHeaderActions,
    ]);
    ?>

    <!-- KPI Summary Section -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-lg-4">
            <div class="stat-card card border-0 shadow-sm rounded-4 p-4 bg-white h-100 d-flex flex-column justify-content-center">
                <div class="stat-label text-uppercase text-muted small fw-bold">Total Expenses</div>
                <div class="stat-value text-danger fs-3 fw-bold mt-1"><?php echo $currency; ?> <?php echo number_format($metrics['total_expenses'] ?? 0, 2); ?></div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-4">
            <div class="stat-card card border-0 shadow-sm rounded-4 p-4 bg-white h-100 d-flex flex-column justify-content-center">
                <div class="stat-label text-uppercase text-muted small fw-bold">This Month</div>
                <div class="stat-value text-primary fs-3 fw-bold mt-1"><?php echo $currency; ?> <?php echo number_format($metrics['this_month'] ?? 0, 2); ?></div>
            </div>
        </div>
        <div class="col-sm-12 col-lg-4">
            <div class="stat-card card border-0 shadow-sm rounded-4 p-4 bg-white h-100 d-flex flex-column justify-content-center">
                <div class="stat-label text-uppercase text-muted small fw-bold">Recorded Entries</div>
                <div class="stat-value text-dark fs-3 fw-bold mt-1"><?php echo number_format($metrics['count'] ?? 0); ?></div>
            </div>
        </div>
    </div>

    <!-- Standalone Expenses List -->
    <?php
    $is_standalone = true;
    include __DIR__ . '/views/fees/tab_expenses.php';
    ?>

</div>

<!-- Record Expense Modal -->
<?php include __DIR__ . '/views/fees/modal_expense.php'; ?>

<!-- Client JavaScript -->
<script nonce="<?= CSP_NONCE ?>">
window.INST_CURRENCY_SYMBOL = <?= json_encode(defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'PKR') ?>;
window.INST_CURRENCY_CODE = <?= json_encode(defined('INST_CURRENCY_CODE') ? INST_CURRENCY_CODE : 'PKR') ?>;
window.currentCsrfToken = <?= json_encode($_SESSION['csrf_token'] ?? '') ?>;
window.EXPENSE_ACTION_HUB = 'expense_management.php?ajax=1';
window.EXPENSE_REDIRECT_ROUTE = 'expense_management.php';
</script>
<script nonce="<?= CSP_NONCE ?>" src="assets/js/fees.js?v=<?= time() ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
<?php ob_end_flush(); ?>
