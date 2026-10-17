<?php
/** ScholarAIMS Security Center controller. */
require_once __DIR__ . '/../includes/security_headers.php';
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/AuthSessionService.php';
require_once __DIR__ . '/../includes/SecurityAlertService.php';

$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
requireLogin($_SERVER['REQUEST_URI'] ?? null, $isAjax, ['success' => false, 'message' => 'Unauthorized']);

$canViewSessions = checkPermission('security_sessions_view');
$canRevokeSessions = checkPermission('security_sessions_revoke');
$canViewAlerts = checkPermission('security_alerts_view');
$canManageAlerts = checkPermission('security_alerts_manage');
$canViewAuditEvidence = checkPermission('audit_logs')
    && (checkPermission('audit_login_history') || checkPermission('audit_authentication') || checkPermission('audit_staff_activity') || checkPermission('audit_admin_activity'));
if (!$canViewSessions && !$canViewAlerts) {
    http_response_code(403);
    exit('<div class="alert alert-danger m-4">Access denied.</div>');
}

$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institutionId = (int)$institution['id'];
$sessionService = new AuthSessionService($conn);
$alertService = new SecurityAlertService($conn);
$sessions = $canViewSessions ? $sessionService->listSessions($institutionId, [], 150) : [];
$alerts = $canViewAlerts ? $alertService->listAlerts($institutionId, [], 100) : [];
$csrfToken = generateCSRFToken();
$activeSessions = $canViewSessions ? $sessionService->countActiveSessions($institutionId) : 0;
$alertCounts = $canViewAlerts ? $alertService->countOpenAlerts($institutionId) : ['open' => 0, 'critical' => 0];
$openAlerts = $alertCounts['open'];
$criticalAlerts = $alertCounts['critical'];

if (!$isAjax && !defined('APP_SHELL_LOADED')) {
    header('Location: index.php?module=security_center.php');
    exit;
}

require __DIR__ . '/views/security_center/security_center_layout.php';
