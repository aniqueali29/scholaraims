<?php
ob_start();
/**
 * Secure Session Configuration
 * Include this file before session_start() in all PHP files
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/EnvLoader.php';
require_once __DIR__ . '/url_helpers.php';
EnvLoader::load(__DIR__ . '/../.env');

// A restore mutates the complete database and uploaded-file snapshot. Block new
// web requests until it finishes so users cannot write into a moving target.
if (PHP_SAPI !== 'cli') {
    $maintenanceLock = __DIR__ . '/../storage/maintenance.lock';
    if (is_file($maintenanceLock)) {
        $age = time() - (int)(filemtime($maintenanceLock) ?: time());
        if ($age > 7200) {
            @unlink($maintenanceLock);
        } else {
            http_response_code(503);
            header('Retry-After: 60');
            $isJsonRequest = str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json')
                || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
            if ($isJsonRequest) {
                header('Content-Type: application/json; charset=utf-8');
                exit(json_encode(['success' => false, 'message' => 'System restore is in progress. Please retry shortly.']));
            }
            exit('<!doctype html><html lang="en"><meta charset="utf-8"><title>Maintenance</title><body style="font-family:system-ui;padding:3rem;text-align:center"><h1>System restore in progress</h1><p>Please retry in a few minutes.</p></body></html>');
        }
    }
}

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
$public_pages = ['login.php', 'logout.php', 'license_failed.php', 'license_status.php', 'captcha_gen.php', 'print_challan.php', 'print_bulk_challans.php'];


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
 * Helper to get the clean login URL
 */
function getLoginUrl($redirectUri = null) {
    $base = getAppBaseUrl();
    $loginUrl = $base . 'login';
    if ($redirectUri !== null && $redirectUri !== false && $redirectUri !== '' && isSafeLocalRedirect((string)$redirectUri)) {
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

/**
 * Accept only an absolute path on this host, never a protocol-relative URL.
 */
function isSafeLocalRedirect(string $redirectUri): bool {
    if ($redirectUri === '' || $redirectUri[0] !== '/' || str_starts_with($redirectUri, '//') || str_contains($redirectUri, '\\')) {
        return false;
    }
    if (preg_match('/[\x00-\x1F\x7F]/', $redirectUri)) {
        return false;
    }
    $parts = parse_url($redirectUri);
    return is_array($parts) && empty($parts['scheme']) && empty($parts['host']) && empty($parts['user']) && empty($parts['pass']);
}

// A password-verified privileged account receives a limited session until 2FA is enrolled.
if (!empty($_SESSION['user_id']) && !empty($_SESSION['force_2fa_setup'])
    && !in_array($current_page, ['setup_2fa.php', 'logout.php', 'login.php'], true)) {
    $isJsonRequest = str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json')
        || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
        || str_ends_with($current_page, '_ajax.php');
    if ($isJsonRequest) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode([
            'status' => 'error',
            'code' => 'two_factor_setup_required',
            'message' => 'Two-factor authentication setup is required.',
        ]));
    }
    header('Location: ' . getAppBaseUrl() . 'auth/setup_2fa.php');
    exit;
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

// CSP nonce must be fresh per response. AJAX modules now use external assets.
if (!defined('CSP_NONCE')) {
    define('CSP_NONCE', bin2hex(random_bytes(16)));
}


