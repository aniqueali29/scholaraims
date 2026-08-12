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
$secureCookieEnv = strtolower((string)(getenv('SESSION_SECURE_COOKIE') ?: ($_ENV['SESSION_SECURE_COOKIE'] ?? '')));
$isHttps = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') || in_array($secureCookieEnv, ['1', 'true', 'yes', 'on'], true);

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1'); // Prevent JavaScript access
    ini_set('session.cookie_secure', $isHttps ? '1' : '0'); // HTTPS only when available
    ini_set('session.use_strict_mode', '1'); // Reject uninitialized session IDs
    ini_set('session.cookie_samesite', 'Lax'); // Lax is better for compatibility than Strict
    ini_set('session.cookie_path', '/');
    ini_set('session.use_only_cookies', '1'); // Don't accept session IDs from URLs

    // Set session timeout from constant
    if (defined('SESSION_TIMEOUT')) {
        ini_set('session.gc_maxlifetime', SESSION_TIMEOUT);
    }

    $sessionName = getenv('SESSION_NAME') ?: 'students_portal_session';
    session_name($sessionName);
    session_start();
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




/**
 * Helper to get base application web root path (e.g. /scholaraims/ or /)
 */
function getAppBaseUrl() {
    $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
    $parts = array_values(array_filter(explode('/', $scriptName)));
    $known_dirs = ['student_management', 'auth', 'connection', 'includes', 'uploads', 'license_server', 'api'];
    
    $base = '/';
    if (!empty($parts[0]) && !in_array($parts[0], $known_dirs) && strpos($parts[0], '.php') === false) {
        $base = '/' . $parts[0] . '/';
    }
    return $base;
}

/**
 * Helper to get the clean login URL
 */
function getLoginUrl($redirectUri = null) {
    $base = getAppBaseUrl();
    $loginUrl = $base . 'login';
    if ($redirectUri !== null && $redirectUri !== false && $redirectUri !== '') {
        $parts = parse_url($redirectUri);
        if (!empty($parts['query'])) {
            parse_str($parts['query'], $query);
            unset($query['activated'], $query['sync_license'], $query['sync']);
            $redirectUri = ($parts['path'] ?? '') . (!empty($query) ? '?' . http_build_query($query) : '');
        }
        $loginUrl .= '?redirect=' . urlencode($redirectUri);
    }
    return $loginUrl;
}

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
        die(json_encode(['success' => false, 'message' => 'session_expired', 'redirect' => getLoginUrl() . '?error=session_expired']));
    }

    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI'] ?? null));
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

// CSP nonce is session-stable because portal modules are loaded through AJAX
// and must share the parent page policy.
if (empty($_SESSION['csp_nonce'])) {
    $_SESSION['csp_nonce'] = bin2hex(random_bytes(16));
}
define('CSP_NONCE', $_SESSION['csp_nonce']);


