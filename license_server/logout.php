<?php
require_once __DIR__ . '/config.php';
secure_session_start();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Logout requires POST.');
}

verify_csrf_or_die();

if (!empty($_SESSION['l_admin_logged_in'])) {
    log_admin_activity($l_conn, 'logout', 'Logged out');
}

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}

session_destroy();
header('Location: login.php');
exit;
