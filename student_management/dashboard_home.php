<?php
/**
 * ScholarAIMS - Executive Analytics Dashboard Controller
 * Thin orchestrator controller delegating to DashboardService & Dashboard Layout.
 */

ob_start();

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/security.php');
require_once('../includes/DashboardService.php');

// Enforce License Check
LicenseHelper::enforce();

if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

if (isset($_SESSION['role']) && $_SESSION['role'] === 'student' && !empty($_SESSION['student_id'])) {
    header("Location: student_portal.php");
    exit;
}

$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

if (!$isAjax && !defined('APP_SHELL_LOADED')) {
    header("Location: index.php?module=dashboard_home.php");
    exit;
}

// Security Check: Institution Approval
$check = checkInstitutionApproval($conn);
if (!$check['approved']) {
    echo '<div class="alert alert-warning m-4" role="alert">
            <h4 class="alert-heading"><i class="fas fa-clock me-2"></i>Account Pending</h4>
            <p>' . htmlspecialchars($check['message']) . '</p>
          </div>';
    exit;
}

$institution    = $check['institution'];
$institution_id = (int)$institution['id'];
$user_role      = $_SESSION['role'] ?? '';
$user_tech_id   = (int)($_SESSION['technology_id'] ?? 0);

// Resolve Capabilities & Fetch Dashboard Metrics via Service Layer
$capabilities = DashboardService::resolveDashboardCapabilities($_SESSION, $institution);
$user_id      = (int)($_SESSION['user_id'] ?? 0);
$active_sess  = (int)($institution['active_session_id'] ?? -1);
$needs_initial_setup = !empty($capabilities['is_admin'])
    && DashboardService::needsInitialSetup($conn, $institution_id);

// Access-controlled view switcher support with fail-closed validation
if (!empty($_GET['view'])) {
    $reqView = strtolower(trim((string)$_GET['view']));
    if ($reqView === 'executive') $reqView = 'institution_admin';
    if (!empty($capabilities['allowed_views']) && isset($capabilities['allowed_views'][$reqView])) {
        $capabilities['dashboard_view'] = $reqView;
    }
}

if ($capabilities['dashboard_view'] === 'faculty') {
    $metrics = DashboardService::getFacultyMetrics($conn, $institution_id, $institution, $user_id, $active_sess);
} elseif ($capabilities['dashboard_view'] === 'finance') {
    $metrics = DashboardService::getFinanceMetrics($conn, $institution_id, $institution);

    // Instantiate Executive Overview Services for Two-Mode Finance Dashboard
    require_once('../includes/FinanceOverviewService.php');
    require_once('../includes/DaybookService.php');

    $inst_tz_name = $institution['timezone'] ?? 'Asia/Karachi';
    try {
        $inst_tz = new DateTimeZone($inst_tz_name);
    } catch (Throwable $e) {
        $inst_tz = new DateTimeZone('Asia/Karachi');
    }

    $activeSessionId = $active_sess > 0 ? $active_sess : null;
    $overviewService = new FinanceOverviewService($conn, $institution_id, $activeSessionId, $inst_tz);
    $daybookService  = new DaybookService($conn, $institution_id);

    // Executive Filters & Preset Support
    $preset = trim($_GET['preset'] ?? 'this_month');
    $startDate = trim($_GET['start_date'] ?? '');
    $endDate = trim($_GET['end_date'] ?? '');
    $validPresets = ['today', 'this_week', 'this_month', 'last_month', 'this_year', 'all', 'custom'];
    if (!in_array($preset, $validPresets, true)) {
        $preset = 'this_month';
    }

    $filters = [
        'preset'     => $preset,
        'start_date' => $startDate,
        'end_date'   => $endDate,
        'session_id' => $activeSessionId
    ];

    // Handle CSV Rollup Export
    if (isset($_GET['action']) && $_GET['action'] === 'export_finance_rollup') {
        $instName = (string)($institution['name'] ?? ('Institution #' . $institution_id));
        $overviewService->exportFinanceOverviewCsv($filters, $instName);
        exit;
    }

    // Retrieve Executive Rollup Metrics
    $execReport = $overviewService->getFinanceOverviewReport($filters);
    $execTodayCollections = $overviewService->getTodayFeeCollections();
    $execMonthlyTrends = $overviewService->getMonthlyFinancialTrends(6);

    // Retrieve Real-time Liquidity & Book Balances
    $cashBook = $daybookService->getCashBook();
    $bankBook = $daybookService->getBankBook();
    $cashClosingBalance = (float)($cashBook['closing_balance'] ?? 0.0);
    $bankClosingBalance = (float)($bankBook['closing_balance'] ?? 0.0);

    // Retrieve Recent General Ledger Vouchers (Limit 10)
    $recentVouchers = $daybookService->getRecentVouchers(10);

    // Resolve Initial Finance Mode: executive vs desk
    $financeMode = trim($_GET['mode'] ?? 'executive');
    if (!in_array($financeMode, ['executive', 'desk'], true)) {
        $financeMode = 'executive';
    }

    // Merge into $metrics so extract($metrics) unpacks all variables cleanly
    $metrics['execReport']            = $execReport;
    $metrics['execTodayCollections']  = $execTodayCollections;
    $metrics['execMonthlyTrends']     = $execMonthlyTrends;
    $metrics['cashBook']              = $cashBook;
    $metrics['bankBook']              = $bankBook;
    $metrics['cashClosingBalance']    = $cashClosingBalance;
    $metrics['bankClosingBalance']    = $bankClosingBalance;
    $metrics['recentVouchers']        = $recentVouchers;
    $metrics['financeMode']           = $financeMode;
    $metrics['currentPreset']         = $preset;
} elseif ($capabilities['dashboard_view'] === 'admissions') {
    $metrics = DashboardService::getAdmissionsMetrics($conn, $institution_id, $institution);
} else {
    $metrics = DashboardService::getExecutiveAdminMetrics($conn, $institution_id, $institution, $user_role, $user_tech_id);
}
extract($metrics);

include(__DIR__ . '/views/dashboard/dashboard_home_layout.php');

ob_end_flush();
