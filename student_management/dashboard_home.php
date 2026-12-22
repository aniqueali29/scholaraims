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

requireLogin($_SERVER['REQUEST_URI'] ?? null);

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
    if ($reqView === 'executive') $reqView = 'super_admin';
    if (!empty($capabilities['allowed_views']) && isset($capabilities['allowed_views'][$reqView])) {
        $capabilities['dashboard_view'] = $reqView;
    }
}

if (($capabilities['dashboard_view'] ?? 'none') === 'none') {
    http_response_code(403);
    echo '<div class="alert alert-warning m-4" role="alert">'
        . '<h4 class="alert-heading">Dashboard access not assigned</h4>'
        . '<p class="mb-0">Your account can use its assigned modules, but no dashboard workspace has been granted. Contact a super administrator.</p>'
        . '</div>';
    exit;
}

if ($capabilities['dashboard_view'] === 'faculty') {
    $metrics = DashboardService::getFacultyMetrics($conn, $institution_id, $institution, $user_id, $active_sess);
} elseif ($capabilities['dashboard_view'] === 'finance') {
    $financeMode = trim($_GET['mode'] ?? 'executive');
    if (!in_array($financeMode, ['executive', 'desk'], true)) {
        $financeMode = 'executive';
    }

    $metrics = [
        'currency' => $institution['currency_symbol'] ?? 'Rs.',
        'financeMode' => $financeMode,
    ];

    if ($financeMode === 'desk') {
        $metrics = array_merge($metrics, DashboardService::getFinanceMetrics($conn, $institution_id, $institution));
    } else {
        // The executive and cashier workspaces have independent datasets. Loading
        // only the selected workspace keeps the dashboard request bounded.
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
        if (!checkPermission('fee_report_export')) {
            http_response_code(403);
            exit('Report export permission required.');
        }
        $instName = (string)($institution['name'] ?? ('Institution #' . $institution_id));
        $overviewService->exportFinanceOverviewCsv($filters, $instName);
        exit;
    }

    // Retrieve Executive Rollup Metrics
    $execReport = $overviewService->getFinanceOverviewReport($filters);
    $execTodayCollections = 0.0;
    $execMonthlyTrends = ['labels' => [], 'inflows' => [], 'outflows' => [], 'net' => []];

    // Retrieve Real-time Liquidity & Book Balances
    $cashClosingBalance = 0.0;
    $bankClosingBalance = 0.0;

    // Retrieve Recent General Ledger Vouchers (Limit 10)
    $recentVouchers = $daybookService->getRecentVouchers(10);

    // Merge into $metrics so extract($metrics) unpacks all variables cleanly
    $metrics['execReport']            = $execReport;
    $metrics['execTodayCollections']  = $execTodayCollections;
    $metrics['execMonthlyTrends']     = $execMonthlyTrends;
    $metrics['liquidityReady']        = false;
    $metrics['execDeferred']          = true;
    $metrics['cashClosingBalance']    = $cashClosingBalance;
    $metrics['bankClosingBalance']    = $bankClosingBalance;
    $metrics['recentVouchers']        = $recentVouchers;
    $metrics['financeMode']           = $financeMode;
    $metrics['currentPreset']         = $preset;
    }
} elseif ($capabilities['dashboard_view'] === 'admissions') {
    $metrics = DashboardService::getAdmissionsMetrics($conn, $institution_id, $institution);
} elseif ($capabilities['dashboard_view'] === 'library') {
    require_once('../includes/LibraryService.php');
    $txPage = max(1, (int)($_GET['tx_page'] ?? 1));
    $metrics = [
        'analytics' => LibraryService::getAnalyticsDashboardData($conn, $institution_id, 8, $txPage),
    ];
} else {
    $metrics = DashboardService::getExecutiveAdminMetrics($conn, $institution_id, $institution, $user_role, $user_tech_id);
    if (($capabilities['dashboard_view'] ?? '') === 'super_admin') {
        require_once __DIR__ . '/../includes/ExecutiveOverviewService.php';
        if ($user_id && checkPermission('approve_fee_exemption')) {
            require_once __DIR__ . '/../includes/FeeExemptionService.php';
            $approvalService = new FeeExemptionService($conn, $institution_id, (int)($institution['active_session_id'] ?? 0) ?: null);
            $approvalCounts = $approvalService->getMyApprovalsCounts($user_id, checkPermission('staff_management'));
        }
        $overview = ExecutiveOverviewService::load(
            $conn, $institution_id, (int)($institution['active_session_id'] ?? -1), !empty($capabilities['can_finance'])
        );
    }
}
extract($metrics);

include(__DIR__ . '/views/dashboard/dashboard_home_layout.php');

ob_end_flush();
