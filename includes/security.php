<?php
/**
 * Security Helper Functions
 * CSRF Protection and Security Utilities
 */

if (!function_exists('generateCSRFToken')) {
    /**
     * Generate CSRF token and store in session
     */
    function generateCSRFToken() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('validateCSRFToken')) {
    /**
     * Validate CSRF token
     */
    function validateCSRFToken($token) {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        if (empty($_SESSION['csrf_token'])) {
            return false;
        }
        
        return hash_equals($_SESSION['csrf_token'], $token);
    }
}

if (!function_exists('getCSRFTokenField')) {
    /**
     * Get CSRF token field HTML
     */
    function getCSRFTokenField() {
        $token = generateCSRFToken();
        return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
    }
}

/**
 * Verify CSRF token from POST request or custom header
 */
function verifyCSRFToken() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return true; // CSRF only applies to state-changing operations (POST)
    }
    
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    if (empty($token)) {
        return false;
    }
    
    return validateCSRFToken($token);
}

/**
 * Robustly get the user's IP address
 * Prioritizes REMOTE_ADDR and only checks proxy headers if REMOTE_ADDR is a trusted proxy
 */
function getUserIP() {
    $remoteIp = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $remoteIp = normalizeLocalhost(trim($remoteIp));

    // Trust proxy headers ONLY if REMOTE_ADDR is a known trusted proxy (e.g. localhost or TRUSTED_PROXIES env)
    $trustedProxies = getenv('TRUSTED_PROXIES') ?: ($_ENV['TRUSTED_PROXIES'] ?? '');
    $isTrusted = ($remoteIp === '127.0.0.1');

    if (!$isTrusted && !empty($trustedProxies)) {
        $allowedList = array_map('trim', explode(',', $trustedProxies));
        if (in_array($remoteIp, $allowedList)) {
            $isTrusted = true;
        }
    }

    if (!$isTrusted) {
        return $remoteIp;
    }

    $proxy_headers = [
        'HTTP_CF_CONNECTING_IP',
        'HTTP_X_FORWARDED_FOR',
        'HTTP_CLIENT_IP'
    ];

    foreach ($proxy_headers as $header) {
        if (!empty($_SERVER[$header])) {
            $ips = explode(',', $_SERVER[$header]);
            foreach ($ips as $ip) {
                $ip = trim($ip);
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return normalizeLocalhost($ip);
                }
            }
        }
    }

    return $remoteIp;
}

/**
 * Normalize localhost addresses to prevent IPv6/IPv4 mismatch
 */
function normalizeLocalhost($ip) {
    // Convert IPv6 localhost to IPv4
    if ($ip === '::1' || $ip === '0:0:0:0:0:0:0:1') {
        return '127.0.0.1';
    }
    return $ip;
}

/**
 * Check if user is logged in
 */
function isLoggedIn() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

?>










