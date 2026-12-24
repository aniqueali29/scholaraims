<?php
/**
 * ScholarAIMS - Grading & Assessment Setup Controller
 */

ob_start();

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/security.php');
require_once('../includes/GradingSetupService.php');

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

requireLogin($_SERVER['REQUEST_URI'] ?? null, $isAjax);

$institution    = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];

if (!empty($_SESSION['impersonation']) || !checkPermission('grading')) {
    if ($isAjax) {
        http_response_code(403);
        exit(json_encode(['status' => 'error', 'message' => 'Access Denied. Assessment Setup permission is required.']));
    }
    $_SESSION['error_message'] = "Access Denied. Assessment Setup permission is required.";
    header("Location: dashboard_home.php");
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$gradingOptions = GradingSetupService::getSetupOptions($conn, $institution_id);
$gradingSessionId = (int)($institution['active_session_id'] ?? 0);
$gradingSession = array_column($gradingOptions['sessions'], 'session_name', 'id')[$gradingSessionId] ?? null;
if ($gradingSession === null) {
    echo '<div class="alert alert-info">Select an academic session to manage internal assessments.</div>';
    ob_end_flush();
    return;
}

$canViewPolicies = checkPermission('academic_policy_view');
require __DIR__.'/views/academic_policies/assessments.php';
ob_end_flush();
