<?php
/**
 * ScholarAIMS - Main Application SPA Wrapper Controller
 * Refactored Orchestrator Controller (Step 87)
 */

ob_start();
require_once('../includes/session_config.php');
require_once('../includes/security_headers.php');
include('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');
require_once('../includes/DashboardService.php');

// ENFORCE LICENSE
LicenseHelper::enforce();

// REQUIRE LOGIN
if (!isset($_SESSION['user_id'])) {
  header("Location: " . getLoginUrl($_SERVER['REQUEST_URI'] ?? null));
  exit;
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

// CHECK INSTITUTION APPROVAL
$institution = requireInstitutionApproval($conn, 'institution_register.php');

// Ensure CSRF token exists
generateCSRFToken();

// Fetch App Shell Data & Resolve Avatars via Service Layer
$shellData = DashboardService::getAppShellData($conn, $_SESSION, $institution);
extract($shellData);

$currentPage = basename($_SERVER['PHP_SELF']);
$basePath = '../';
define('APP_SHELL_LOADED', true);

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/layout/app_shell_layout.php');