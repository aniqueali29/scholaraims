<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/SecurityHelper.php');

if (!empty($_SESSION['user_id'])) {
    try {
        $role = (string)($_SESSION['role'] ?? 'staff');
        $helper = new SecurityHelper($conn);
        $helper->logAuthenticationEvent([
            'institution_id' => (int)($_SESSION['institution_id'] ?? 0),
            'actor_category' => $role === 'student' ? 'student' : 'user_admin',
            'user_id' => (int)$_SESSION['user_id'],
            'student_id' => !empty($_SESSION['student_id']) ? (int)$_SESSION['student_id'] : null,
            'role_snapshot' => $role,
            'identifier' => (string)($_SESSION['email'] ?? $_SESSION['username'] ?? 'unknown'),
            'event_type' => 'logout',
            'authentication_stage' => 'session',
            'outcome' => 'success',
            'reason_code' => 'user_initiated',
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
