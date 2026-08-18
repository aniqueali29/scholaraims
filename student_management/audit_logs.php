<?php
/**
 * ScholarAIMS - Audit Logs & Security Trails Controller
 * Refactored Orchestrator Controller (Step 98)
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/rate_limiter.php');
require_once('../includes/AuditService.php');

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

if (!isset($_SESSION['user_id'])) {
    if ($isAjax) {
        http_response_code(401);
        exit(json_encode(['success' => false, 'message' => 'Unauthorized']));
    }
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI'] ?? null));
    exit;
}

if (!checkPermission('audit_logs')) {
    if ($isAjax) {
        http_response_code(403);
        exit(json_encode(['success' => false, 'message' => 'Access Denied: You do not have permission to view Audit Logs.']));
    }
    http_response_code(403);
    die("<div class='alert alert-danger m-4'>Error 403: You do not have permission to view Audit Logs.</div>");
}

if (isset($_GET['search'])) {
    checkRateLimit('audit_logs_search', 30, 60);
}

$institution    = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = (int)$institution['id'];

// Query Parameters
$tab           = $_GET['tab'] ?? 'admin';
$search        = trim($_GET['search'] ?? '');
$action_filter = trim($_GET['action_filter'] ?? '');
$page          = max(1, (int)($_GET['page'] ?? 1));
$limit         = max(5, min(100, (int)($_GET['limit'] ?? 20)));

// Fetch Audit Data via Service Layer
$auditData = AuditService::getAuditData($conn, $institution_id, $tab, $search, $action_filter, $page, $limit);

$tab               = $auditData['tab'];
$page              = $auditData['page'];
$limit             = $auditData['limit'];
$total_records     = $auditData['total_records'];
$total_pages       = $auditData['total_pages'];
$search            = $auditData['search'];
$action_filter     = $auditData['action_filter'];
$available_actions = $auditData['available_actions'];
$logs              = $auditData['logs'];
$stats             = $auditData['stats'];

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/audit_logs/audit_logs_layout.php');
