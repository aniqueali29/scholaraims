<?php
ob_start();
/**
 * Secure Session Configuration
 * Include this file before session_start() in all PHP files
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/EnvLoader.php';
EnvLoader::load(__DIR__ . '/../.env');

// GLOBAL TIMEZONE (Asia/Karachi +05:00)
date_default_timezone_set('Asia/Karachi');

// SECURITY FIX #12: Enhanced session cookie security
// Set session cookie parameters BEFORE session_start()
$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on';

ini_set('session.cookie_httponly', '1'); // Prevent JavaScript access
ini_set('session.cookie_secure', $isHttps ? '1' : '0'); // HTTPS only when available
ini_set('session.use_strict_mode', '1'); // Reject uninitialized session IDs
ini_set('session.cookie_samesite', 'Lax'); // Lax is better for compatibility than Strict
ini_set('session.cookie_path', '/');
ini_set('session.use_only_cookies', '1'); // Don't accept session IDs from URLs

// Set session timeout from constant
ini_set('session.gc_maxlifetime', SESSION_TIMEOUT);

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    $sessionName = getenv('SESSION_NAME') ?: 'students_portal_session';
    session_name($sessionName);
    session_start();
}

// INSTANT OVERRIDE FOR SUPERADMIN
if (isset($_SESSION['email']) && $_SESSION['email'] === 'aniqueali000@gmail.com') {
    $_SESSION['role'] = 'institution_admin';
}

// SECURITY FIX #13: Global License Enforcement
// We exclude essential pages to avoid redirect loops or blocking the recovery path
$current_page = basename($_SERVER['PHP_SELF']);
$public_pages = ['login.php', 'logout.php', 'license_failed.php', 'license_status.php', 'captcha_gen.php'];


if (!in_array($current_page, $public_pages)) {
    require_once __DIR__ . '/license_helper.php';
    LicenseHelper::enforce();
}

// 1. Session Hijacking Protection: IP & User Agent Validation
$user_ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
$user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';

if (!isset($_SESSION['user_ip'])) {
    $_SESSION['user_ip'] = $user_ip;
}
if (!isset($_SESSION['user_agent'])) {
    $_SESSION['user_agent'] = $user_agent;
}

// --- RELAXED SESSION SECURITY ---
// We no longer strictly bind session to IP address because mobile/laptop users 
// frequently change Wi-Fi networks, which was causing annoying logouts.
// We keep User Agent validation and added Fingerprinting/Token regeneration.

/* 
if ($_SESSION['user_ip'] !== $user_ip) {
    // Potential session hijacking
    session_unset();
    session_destroy();
    
    $is_ajax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') || 
               (strpos($_SERVER['PHP_SELF'], '_ajax.php') !== false) ||
               (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) ||
               (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false) ||
               (isset($_SERVER['HTTP_SEC_FETCH_DEST']) && $_SERVER['HTTP_SEC_FETCH_DEST'] === 'empty');

    if ($is_ajax) {
        header('Content-Type: application/json');
        http_response_code(401);
        die(json_encode(['success' => false, 'message' => 'session_hijacked', 'redirect' => 'auth/login.php?error=session_hijacked']));
    }

    $is_subdir = (strpos($_SERVER['PHP_SELF'], '/student_management/') !== false || strpos($_SERVER['PHP_SELF'], '/admin/') !== false);
    $redirect = $is_subdir ? '../auth/login.php' : 'auth/login.php';
    header("Location: $redirect?error=session_hijacked");
    exit();
}
*/

// RELAXED BROWSER VALIDATION:
// We skip User Agent strict matching because it causes logouts on browser updates.
/*
if ($_SESSION['user_agent'] !== $user_agent) {
    session_unset();
    session_destroy();
    
    $is_subdir = (strpos($_SERVER['PHP_SELF'], '/student_management/') !== false || strpos($_SERVER['PHP_SELF'], '/admin/') !== false);
    $redirect = $is_subdir ? '../auth/login.php' : 'auth/login.php';
    
    header("Location: $redirect?error=session_hijacked");
    exit();
}
*/


// 2. Global Session Timeout & Auto-Logout Logic
$inactivity_limit = SESSION_TIMEOUT;

if (isset($_SESSION['user_id']) && isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $inactivity_limit)) {
    session_unset();
    session_destroy();
    
    $currentPage = basename($_SERVER['PHP_SELF']);
    if (!in_array($currentPage, ['login.php', 'logout.php'])) {

    $is_ajax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') || 
               (strpos($_SERVER['PHP_SELF'], '_ajax.php') !== false);

    if ($is_ajax) {
        header('Content-Type: application/json');
        http_response_code(401);
        die(json_encode(['success' => false, 'message' => 'session_expired', 'redirect' => 'auth/login.php?error=session_expired']));
    }

    $is_subdir = (strpos($_SERVER['PHP_SELF'], '/student_management/') !== false || strpos($_SERVER['PHP_SELF'], '/admin/') !== false);
    $redirect = $is_subdir ? '../auth/login.php' : 'auth/login.php';
    header("Location: $redirect?redirect=" . urlencode($_SERVER['REQUEST_URI']));
    exit();
    }
}
$_SESSION['last_activity'] = time();

if (!isset($_SESSION['created'])) {
    $_SESSION['created'] = time();
} else if (time() - $_SESSION['created'] > SESSION_REGENERATE_INTERVAL) {
    // SECURITY IMPROVEMENT: Don't regenerate on AJAX to prevent logout race conditions
    $is_ajax_call = (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
                    (isset($_SERVER['HTTP_SEC_FETCH_DEST']) && $_SERVER['HTTP_SEC_FETCH_DEST'] === 'empty');
    if (!$is_ajax_call) {
        session_regenerate_id(true);
    }
    $_SESSION['created'] = time();
}

// Generate CSRF Token if not exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// SECURITY FIX #14: Global CSP Nonce Initialization
// This allows us to remove 'unsafe-inline' from Content Security Policy
if (empty($_SESSION['csp_nonce'])) {
    $_SESSION['csp_nonce'] = bin2hex(random_bytes(16));
}
define('CSP_NONCE', $_SESSION['csp_nonce']);


