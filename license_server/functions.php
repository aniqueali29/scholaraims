<?php
/**
 * Shared Helper Functions for License Server
 */

/**
 * Human-friendly relative time.
 */
function time_ago_luxe($timestamp) {
    if (empty($timestamp) || $timestamp === '0000-00-00 00:00:00') return "Never";

    $time = is_numeric($timestamp) ? (int)$timestamp : strtotime($timestamp);
    if (!$time || $time <= 0) return "Never";

    $time_ago = time() - $time;
    if ($time_ago < 60) return "Just now";

    $units = [
        31536000 => 'year',
        2592000  => 'month',
        604800   => 'week',
        86400    => 'day',
        3600     => 'hour',
        60       => 'minute',
    ];

    foreach ($units as $seconds => $label) {
        if ($time_ago >= $seconds) {
            $value = floor($time_ago / $seconds);
            return $value . " " . $label . ($value > 1 ? 's' : '') . " ago";
        }
    }
    return date('d M Y', $time);
}

/**
 * Secure random license key generator, e.g. SAP-4F2A1-9C3D0-1B7E4
 */
function generate_secure_license_key() {
    $prefix = defined('L_KEY_PREFIX') ? L_KEY_PREFIX : 'LIC';
    $segments = [];
    for ($i = 0; $i < 3; $i++) {
        $segments[] = strtoupper(bin2hex(random_bytes(2)) . dechex(random_int(0, 15)));
    }
    return $prefix . "-" . implode('-', $segments);
}

/**
 * Initialize a hardened session.
 */
function secure_session_start() {
    if (session_status() === PHP_SESSION_NONE) {
        $cookieParams = session_get_cookie_params();
        session_set_cookie_params([
            'lifetime' => $cookieParams['lifetime'],
            'path'     => $cookieParams['path'],
            'domain'   => $cookieParams['domain'],
            'secure'   => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

/**
 * Authentication gate for admin-only pages.
 * Re-checks the admin's active status against the DB on every request, so a
 * deactivated/deleted admin is locked out immediately, not just at next login.
 */
function check_admin_auth() {
    global $l_conn;
    secure_session_start();

    if (empty($_SESSION['l_admin_logged_in']) || empty($_SESSION['l_admin_id'])) {
        header("Location: login.php");
        exit;
    }

    if (isset($l_conn) && $l_conn instanceof mysqli) {
        $stmt = $l_conn->prepare("SELECT is_active FROM admins WHERE id = ?");
        $stmt->bind_param("i", $_SESSION['l_admin_id']);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row || (int)$row['is_active'] !== 1) {
            $_SESSION = [];
            session_destroy();
            header("Location: login.php?deactivated=1");
            exit;
        }
    }

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

/**
 * Record an admin action in admin_activity_log. Never fatal — logging must
 * not be able to block the action it's logging.
 */
function log_admin_activity($conn, $action, $details = '') {
    secure_session_start();
    $admin_id = $_SESSION['l_admin_id'] ?? null;
    $admin_email = $_SESSION['l_admin_email'] ?? null;
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    try {
        $stmt = $conn->prepare("INSERT INTO admin_activity_log (admin_id, admin_email, action, details, ip_address) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("issss", $admin_id, $admin_email, $action, $details, $ip);
        $stmt->execute();
        $stmt->close();
    } catch (Exception $e) {
        error_log('[Scholar Aims] activity log write failed: ' . $e->getMessage());
    }
}

/**
 * True if no admin accounts exist yet — used to gate the one-time setup page.
 */
function no_admins_exist($conn) {
    $res = $conn->query("SELECT COUNT(*) as c FROM admins");
    return $res && (int)($res->fetch_assoc()['c'] ?? 0) === 0;
}

/**
 * Validate a CSRF token from a POST request and stop the request if it doesn't match.
 */
function verify_csrf_or_die() {
    secure_session_start();
    $token = $_POST['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        die('Security check failed. Please refresh the page and try again.');
    }
}

/**
 * Simple per-IP, per-endpoint rate limiter backed by the api_logs table.
 * Returns true when the caller has exceeded the allowed request count.
 *
 * @param mysqli $conn
 * @param string $ip
 * @param string $endpoint
 * @param int    $max_per_minute
 * @return bool True if the caller IS rate limited (should be blocked).
 */
function is_rate_limited($conn, $ip, $endpoint, $max_per_minute = 10) {
    if (empty($ip)) return false; // fail open if we truly can't identify the caller

    $count = 0;
    try {
        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM api_logs WHERE ip_address = ? AND endpoint = ? AND request_time > (NOW() - INTERVAL 1 MINUTE)");
        if ($stmt) {
            $stmt->bind_param("ss", $ip, $endpoint);
            $stmt->execute();
            $count = (int)($stmt->get_result()->fetch_assoc()['count'] ?? 0);
            $stmt->close();
        }
    } catch (Exception $e) {
        return false; // fail open on unexpected DB errors rather than locking everyone out
    }

    // Log this attempt regardless of outcome so the window stays accurate.
    $stmt = $conn->prepare("INSERT INTO api_logs (ip_address, endpoint) VALUES (?, ?)");
    if ($stmt) {
        $stmt->bind_param("ss", $ip, $endpoint);
        $stmt->execute();
        $stmt->close();
    }

    return $count >= $max_per_minute;
}

/**
 * Strip characters that could be used for header/log injection when a value
 * (e.g. a client-supplied domain) is later embedded in an email subject or header.
 */
function sanitize_header_value($value) {
    return trim(preg_replace('/[\r\n\t]+/', ' ', (string)$value));
}
