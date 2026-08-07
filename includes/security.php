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
 * Verify CSRF token from POST request
 */
function verifyCSRFToken() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return true; // CSRF only applies to state-changing operations (POST)
    }
    
    if (!isset($_POST['csrf_token'])) {
        return false;
    }
    
    return validateCSRFToken($_POST['csrf_token']);
}

/**
 * Robustly get the user's IP address
 * Prioritizes REMOTE_ADDR when proxy headers are untrusted/missing
 */
function getUserIP() {
    // List of trusted proxy headers
    $proxy_headers = [
        'HTTP_CLIENT_IP',
        'HTTP_X_FORWARDED_FOR',
        'HTTP_X_FORWARDED',
        'HTTP_X_CLUSTER_CLIENT_IP',
        'HTTP_FORWARDED_FOR',
        'HTTP_FORWARDED',
        'HTTP_CF_CONNECTING_IP' // Cloudflare
    ];

    foreach ($proxy_headers as $header) {
        if (!empty($_SERVER[$header])) {
            // Some headers can contain multiple IPs (comma separated)
            $ips = explode(',', $_SERVER[$header]);
            foreach ($ips as $ip) {
                $ip = trim($ip);
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return normalizeLocalhost($ip);
                }
            }
        }
    }

    // Default to remote address if no valid public proxy IP found
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return normalizeLocalhost($ip);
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










