<?php

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/rate_limiter.php');
require_once('../includes/AuditService.php');
require_once('../includes/AuditEventService.php');

requireLogin($_SERVER['REQUEST_URI'] ?? null);

$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institutionId = (int)$institution['id'];
$role = strtolower((string)($_SESSION['role'] ?? ''));
if (!checkPermission('audit_export')) {
    http_response_code(403);
    exit('Access denied: Requires audit_export permission.');
}

checkRateLimit('audit_logs_export', 5, 300);

$tab = (string)($_GET['tab'] ?? 'admin');
$hasTabPermission = match ($tab) {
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

if (!$hasTabPermission) {
    http_response_code(403);
    exit('Access denied: Requires permission for this audit domain.');
}

$search = trim((string)($_GET['search'] ?? ''));
$actionFilter = trim((string)($_GET['action_filter'] ?? ''));
$actorFilter = trim((string)($_GET['actor_filter'] ?? ''));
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
];

$revealRequested = !empty($_GET['reveal_sensitive']) || !empty($_GET['unmask']);
if ($revealRequested) {
    $csrfToken = $_GET['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!verifyCsrfToken($csrfToken)) {
        http_response_code(403);
        exit('Access denied: Unmasked sensitive export requires valid CSRF verification.');
    }
}
$revealSensitive = $revealRequested && (checkPermission('audit_sensitive') || checkPermission('audit_sensitive_data'));

$data = AuditService::getAuditData(
    $conn,
    $institutionId,
    $tab,
    $search,
    $actionFilter,
    1,
    5000,
    $actorFilter,
    checkPermission('audit_system_events'),
    $revealSensitive,
    $filters,
    5000
);
$rows = $data['logs'];
$totalMatching = (int)($data['total'] ?? count($rows));
$isTruncated = $totalMatching > 5000;

$exportFilters = array_filter([
    'tab' => $tab,
    'search' => $search,
    'action_filter' => $data['action_filter'],
    'actor_filter' => $data['actor_filter'],
] + $data['filters'], static fn($value) => $value !== '');

$recorded = (new AuditEventService($conn))->record([
    'institution_id' => $institutionId,
    'actor_user_id' => (int)($_SESSION['user_id'] ?? 0),
    'action_code' => 'AUDIT_LOGS_EXPORTED',
    'module' => 'audit',
    'target_type' => 'audit_export',
    'target_id' => $tab,
    'severity' => 'warning',
    'summary' => 'Audit evidence exported as a CSV file.',
    'details' => sprintf('Exported %d filtered %s audit events.%s', count($rows), $tab, $isTruncated ? ' (Truncated from ' . $totalMatching . ' total records)' : ''),
    'metadata' => [
        'format' => 'csv',
        'row_count' => count($rows),
        'total_matching' => $totalMatching,
        'truncated' => $isTruncated,
        'row_limit' => 5000,
        'identifiers_masked' => !$revealSensitive,
        'filters' => $exportFilters,
    ],
]);
if (!$recorded) {
    http_response_code(503);
    exit('Audit evidence could not be recorded. Export was not released.');
}

$filename = sprintf('audit-%s-%s.csv', $tab, gmdate('Ymd-His'));
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
if ($isTruncated) {
    header('X-Export-Truncated: true');
    header('X-Export-Total-Records: ' . $totalMatching);
}

$output = fopen('php://output', 'wb');
fwrite($output, "\xEF\xBB\xBF");
if ($isTruncated) {
    fputcsv($output, ["# WARNING: Export truncated to 5000 records. Total matching records: {$totalMatching}. Refine filters for full coverage."]);
}
fputcsv($output, ['Event ID', 'Timestamp', 'Integrity status', 'Actor', $revealSensitive ? 'Account identifier' : 'Masked identifier', 'Role', 'Action / outcome', 'Module', 'Severity', 'Target type', 'Target ID', 'Summary', 'IP address', 'Request ID']);
foreach ($rows as $row) {
    $localTime = !empty($row['created_at']) ? date('Y-m-d H:i:s', strtotime($row['created_at'])) : '';
    $integStatus = (($row['_event_source'] ?? '') === 'authentication')
        ? AuthenticationEventService::verifyRowIntegrity($row)
        : AuditEventService::verifyRowIntegrity($row);

    fputcsv($output, sanitizeCsvRow([
        $row['id'] ?? '',
        $localTime,
        $integStatus,
        $row['actor_name_snapshot'] ?? '',
        $row['actor_identifier'] ?? '',
        $row['actor_role_snapshot'] ?? '',
        $row['action_code'] ?? $row['outcome'] ?? '',
        $row['module'] ?? 'authentication',
        $row['severity'] ?? '',
        $row['target_type'] ?? '',
        $row['target_id'] ?? '',
        $row['summary'] ?? $row['details'] ?? '',
        $row['ip_address'] ?? '',
        $row['request_id'] ?? '',
    ]));
}
fclose($output);
exit;
