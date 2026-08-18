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

// Fetch All Dashboard Data via Service Layer & Render Layout
$metrics = DashboardService::getDashboardMetrics($conn, $institution_id, $institution, $user_role, $user_tech_id);
extract($metrics);

include(__DIR__ . '/views/dashboard/dashboard_home_layout.php');

ob_end_flush();
