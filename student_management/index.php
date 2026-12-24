<?php
/**
 * ScholarAIMS - Main Application SPA Wrapper Controller
 * Refactored Orchestrator Controller (Step 87)
 */

$requestedPage = str_replace('-', '_', strtolower(basename((string)($_GET['module'] ?? ''))));
if (in_array($requestedPage, ['exam_results','exam_results.php','exam_results_ajax','exam_results_ajax.php'], true)) {
    require __DIR__ . '/exam_results.php';
}

ob_start();
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/license_helper.php';
require_once __DIR__ . '/../includes/DashboardService.php';
require_once __DIR__ . '/../includes/BackupService.php';


// REQUIRE LOGIN
requireLogin($_SERVER['REQUEST_URI'] ?? null);

// Return the legacy rollup through the finance controller before SPA redirects.
if (in_array($requestedPage, ['finance_dashboard', 'finance_dashboard.php'], true)
    && ($_GET['action'] ?? '') === 'export_finance_rollup') {
    require __DIR__ . '/finance_dashboard.php';
    exit;
}

// Direct standalone printable slips escape hatch: render direct printable document without app shell
if (isset($_GET['action']) && $_GET['action'] === 'print_slips') {
  require __DIR__ . '/student_credential_settings.php';
  exit;
}

// Enforce Canonical Clean Routes for direct browser visits to student_management folder/index.php
$rawUriPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';
if (PHP_SAPI !== 'cli' && empty($_GET['ajax']) && (!isset($_SERVER['HTTP_X_REQUESTED_WITH']) || strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) !== 'xmlhttprequest')) {
  // Legacy settings tab redirection
  if (isset($_GET['tab']) && $_GET['tab'] === 'settings') {
    $reqMod = basename($_GET['module'] ?? '');
    if (in_array($reqMod, ['fees.php', 'fees'], true)) {
      header('Location: ' . getAppBaseUrl() . 'finance-settings?tab=voucher_bank', true, 302);
      exit;
    }
    if (in_array($reqMod, ['payroll.php', 'payroll'], true)) {
      header('Location: ' . getAppBaseUrl() . 'finance-settings?tab=salary_policy', true, 302);
      exit;
    }
  }
  // Legacy expenses tab redirection
  if (isset($_GET['tab']) && $_GET['tab'] === 'expenses') {
    $reqMod = basename($_GET['module'] ?? '');
    if (in_array($reqMod, ['fees.php', 'fees'], true)) {
      header('Location: ' . getAppBaseUrl() . 'expense-management', true, 302);
      exit;
    }
  }
  // Legacy bank_scroll tab redirection -> dedicated reconciliation workspace
  if (isset($_GET['tab']) && $_GET['tab'] === 'bank_scroll') {
    $reqMod = basename($_GET['module'] ?? '');
    if (empty($reqMod) || in_array($reqMod, ['fees.php', 'fees', 'fee_invoices.php', 'fee_invoices'], true)) {
      header('Location: ' . getAppBaseUrl() . 'bank-reconciliation', true, 302);
      exit;
    }
  }
  // Legacy finance-dashboard redirection
  $reqMod = basename($_GET['module'] ?? '');
  if (in_array($reqMod, ['finance_dashboard.php', 'finance_dashboard'], true)) {
    $cleanQuery = $_GET;
    unset($cleanQuery['module']);
    $cleanQuery['view'] = 'finance';
    if (empty($cleanQuery['mode'])) {
      $cleanQuery['mode'] = 'executive';
    }
    $qs = '?' . http_build_query($cleanQuery);
    header('Location: ' . getAppBaseUrl() . 'dashboard' . $qs, true, 302);
    exit;
  }
  // Redirect standalone fee report slugs (e.g. /daily-cash) to canonical /fee-reports/{slug}
  $reqSlug = preg_replace('/\.php$/i', '', $reqMod);
  if (!empty($reqSlug) && $reqSlug !== 'fee_reports' && $reqSlug !== 'fee-reports' && $reqSlug !== 'overview' && $reqSlug !== 'rollup') {
    require_once __DIR__ . '/../includes/FeeReportService.php';
    $canonFeeReport = FeeReportService::resolveReportSlug($reqSlug);
    if ($canonFeeReport) {
      $cleanQuery = $_GET;
      unset($cleanQuery['module']);
      $qs = !empty($cleanQuery) ? '?' . http_build_query($cleanQuery) : '';
      header('Location: ' . getAppBaseUrl() . 'fee-reports/' . $canonFeeReport . $qs, true, 301);
      exit;
    }
  }
  if (str_contains($rawUriPath, '/student_management/') || str_ends_with($rawUriPath, '/student_management')) {
    $mod = trim($_GET['module'] ?? 'dashboard_home.php');
    $route = getCleanModuleRoute($mod);
    $cleanQuery = $_GET;
    unset($cleanQuery['module'], $cleanQuery['ajax'], $cleanQuery['activated'], $cleanQuery['sync_license'], $cleanQuery['sync']);
    if (str_starts_with($route, 'fee-reports/')) {
      unset($cleanQuery['report']);
    }
    $qs = !empty($cleanQuery) ? '?' . http_build_query($cleanQuery) : '';
    header('Location: ' . getAppBaseUrl() . $route . $qs, true, 302);
    exit;
  }
}

$transientKeys = ['activated', 'sync_license', 'sync'];
$hasTransientQuery = false;
foreach ($transientKeys as $key) {
  if (isset($_GET[$key])) {
    $hasTransientQuery = true;
    unset($_GET[$key]);
  }
}
if ($hasTransientQuery && empty($_GET['ajax'])) {
  $cleanQuery = http_build_query($_GET);
  $cleanTarget = '../dashboard' . ($cleanQuery !== '' ? '?' . $cleanQuery : '');
  header('Location: ' . $cleanTarget);
  exit;
}

// Redirect Students to their own dashboard
if (isset($_SESSION['role']) && $_SESSION['role'] === 'student') {
  header("Location: student_portal.php");
  exit;
}

// Send examination-only accounts to their assigned dashboard instead of the
// generic dashboard, which intentionally requires a standard dashboard grant.
$requestedLandingModule = basename(trim((string)($_GET['module'] ?? 'dashboard_home.php')));
$isGenericDashboardLanding = in_array($requestedLandingModule, ['dashboard_home', 'dashboard_home.php'], true);
$hasStandardDashboard = checkPermission('dashboard_executive')
  || checkPermission('dashboard_faculty')
  || checkPermission('dashboard_finance')
  || checkPermission('dashboard_admissions')
  || checkPermission('library')
  || checkPermission('library_analytics');
$isAjaxRequest = !empty($_GET['ajax'])
  || (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])
    && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

if ($isGenericDashboardLanding && !$isAjaxRequest && !$hasStandardDashboard) {
  if (checkPermission('dashboard_examinations')) {
    header('Location: ' . getAppBaseUrl() . 'examination-dashboard', true, 302);
    exit;
  }
  if (checkPermission('exam_students')) {
    header('Location: ' . getAppBaseUrl() . 'students?context=examination', true, 302);
    exit;
  }
  if (empty($_SESSION['impersonation']) &&
      (checkPermission('academic_policy_view') || checkPermission('exam_marks_enter'))) {
    header('Location: ' . getAppBaseUrl() . 'academic-policies', true, 302);
    exit;
  }
}

// Fail closed when a clean URL resolves to a module controller that does not exist.
// Without this guard, student_management/.htaccess rewrites the missing AJAX target
// back to this shell and the application recursively renders itself inside #module-content.
$requestedModule = trim((string)($_GET['module'] ?? ''));
$routeNotFound = false;
if ($requestedModule !== '') {
  $normalizedModule = str_replace('\\', '/', $requestedModule);
  $normalizedModule = preg_replace('/\.php$/i', '', $normalizedModule) ?? '';
  $normalizedModule = str_replace('-', '_', $normalizedModule);

  $validModuleName = preg_match('#^[a-zA-Z0-9_]+(?:/[a-zA-Z0-9_]+)*$#', $normalizedModule) === 1;
  $modulePath = $validModuleName ? realpath(__DIR__ . '/' . $normalizedModule . '.php') : false;
  $moduleRoot = realpath(__DIR__);
  $routeNotFound = $modulePath === false
    || $moduleRoot === false
    || !str_starts_with($modulePath, $moduleRoot . DIRECTORY_SEPARATOR);

  if ($routeNotFound) {
    http_response_code(404);
    $isAjaxRequest = !empty($_GET['ajax'])
      || (isset($_SERVER['HTTP_X_REQUESTED_WITH'])
        && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

    if ($isAjaxRequest) {
      header('Content-Type: application/json; charset=utf-8');
      echo json_encode([
        'status' => 'not_found',
        'message' => 'The requested page could not be found.',
      ]);
      exit;
    }
  }
}

// OAuth callbacks need a real browser navigation, not the SPA module loader.
$requestPath = trim(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '', '/');
$lastPathPart = basename($requestPath);
$backupOauthAction = $_GET['action'] ?? null;
if ($lastPathPart === 'connect-gdrive') {
  $backupOauthAction = 'connect_gdrive';
} elseif ($lastPathPart === 'gdrive-callback') {
  $backupOauthAction = 'gdrive_callback';
}
if ($backupOauthAction && in_array($backupOauthAction, ['connect_gdrive', 'gdrive_callback'], true)) {
  $backupAllowedRoles = ['super_admin'];
  if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], $backupAllowedRoles, true)) {
    http_response_code(403);
    exit('Access denied.');
  }
  if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
  }
  BackupService::handleAction($conn, (string)$backupOauthAction, array_merge($_GET, $_POST), [
    'csrf_token'     => $_SESSION['csrf_token'],
    'institution_id' => (int)($_SESSION['institution_id'] ?? 0),
    'email'          => (string)($_SESSION['email'] ?? '')
  ]);
}

// CHECK INSTITUTION APPROVAL
$institution = requireInstitutionApproval($conn, 'institution_register.php');

// Ensure CSRF token exists
generateCSRFToken();

// Fetch App Shell Data & Resolve Avatars via Service Layer
$shellData = DashboardService::getAppShellData($conn, $_SESSION, $institution);
extract($shellData);
require_once __DIR__ . '/../includes/StaffWorkspaceService.php';
$workspacePreferences = null;
if (empty($_SESSION['impersonation']) && empty($_SESSION['is_demo'])) {
    try {
        $workspacePreferences = (new StaffWorkspaceService($conn, (int)$institution['id']))->preferences();
    } catch (Throwable $e) {
        error_log('Staff workspace preferences unavailable');
    }
}

$currentPage = basename($_SERVER['PHP_SELF']);
$basePath = '../';
define('APP_SHELL_LOADED', true);

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/layout/app_shell_layout.php');
