<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');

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
