<?php
/**
 * ScholarAIMS - Audit Logs & Security Trails Controller
 * Refactored Orchestrator Controller (Step 98)
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/rate_limiter.php');
require_once('../includes/AuditService.php');
require_once('../includes/AuditEventService.php');

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

requireLogin($_SERVER['REQUEST_URI'] ?? null, $isAjax, ['success' => false, 'message' => 'Unauthorized']);

$hasDomainPermission = static function (string $domain): bool {
    return match ($domain) {
        'all' => checkPermission('audit_admin_activity')
            && checkPermission('audit_staff_activity')
            && checkPermission('audit_student_activity')
            && (checkPermission('audit_login_history') || checkPermission('audit_authentication')),
        'admin' => checkPermission('audit_admin_activity'),
        'activity' => checkPermission('audit_staff_activity'),
        'student' => checkPermission('audit_student_activity'),
        'login' => checkPermission('audit_login_history') || checkPermission('audit_authentication'),
        default => false,
    };
};

$permittedTabs = [];
foreach (['admin', 'activity', 'student', 'login'] as $t) {
    if ($hasDomainPermission($t)) {
        $permittedTabs[] = $t;
    }
}
if ($hasDomainPermission('all')) {
    $permittedTabs[] = 'all';
}

// User must have either audit_logs or at least one explicit domain permission to reach this module
if (!checkPermission('audit_logs') && empty($permittedTabs)) {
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
$auditRole = strtolower((string)($_SESSION['role'] ?? ''));

// If user has generic audit_logs but zero domain permissions, deny access to domains
if (empty($permittedTabs)) {
    if ($isAjax) {
        http_response_code(403);
        exit(json_encode(['success' => false, 'message' => 'Access Denied: You do not have permission to view any audit domain. Generic audit access does not grant domain access.']));
    }
    http_response_code(403);
    die("<div class='alert alert-danger m-4'>Error 403: You do not have permission to view any audit domain. Generic audit access does not grant domain access.</div>");
}

// Tab Selection & Authorization
$requestedTab = $_GET['tab'] ?? null;
if ($requestedTab === null || $requestedTab === '') {
    $tab = $permittedTabs[0];
} else {
    $tab = (string)$requestedTab;
    if (!$hasDomainPermission($tab)) {
        if ($isAjax) {
            http_response_code(403);
            exit(json_encode(['success' => false, 'message' => 'Access Denied: You do not have permission to view this audit domain.']));
        }
        http_response_code(403);
        die("<div class='alert alert-danger m-4'>Error 403: You do not have permission to view this audit domain.</div>");
    }
}

// Query Parameters
$search        = trim($_GET['search'] ?? '');
$action_filter = trim($_GET['action_filter'] ?? '');
$actor_filter  = trim($_GET['actor_filter'] ?? '');
$page          = max(1, (int)($_GET['page'] ?? 1));
$limit         = max(5, min(100, (int)($_GET['limit'] ?? 20)));
$cursor = [
    'direction' => $_GET['cursor_direction'] ?? '',
    'created_at' => $_GET['cursor_at'] ?? '',
    'id' => $_GET['cursor_id'] ?? '',
];
$filters = [
    'date_from' => $_GET['date_from'] ?? '',
    'date_to' => $_GET['date_to'] ?? '',
    'module' => $_GET['module'] ?? '',
    'outcome' => $_GET['outcome'] ?? '',
    'severity' => $_GET['severity'] ?? '',
    'target_type' => $_GET['target_type'] ?? '',
    'target_id' => $_GET['target_id'] ?? '',
    'ip_address' => $_GET['ip_address'] ?? '',
    'request_id' => $_GET['request_id'] ?? '',
    'authentication_stage' => $_GET['authentication_stage'] ?? '',
    'sort_order' => $_GET['sort_order'] ?? '',
];

$includePlatformUnknown = checkPermission('audit_system_events');
$revealSensitive = checkPermission('audit_sensitive') || checkPermission('audit_sensitive_data');

// Fetch Audit Data via Service Layer
$auditData = AuditService::getAuditData(
    $conn,
    $institution_id,
    $tab,
    $search,
    $action_filter,
    $page,
    $limit,
    $actor_filter,
    $includePlatformUnknown,
    $revealSensitive,
    $filters,
    100,
    $cursor,
    true
);

$tab               = $auditData['tab'];
$page              = $auditData['page'];
$limit             = $auditData['limit'];
$total_records     = $auditData['total_records'];
$total_pages       = $auditData['total_pages'];
$search            = $auditData['search'];
$action_filter     = $auditData['action_filter'];
$actor_filter      = $auditData['actor_filter'];
$available_actions = $auditData['available_actions'];
$available_modules = $auditData['available_modules'];
$available_action_groups = $auditData['available_action_groups'];
$filters           = $auditData['filters'];
$logs              = $auditData['logs'];
$stats             = $auditData['stats'];
$includePlatformUnknown = $auditData['include_platform_unknown'];
$revealSensitive = $auditData['reveal_sensitive'];
$sourceAvailable = $auditData['source_available'];
$cursorMode = $auditData['cursor_mode'];
$hasPrevious = $auditData['has_previous'];
$hasNext = $auditData['has_next'];
$previousCursor = $auditData['previous_cursor'];
$nextCursor = $auditData['next_cursor'];

// Suppress counts of unauthorized tabs so no counts/existence info are leaked
if (!checkPermission('audit_admin_activity')) {
    $stats['admin_today'] = null;
}
if (!checkPermission('audit_staff_activity')) {
    $stats['activity_today'] = null;
}
if (!checkPermission('audit_student_activity')) {
    $stats['student_today'] = null;
}
if (!checkPermission('audit_login_history') && !checkPermission('audit_authentication')) {
    $stats['logins_today'] = null;
    $stats['login_failures'] = null;
}

$auditAccessRecorded = true;
if (!$isAjax) {
    $auditAccessRecorded = (new AuditEventService($conn))->record([
        'institution_id' => $institution_id,
        'actor_user_id' => (int)($_SESSION['user_id'] ?? 0),
        'action_code' => 'AUDIT_LOGS_VIEWED',
        'module' => 'audit',
        'target_type' => 'audit_view',
        'target_id' => $tab,
        'severity' => 'notice',
        'summary' => 'Sensitive audit history viewed.',
        'details' => "Viewed {$tab} audit history.",
        'metadata' => [
            'tab' => $tab,
            'search_applied' => $search !== '',
            'action_filter' => $action_filter,
            'actor_filter' => $actor_filter,
            'filters' => array_filter($filters, static fn($value) => $value !== ''),
            'page' => $page,
            'limit' => $limit,
            'sensitive_identifiers_revealed' => $revealSensitive,
        ],
    ]);
}
if (!$auditAccessRecorded) {
    http_response_code(503);
    if ($isAjax) {
        exit(json_encode(['success' => false, 'message' => 'Audit evidence is temporarily unavailable. Access was not opened.']));
    }
    die("<div class='alert alert-danger m-4'>Audit evidence is temporarily unavailable. Access was not opened.</div>");
}

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/audit_logs/audit_logs_layout.php');
