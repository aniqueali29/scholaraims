<?php
/**
 * Security Helper Functions
 * CSRF Protection, Anti-CSV Injection, and Security Utilities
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
        
        if (empty($_SESSION['csrf_token']) || !is_string($token)) {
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
if (!function_exists('verifyCSRFToken')) {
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
}

/**
 * Neutralize CSV / Spreadsheet Formula Injection (CWE-1236)
 * Prefixes cells beginning with =, +, -, @, tab, or newline with a single quote.
 */
if (!function_exists('sanitizeCsvCell')) {
    function sanitizeCsvCell($value) {
        if ($value === null || $value === '') {
            return '';
        }
        $str = str_replace(["\r", "\n", "\t"], ' ', (string)$value);
        if (preg_match('/^[=+\-@]/', $str)) {
            return "'" . $str;
        }
        return $str;
    }
}

if (!function_exists('sanitizeCsvRow')) {
    function sanitizeCsvRow(array $row): array {
        $clean = [];
        foreach ($row as $k => $v) {
            $clean[$k] = sanitizeCsvCell($v);
        }
        return $clean;
    }
}

/**
 * Check if an IP address falls within a CIDR range or matches an exact IP
 */
function ipInCidrRange($ip, $range) {
    $range = trim($range);
    if (empty($range)) return false;

    if (strpos($range, '/') === false) {
        return $ip === $range;
    }

    list($subnet, $bits) = explode('/', $range, 2);
    $ipLong = ip2long($ip);
    $subnetLong = ip2long($subnet);

    if ($ipLong === false || $subnetLong === false) return false;

    $mask = -1 << (32 - (int)$bits);
    $subnetLong &= $mask;

    return ($ipLong & $mask) === $subnetLong;
}

/**
 * Robustly get the user's IP address
 * Prioritizes REMOTE_ADDR and parses proxy headers right-to-left if REMOTE_ADDR is a trusted proxy/CDN range
 */
function getUserIP() {
    $remoteIp = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $remoteIp = normalizeLocalhost(trim($remoteIp));

    // Trust proxy headers ONLY if REMOTE_ADDR is a known trusted proxy (localhost or TRUSTED_PROXIES env)
    $trustedProxies = getenv('TRUSTED_PROXIES') ?: ($_ENV['TRUSTED_PROXIES'] ?? '');
    $isTrusted = ($remoteIp === '127.0.0.1');

    if (!$isTrusted && !empty($trustedProxies)) {
        $allowedList = array_map('trim', explode(',', $trustedProxies));
        foreach ($allowedList as $allowed) {
            if (ipInCidrRange($remoteIp, $allowed)) {
                $isTrusted = true;
                break;
            }
        }
    }

    if (!$isTrusted) {
        return $remoteIp;
    }

    // CF-Connecting-IP is set by Cloudflare and cannot be forged by clients
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        $cfIp = trim($_SERVER['HTTP_CF_CONNECTING_IP']);
        if (filter_var($cfIp, FILTER_VALIDATE_IP)) {
            return normalizeLocalhost($cfIp);
        }
    }

    // X-Forwarded-For appends to the RIGHT. Parse right-to-left to find the client IP set by the proxy.
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ips = array_map('trim', explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']));
        $ips = array_reverse($ips);
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return normalizeLocalhost($ip);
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
