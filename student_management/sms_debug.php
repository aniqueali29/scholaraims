<?php
/**
 * ScholarAIMS - SMS Monitoring & Delivery Diagnostics Controller
 * Refactored Orchestrator Controller (Step 81)
 */

ob_start();

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/security.php');
require_once('../includes/SecurityHelper.php');
require_once('../includes/sms_helper.php');
require_once('../includes/SmsService.php');

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

if (!isset($_SESSION['user_id']) || !checkPermission('sms_monitoring')) {
    if ($isAjax) {
        http_response_code(403);
        exit(json_encode(['success' => false, 'message' => 'Access Denied: You do not have permission to monitor SMS logs.']));
    }
    http_response_code(403);
    die("Access Denied: You do not have permission to monitor SMS logs.");
}

$institution    = requireInstitutionApproval($conn, 'index.php');
$institution_id = (int)$institution['id'];
$user_email     = $_SESSION['email'] ?? 'System';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

function smsDebugJson(array $payload, int $code = 200): void {
    if (ob_get_level()) ob_clean();
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($payload);
    exit;
}

// Handle State-Modifying POST Actions via Service Layer
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($csrf_token, $_POST['csrf_token'])) {
        $msg = "Security Error: Invalid or expired CSRF token. Please refresh the page.";
        if ($isAjax) {
            smsDebugJson(['success' => false, 'message' => $msg], 403);
        }
        die('<div class="alert alert-danger">' . $msg . '</div>');
    }

    $res = $_POST['action'] === 'run_live_test'
        ? SmsService::runLiveTest($conn, $institution_id, SmsService::getInstitutionSettings($conn, $institution_id) ?? [], $_POST['test_phone'] ?? '', $institution)
        : SmsService::executeDebugAction($conn, $institution_id, $_POST['action'], $_POST, $institution, $user_email);

    if ($isAjax) {
        smsDebugJson($res);
    }
    header("Location: sms_debug.php");
    exit;
}

// Fetch SMS Overview Data via Service Layer
$page = max(1, (int)($_GET['p'] ?? $_GET['page'] ?? 1));
$pageData = SmsService::getSmsDebugData($conn, $institution_id, $institution, $page);
$pageData['csrf_token'] = $csrf_token;
$pageData['isAjax'] = $isAjax;
extract($pageData);

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/settings/sms_debug_layout.php');
