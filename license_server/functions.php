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
 * Generate a 160-bit Base32 secret compatible with standard authenticator apps.
 */
function license_server_generate_totp_secret(): string {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $secret = '';
    for ($i = 0; $i < 32; $i++) {
        $secret .= $alphabet[random_int(0, 31)];
    }
    return $secret;
}

function license_server_base32_decode(string $value): string {
    $value = strtoupper(trim($value));
    if ($value === '' || !preg_match('/^[A-Z2-7]+$/', $value)) {
        return '';
    }

    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $buffer = 0;
    $bits = 0;
    $output = '';
    foreach (str_split($value) as $character) {
        $buffer = ($buffer << 5) | strpos($alphabet, $character);
        $bits += 5;
        while ($bits >= 8) {
            $bits -= 8;
            $output .= chr(($buffer >> $bits) & 0xff);
        }
    }
    return $output;
}

function license_server_totp_code(string $secret, int $timeSlice): string {
    $key = license_server_base32_decode($secret);
    if ($key === '') {
        return '';
    }
    $hmac = hash_hmac('sha1', pack('N2', 0, $timeSlice), $key, true);
    $offset = ord($hmac[19]) & 0x0f;
    $value = unpack('N', substr($hmac, $offset, 4))[1] & 0x7fffffff;
    return str_pad((string)($value % 1000000), 6, '0', STR_PAD_LEFT);
}

function license_server_verify_totp(string $secret, string $code, ?int $timestamp = null): bool {
    $code = trim($code);
    if (!preg_match('/^\d{6}$/', $code)) {
        return false;
    }
    $timeSlice = intdiv($timestamp ?? time(), 30);
    foreach ([-1, 0, 1] as $offset) {
        $expected = license_server_totp_code($secret, $timeSlice + $offset);
        if ($expected !== '' && hash_equals($expected, $code)) {
            return true;
        }
    }
    return false;
}

/** Encrypt a TOTP secret with a controller-only key before persistence. */
function license_server_encrypt_totp_secret(string $secret): string {
    $key = hash('sha256', L_SECRET_KEY, true);
    $iv = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt($secret, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    if ($ciphertext === false) {
        throw new RuntimeException('Unable to protect two-factor secret.');
    }
    return 'TOTP1.' . base64_encode($iv . $tag . $ciphertext);
}

function license_server_decrypt_totp_secret(?string $payload): string {
    if (!is_string($payload) || !str_starts_with($payload, 'TOTP1.')) {
        return '';
    }
    $raw = base64_decode(substr($payload, 6), true);
    if ($raw === false || strlen($raw) < 29) {
        return '';
    }
    $key = hash('sha256', L_SECRET_KEY, true);
    $iv = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $ciphertext = substr($raw, 28);
    $secret = openssl_decrypt($ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    return is_string($secret) && preg_match('/^[A-Z2-7]{32}$/', $secret) ? $secret : '';
}

function license_server_generate_recovery_codes(): array {
    $codes = [];
    for ($i = 0; $i < 10; $i++) {
        $value = strtoupper(bin2hex(random_bytes(5)));
        $codes[] = substr($value, 0, 5) . '-' . substr($value, 5);
    }
    return $codes;
}

function license_server_hash_recovery_codes(array $codes): string {
    return json_encode(array_map(static fn(string $code): string => password_hash($code, PASSWORD_DEFAULT), $codes), JSON_THROW_ON_ERROR);
}

function license_server_decode_recovery_codes(?string $payload): array {
    $codes = json_decode((string)$payload, true);
    return is_array($codes) ? array_values(array_filter($codes, 'is_string')) : [];
}

/** Returns the matching recovery-code index, or null when the code is invalid. */
function license_server_find_recovery_code(array $hashes, string $code): ?int {
    $code = strtoupper(trim($code));
    foreach ($hashes as $index => $hash) {
        if (password_verify($code, $hash)) {
            return $index;
        }
    }
    return null;
}

/** @return array{method:string,recovery_hashes?:array<int,string>,recovery_index?:int}|null */
function license_server_verify_admin_two_factor(array $admin, string $code): ?array {
    $secret = license_server_decrypt_totp_secret($admin['two_factor_secret'] ?? null);
    if ($secret !== '' && license_server_verify_totp($secret, $code)) {
        return ['method' => 'authenticator'];
    }

    $hashes = license_server_decode_recovery_codes($admin['two_factor_recovery_codes'] ?? null);
    $index = license_server_find_recovery_code($hashes, $code);
    if ($index !== null) {
        return ['method' => 'recovery_code', 'recovery_hashes' => $hashes, 'recovery_index' => $index];
    }
    return null;
}

function license_server_consume_recovery_code(mysqli $conn, int $adminId, array $hashes, int $index): void {
    unset($hashes[$index]);
    $remaining = json_encode(array_values($hashes), JSON_THROW_ON_ERROR);
    $stmt = $conn->prepare('UPDATE admins SET two_factor_recovery_codes = ? WHERE id = ?');
    $stmt->bind_param('si', $remaining, $adminId);
    $stmt->execute();
    $stmt->close();
}

function license_server_complete_login(mysqli $conn, array $admin, string $method): void {
    $role = (string)($admin['role'] ?? '');
    if (!in_array($role, ['owner', 'admin', 'support'], true)) {
        throw new RuntimeException('Invalid license-server administrator role.');
    }
    session_regenerate_id(true);
    $_SESSION['l_admin_logged_in'] = true;
    $_SESSION['l_admin_id'] = (int)$admin['id'];
    $_SESSION['l_admin_email'] = $admin['email'];
    $_SESSION['l_admin_role'] = $role;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $_SESSION['l_admin_last_activity'] = time();
    unset($_SESSION['l_2fa_pending_admin_id'], $_SESSION['l_2fa_pending_started_at']);

    $stmt = $conn->prepare('UPDATE admins SET last_login = NOW() WHERE id = ?');
    $stmt->bind_param('i', $admin['id']);
    $stmt->execute();
    $stmt->close();
    log_admin_activity($conn, 'login', 'Successful login via ' . $method);
}

function license_server_two_factor_required(mysqli $conn): bool {
    static $required = null;
    if ($required !== null) {
        return $required;
    }
    try {
        $stmt = $conn->prepare("SELECT setting_value FROM license_server_settings WHERE setting_key = 'require_two_factor' LIMIT 1");
        $stmt->execute();
        $value = $stmt->get_result()->fetch_assoc()['setting_value'] ?? '0';
        $stmt->close();
        $required = $value === '1';
    } catch (Throwable $e) {
        // A missing migration must not lock existing operators out of the server.
        $required = false;
    }
    return $required;
}

function license_server_set_two_factor_required(mysqli $conn, bool $required): void {
    $value = $required ? '1' : '0';
    $stmt = $conn->prepare("INSERT INTO license_server_settings (setting_key, setting_value) VALUES ('require_two_factor', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    $stmt->bind_param('s', $value);
    $stmt->execute();
    $stmt->close();
}

/**
 * Determine whether an email currently holds a portal license eligible for add-ons.
 */
function has_active_portal_license(mysqli $conn, string $email): bool {
    $stmt = $conn->prepare("SELECT expires, activation_date FROM licenses WHERE email = ? AND status = 'active'");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $licenses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($licenses as $license) {
        if (($license['expires'] ?? 'lifetime') === 'lifetime' || empty($license['activation_date'])) {
            return true;
        }

        try {
            $expiresAt = (new DateTimeImmutable($license['activation_date']))->modify('+' . $license['expires']);
            if ($expiresAt > new DateTimeImmutable()) {
                return true;
            }
        } catch (Exception $e) {
            continue;
        }
    }

    return false;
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

    $lastActivity = (int)($_SESSION['l_admin_last_activity'] ?? 0);
    if ($lastActivity > 0 && time() - $lastActivity > L_SESSION_TIMEOUT) {
        $_SESSION = [];
        session_destroy();
        header('Location: login.php?expired=1');
        exit;
    }

    if (isset($l_conn) && $l_conn instanceof mysqli) {
        $stmt = $l_conn->prepare("SELECT is_active, role, two_factor_enabled FROM admins WHERE id = ?");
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
        if (!in_array($row['role'] ?? '', ['owner', 'admin', 'support'], true)) {
            $_SESSION = [];
            session_destroy();
            header('Location: login.php?invalid_role=1');
            exit;
        }
        $_SESSION['l_admin_role'] = $row['role'];

        $currentPage = basename((string)($_SERVER['PHP_SELF'] ?? ''));
        if (license_server_two_factor_required($l_conn) && (int)($row['two_factor_enabled'] ?? 0) !== 1
            && !in_array($currentPage, ['security.php', 'logout.php'], true)) {
            $_SESSION['l_2fa_enrollment_required'] = true;
            header('Location: security.php');
            exit;
        }
    }

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    $_SESSION['l_admin_last_activity'] = time();
}

function license_server_current_role(): string {
    return in_array($_SESSION['l_admin_role'] ?? '', ['owner', 'admin', 'support'], true)
        ? $_SESSION['l_admin_role']
        : '';
}

function license_server_require_role(array $allowedRoles): void {
    if (!in_array(license_server_current_role(), $allowedRoles, true)) {
        http_response_code(403);
        exit('Access denied. Your account does not have permission for this action.');
    }
}

/**
 * Record an admin action in admin_activity_log. Never fatal — logging must
 * not be able to block the action it's logging.
 */
function log_admin_activity($conn, $action, $details = '') {
    if (php_sapi_name() !== 'cli') {
        secure_session_start();
        $admin_id = $_SESSION['l_admin_id'] ?? null;
        $admin_email = $_SESSION['l_admin_email'] ?? null;
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    } else {
        $admin_id = null;
        $admin_email = 'system (cron)';
        $ip = '127.0.0.1';
    }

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
 * Store a one-time message before redirecting after a state-changing request.
 */
function license_server_redirect_with_flash(string $page, string $message, string $type = 'success'): void {
    secure_session_start();
    $_SESSION['license_server_flash'][$page] = [
        'message' => $message,
        'type' => $type,
    ];
    header('Location: ' . $page, true, 303);
    exit;
}

/**
 * Retrieve and clear a one-time Post/Redirect/Get message.
 */
function license_server_take_flash(string $page): ?array {
    secure_session_start();
    $flash = $_SESSION['license_server_flash'][$page] ?? null;
    unset($_SESSION['license_server_flash'][$page]);
    return is_array($flash) ? $flash : null;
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
function is_rate_limited($conn, $identifier, $endpoint, $max_per_minute = 10) {
    $identifier = trim((string)$identifier);
    if ($identifier === '') {
        $identifier = 'unknown';
    }

    $bucketKey = hash('sha256', $endpoint . "\n" . $identifier);
    try {
        $stmt = $conn->prepare(
            "INSERT INTO license_rate_limits (bucket_key, endpoint, window_started_at, attempt_count, updated_at)
             VALUES (?, ?, NOW(), 1, NOW())
             ON DUPLICATE KEY UPDATE
                attempt_count = IF(window_started_at <= DATE_SUB(NOW(), INTERVAL 60 SECOND), 1, attempt_count + 1),
                window_started_at = IF(window_started_at <= DATE_SUB(NOW(), INTERVAL 60 SECOND), NOW(), window_started_at),
                updated_at = NOW()"
        );
        if (!$stmt) {
            throw new RuntimeException('Rate-limit statement could not be prepared.');
        }
        $stmt->bind_param('ss', $bucketKey, $endpoint);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare('SELECT attempt_count FROM license_rate_limits WHERE bucket_key = ?');
        $stmt->bind_param('s', $bucketKey);
        $stmt->execute();
        $count = (int)($stmt->get_result()->fetch_assoc()['attempt_count'] ?? PHP_INT_MAX);
        $stmt->close();
    } catch (Throwable $e) {
        error_log('[Scholar Aims] rate limit failure: ' . $e->getMessage());
        return true;
    }

    return $count > $max_per_minute;
}

/**
 * Strip characters that could be used for header/log injection when a value
 * (e.g. a client-supplied domain) is later embedded in an email subject or header.
 */
function sanitize_header_value($value) {
    return trim(preg_replace('/[\r\n\t]+/', ' ', (string)$value));
}
