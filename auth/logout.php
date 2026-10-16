<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/SecurityHelper.php');
require_once('../includes/AuditEventService.php');

if (!empty($_SESSION['user_id'])) {
    try {
        $impersonation = is_array($_SESSION['impersonation'] ?? null) ? $_SESSION['impersonation'] : null;
        if ($impersonation) {
            (new AuditEventService($conn))->record([
                'institution_id' => (int)($impersonation['institution_id'] ?? 0),
                'actor_user_id' => (int)($impersonation['actor_user_id'] ?? 0),
                'actor_email' => (string)($impersonation['actor_email'] ?? ''),
                'actor_role' => 'super_admin',
                'action_code' => 'USER_IMPERSONATION_ENDED',
                'module' => 'security',
                'target_type' => 'user',
                'target_id' => (string)($impersonation['target_user_id'] ?? ''),
                'target_label' => (string)($impersonation['target_name'] ?? 'User'),
                'summary' => 'Super Admin ended Login as User mode by signing out.',
                'metadata' => ['end_reason' => 'logout'],
            ]);
        }
        $role = $impersonation ? 'super_admin' : (string)($_SESSION['role'] ?? 'staff');
        $helper = new SecurityHelper($conn);
        $helper->logAuthenticationEvent([
            'institution_id' => (int)($impersonation['institution_id'] ?? $_SESSION['institution_id'] ?? 0),
            'actor_category' => $role === 'student' ? 'student' : 'user_admin',
            'user_id' => (int)($impersonation['actor_user_id'] ?? $_SESSION['user_id']),
            'student_id' => $impersonation ? null : (!empty($_SESSION['student_id']) ? (int)$_SESSION['student_id'] : null),
            'role_snapshot' => $role,
            'identifier' => (string)($impersonation['actor_email'] ?? $_SESSION['email'] ?? $_SESSION['username'] ?? 'unknown'),
            'event_type' => 'logout',
            'authentication_stage' => 'session',
            'outcome' => 'success',
            'reason_code' => $impersonation ? 'impersonation_user_initiated' : 'user_initiated',
            'session_id' => session_id(),
        ]);
    } catch (Throwable $e) {
        error_log('[AUTH_LOGOUT_EVENT_FAILED] ' . $e->getMessage());
    }
}

$_SESSION = [];
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}
session_unset();
session_destroy();

$redirect = isset($_GET['redirect']) ? $_GET['redirect'] : null;
header("Location: " . getLoginUrl($redirect));
exit();
?>
