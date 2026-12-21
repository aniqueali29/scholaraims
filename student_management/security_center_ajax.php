<?php
require_once __DIR__ . '/../includes/security_headers.php';
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/rate_limiter.php';
require_once __DIR__ . '/../includes/AuthSessionService.php';
require_once __DIR__ . '/../includes/SecurityAlertService.php';
require_once __DIR__ . '/../includes/AuditEventService.php';

header('Content-Type: application/json; charset=utf-8');
requireLogin(null, true, ['success' => false, 'message' => 'Unauthorized']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit(json_encode(['success' => false, 'message' => 'Method not allowed.']));
}
if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    exit(json_encode(['success' => false, 'message' => 'Invalid or expired request token.']));
}
checkRateLimit('security_center_action', 20, 60);
$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institutionId = (int)$institution['id'];
$actorUserId = (int)($_SESSION['auth_session_owner_id'] ?? $_SESSION['user_id'] ?? 0);
$action = strtolower(trim((string)($_POST['action'] ?? '')));

try {
    if ($action === 'revoke_session') {
        if (!checkPermission('security_sessions_revoke')) throw new RuntimeException('Access denied.');
        $result = (new AuthSessionService($conn))->revokeSession($institutionId, (int)($_POST['session_id'] ?? 0), $actorUserId);
    } elseif ($action === 'revoke_account') {
        if (!checkPermission('security_sessions_revoke')) throw new RuntimeException('Access denied.');
        $result = (new AuthSessionService($conn))->revokeAccountSessions($institutionId, (int)($_POST['user_id'] ?? 0), $actorUserId);
    } elseif (in_array($action, ['acknowledge_alert', 'resolve_alert'], true)) {
        if (!checkPermission('security_alerts_manage')) throw new RuntimeException('Access denied.');
        $status = $action === 'acknowledge_alert' ? 'acknowledged' : 'resolved';
        $alertId = filter_var($_POST['alert_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$alertId) {
            http_response_code(422);
            exit(json_encode(['success' => false, 'message' => 'Select a valid alert.']));
        }
        $conn->begin_transaction();
        try {
            if (!(new SecurityAlertService($conn))->transition($institutionId, $alertId, $actorUserId, $status)) {
                $conn->rollback();
                http_response_code(409);
                exit(json_encode(['success' => false, 'message' => 'Alert unavailable or already updated.']));
            }
            $code = $status === 'acknowledged' ? 'SECURITY_ALERT_ACKNOWLEDGED' : 'SECURITY_ALERT_RESOLVED';
            $audited = (new AuditEventService($conn))->record([
                'institution_id' => $institutionId,
                'actor_user_id' => $actorUserId,
                'action_code' => $code,
                'module' => 'security',
                'target_type' => 'security_alert',
                'target_id' => (string)$alertId,
                'summary' => $status === 'acknowledged' ? 'Security alert acknowledged' : 'Security alert resolved',
                'severity' => 'notice',
                'retention_class' => 'critical',
            ]);
            if (!$audited) throw new RuntimeException('Audit evidence could not be recorded.');
            $conn->commit();
            $result = ['success' => true, 'message' => $status === 'acknowledged' ? 'Alert acknowledged.' : 'Alert resolved.'];
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }
    } else {
        http_response_code(400);
        $result = ['success' => false, 'message' => 'Unsupported action.'];
    }
} catch (Throwable $e) {
    error_log('[SECURITY_CENTER_ACTION_FAILED] ' . $e->getMessage());
    http_response_code(str_contains(strtolower($e->getMessage()), 'access denied') ? 403 : 500);
    $result = ['success' => false, 'message' => str_contains(strtolower($e->getMessage()), 'access denied') ? 'Access denied.' : 'The security action could not be completed.'];
}

echo json_encode($result, JSON_UNESCAPED_SLASHES);
