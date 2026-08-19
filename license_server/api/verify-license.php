<?php
/**
 * License Verification Endpoint (Scholar Aims Licensing API)
 * Path: /api/verify-license.php
 */
header('Content-Type: application/json');
require_once __DIR__ . '/../config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    die(json_encode(['status' => 'error', 'message' => 'Invalid Request']));
}

// Rate limit: 20 requests/minute per IP (matches the comment/intent of this endpoint)
if (is_rate_limited($l_conn, $_SERVER['REMOTE_ADDR'] ?? '', 'verify', 20)) {
    http_response_code(429);
    die(json_encode(['status' => 'error', 'message' => 'Too many requests. Please slow down.']));
}

$license_key = trim($_POST['license_key'] ?? '');
$email = trim($_POST['email'] ?? '');

// Domain parsing / normalization
$domain_raw = trim($_POST['domain'] ?? '');
$domain_parts = @parse_url($domain_raw);
$domain = $domain_parts['host'] ?? $domain_parts['path'] ?? $domain_raw;
$domain = preg_replace('/^www\./i', '', $domain);
$domain = trim($domain, '/ ');
$domain = substr($domain, 0, 255);

$ip = $_SERVER['REMOTE_ADDR'] ?? '';

if (empty($license_key) || empty($email)) {
    die(json_encode(['status' => 'error', 'message' => 'Missing license key or email']));
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    die(json_encode(['status' => 'error', 'message' => 'Invalid email format']));
}

// 1. Signature & timestamp validation (anti-replay)
$client_token = $_POST['token'] ?? '';
$timestamp = (int)($_POST['timestamp'] ?? 0);
$current_time = time();

if ($timestamp <= 0 || abs($current_time - $timestamp) > 600) {
    die(json_encode(['status' => 'error', 'message' => 'Request expired. Please check server time.']));
}

// Backward Compatibility: If client passed an HMAC token, verify with server secret
if (!empty($client_token) && defined('L_SECRET_KEY') && L_SECRET_KEY !== '') {
    $expected_token = hash_hmac('sha256', $license_key . $domain . $timestamp, L_SECRET_KEY);
    if (!hash_equals($expected_token, $client_token)) {
        die(json_encode(['status' => 'error', 'message' => 'Security signature mismatch.']));
    }
}

// 2. Database lookup
try {
    $stmt = $l_conn->prepare("SELECT * FROM licenses WHERE license_key = ? AND email = ?");
    $stmt->bind_param("ss", $license_key, $email);
    $stmt->execute();
    $license = $stmt->get_result()->fetch_assoc();
    $stmt->close();
} catch (Exception $e) {
    die(json_encode(['status' => 'error', 'message' => 'Internal Server Error.']));
}

if (!$license) {
    die(json_encode(['status' => 'invalid', 'message' => 'License key or email is incorrect.']));
}

if ($license['status'] === 'blocked') {
    die(json_encode(['status' => 'blocked', 'message' => 'This license has been suspended']));
}

// 3. Domain & lifecycle management
$request_type = $_POST['request_type'] ?? 'check';

if (empty($license['domain'])) {
    $stmt = $l_conn->prepare("UPDATE licenses SET domain = ?, ip_address = ?, activation_date = NOW(), last_check = NOW() WHERE id = ?");
    $stmt->bind_param("ssi", $domain, $ip, $license['id']);
    $stmt->execute();
    $stmt->close();
} elseif ($license['domain'] !== $domain) {
    if ($request_type === 'activate') {
        $stmt = $l_conn->prepare("UPDATE licenses SET domain = ?, ip_address = ?, last_check = NOW(), collision_count = collision_count + 1 WHERE id = ?");
        $stmt->bind_param("ssi", $domain, $ip, $license['id']);
        $stmt->execute();
        $stmt->close();

        if (($license['collision_count'] + 1) >= 5) {
            $f_stmt = $l_conn->prepare("UPDATE licenses SET is_flagged = 1 WHERE id = ?");
            $f_stmt->bind_param("i", $license['id']);
            $f_stmt->execute();
            $f_stmt->close();
        }
    } else {
        die(json_encode([
            'status' => 'migration_required',
            'message' => 'This license is registered to another domain (' . $license['domain'] . '). To migrate, please re-activate using your license key.',
        ]));
    }
} else {
    $stmt = $l_conn->prepare("UPDATE licenses SET last_check = NOW(), ip_address = ? WHERE id = ?");
    $stmt->bind_param("si", $ip, $license['id']);
    $stmt->execute();
    $stmt->close();
}

// 4. Success response. Trust is established by HTTPS + server-side DB/rate-limit checks.
die(json_encode([
    'status' => 'valid',
    'domain' => $domain,
    'license_type' => $license['license_type'] ?? 'single',
    'expires' => $license['expires'] ?? 'lifetime',
    'server_time' => time(),
]));
