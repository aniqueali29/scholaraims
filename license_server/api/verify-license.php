<?php
/**
 * License Verification Endpoint (Scholar Aims Licensing API)
 * Path: /api/verify-license.php
 */
header('Content-Type: application/json');
require_once __DIR__ . '/../config.php';

function claimLegacyLicenseInstance(mysqli $conn, int $licenseId, string $domain, string $instanceId, string $ip, string $institutionName): bool
{
    $stmt = $conn->prepare("UPDATE licenses SET instance_id = ?, ip_address = ?, last_check = NOW(), institution_name = ? WHERE id = ? AND domain = ? AND (instance_id IS NULL OR instance_id = '')");
    $stmt->bind_param('sssis', $instanceId, $ip, $institutionName, $licenseId, $domain);
    $stmt->execute();
    $claimed = $stmt->affected_rows === 1;
    $stmt->close();
    if ($claimed) {
        return true;
    }

    $stmt = $conn->prepare('SELECT instance_id FROM licenses WHERE id = ? AND domain = ? LIMIT 1');
    $stmt->bind_param('is', $licenseId, $domain);
    $stmt->execute();
    $current = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return is_array($current) && hash_equals((string)($current['instance_id'] ?? ''), $instanceId);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    die(json_encode(['status' => 'error', 'message' => 'Invalid Request']));
}

// Rate limit: 20 requests/minute per IP (matches the comment/intent of this endpoint)
if (is_rate_limited($l_conn, $_SERVER['REMOTE_ADDR'] ?? '', 'verify', 20)) {
    http_response_code(429);
    die(json_encode(['status' => 'error', 'message' => 'Too many requests. Please slow down.']));
}

$license_key = strtoupper(preg_replace('/[^A-Z0-9-]/i', '', (string)($_POST['license_key'] ?? '')));
$email = strtolower(trim($_POST['email'] ?? ''));
$instance_id = trim($_POST['app_instance_id'] ?? '');

// Domain parsing / normalization
$domain_raw = trim($_POST['domain'] ?? '');
$domain_parts = @parse_url($domain_raw);
$domain = $domain_parts['host'] ?? $domain_parts['path'] ?? $domain_raw;
$domain = strtolower(trim(preg_replace('/^www\./i', '', $domain), '/ '));
$domain = substr($domain, 0, 255);

$ip = $_SERVER['REMOTE_ADDR'] ?? '';

if (empty($license_key) || empty($email)) {
    die(json_encode(['status' => 'error', 'message' => 'Missing license key or email']));
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    die(json_encode(['status' => 'error', 'message' => 'Invalid email format']));
}

if (!preg_match('/^[a-f0-9]{64}$/i', $instance_id) || $domain === '') {
    http_response_code(400);
    die(json_encode(['status' => 'error', 'message' => 'Invalid installation identity.']));
}

// 1. Signature & timestamp validation (anti-replay)
$client_token = $_POST['token'] ?? '';
$timestamp = (int)($_POST['timestamp'] ?? 0);
$current_time = time();
$request_type = $_POST['request_type'] ?? 'check';

if ($timestamp <= 0 || abs($current_time - $timestamp) > 600) {
    die(json_encode(['status' => 'error', 'message' => 'Request expired. Please check server time.']));
}

// Backward Compatibility: If client passed an HMAC token, verify with server secret
if (!empty($client_token) && defined('L_SECRET_KEY') && L_SECRET_KEY !== '') {
    $signed_payload = implode('|', [$license_key, $domain, $timestamp, $instance_id]);
    $expected_token = hash_hmac('sha256', $signed_payload, L_SECRET_KEY);
    $legacy_token = hash_hmac('sha256', $license_key . $domain . $timestamp, L_SECRET_KEY);
    if (!hash_equals($expected_token, $client_token) && !hash_equals($legacy_token, $client_token)) {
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

if (($license['expires'] ?? 'lifetime') !== 'lifetime' && !empty($license['activation_date'])) {
    try {
        $expiresAt = (new DateTimeImmutable($license['activation_date']))->modify('+' . $license['expires']);
        if ($expiresAt <= new DateTimeImmutable()) {
            http_response_code(403);
            die(json_encode(['status' => 'expired', 'message' => 'This license has expired.']));
        }
    } catch (Exception $e) {
        http_response_code(500);
        die(json_encode(['status' => 'error', 'message' => 'License expiry configuration is invalid.']));
    }
}

// 3. Domain & lifecycle management
$institution_name = trim($_POST['institution_name'] ?? '');

if (!in_array($request_type, ['activate', 'check'], true)) {
    http_response_code(400);
    die(json_encode(['status' => 'error', 'message' => 'Invalid license request type.']));
}

$hasExistingDomain = !empty($license['domain']);

if ($request_type === 'activate') {
    if (!$hasExistingDomain) {
        // First activation on an unassigned license
        if (empty($license['activation_token'])) {
            http_response_code(403);
            die(json_encode([
                'status' => 'migration_required',
                'message' => 'This legacy license needs a support-issued activation secret before it can be assigned.',
            ]));
        } else {
            $supplied_token = trim($_POST['activation_token'] ?? '');
            $stored_token = (string)$license['activation_token'];
            $token_valid = false;
            if ($supplied_token !== '') {
                $token_valid = password_verify($supplied_token, $stored_token)
                    || hash_equals($stored_token, hash('sha256', $supplied_token))
                    || hash_equals($stored_token, $supplied_token);
            }
            if (!$token_valid) {
                http_response_code(403);
                die(json_encode([
                    'status' => 'error',
                    'message' => 'Invalid or missing activation secret.',
                ]));
            }
        }
        $stmt = $l_conn->prepare("UPDATE licenses SET domain = ?, instance_id = ?, ip_address = ?, activation_date = NOW(), last_check = NOW(), institution_name = ?, activation_token = NULL WHERE id = ? AND (domain IS NULL OR domain = '') AND activation_token = ?");
        $stmt->bind_param("ssssis", $domain, $instance_id, $ip, $institution_name, $license['id'], $stored_token);
        $stmt->execute();
        $claimed = $stmt->affected_rows === 1;
        $stmt->close();
        if (!$claimed) {
            http_response_code(409);
            die(json_encode([
                'status' => 'migration_required',
                'message' => 'This activation secret was already consumed by another installation. Contact support if the assignment is unexpected.',
            ]));
        }
    } else {
        // Re-activation on an already-activated license:
        // Must match already registered domain
        if (!hash_equals((string)$license['domain'], $domain)) {
            $collision_reason = $license['domain'];
            die(json_encode([
                'status' => 'migration_required',
                'message' => 'This license is registered to another installation (' . $collision_reason . '). A support-approved reset is required before transfer.',
            ]));
        }

        // Same domain: upgrade legacy instance binding or refresh
        if (empty($license['instance_id'])) {
            if (!claimLegacyLicenseInstance($l_conn, (int)$license['id'], $domain, $instance_id, $ip, $institution_name)) {
                die(json_encode([
                    'status' => 'migration_required',
                    'message' => 'This license was concurrently registered to another installation. A support-approved reset is required before transfer.',
                ]));
            }
        } elseif (!hash_equals((string)$license['instance_id'], $instance_id)) {
            die(json_encode([
                'status' => 'migration_required',
                'message' => 'This license is registered to another installation. A support-approved reset is required before transfer.',
            ]));
        } else {
            $stmt = $l_conn->prepare("UPDATE licenses SET last_check = NOW(), ip_address = ?, institution_name = ? WHERE id = ?");
            $stmt->bind_param("ssi", $ip, $institution_name, $license['id']);
            $stmt->execute();
            $stmt->close();
        }
    }
} elseif (!$hasExistingDomain) {
    http_response_code(403);
    die(json_encode([
        'status' => 'activation_required',
        'message' => 'License must be activated before verification checks can bind an installation.',
    ]));
} elseif (!hash_equals((string)$license['domain'], $domain)) {
    $collision_reason = $license['domain'];
    die(json_encode([
        'status' => 'migration_required',
        'message' => 'This license is registered to another installation (' . $collision_reason . '). A support-approved reset is required before transfer.',
    ]));
} elseif (empty($license['instance_id'])) {
    // Licenses activated before instance binding was introduced remain on their
    // already-authorized domain and are upgraded once, without allowing a transfer.
    if (!claimLegacyLicenseInstance($l_conn, (int)$license['id'], $domain, $instance_id, $ip, $institution_name)) {
        die(json_encode([
            'status' => 'migration_required',
            'message' => 'This license was concurrently registered to another installation. A support-approved reset is required before transfer.',
        ]));
    }
} elseif (!hash_equals((string)$license['instance_id'], $instance_id)) {
    die(json_encode([
        'status' => 'migration_required',
        'message' => 'This license is registered to another installation. A support-approved reset is required before transfer.',
    ]));
} else {
    $stmt = $l_conn->prepare("UPDATE licenses SET last_check = NOW(), ip_address = ?, institution_name = ? WHERE id = ?");
    $stmt->bind_param("ssi", $ip, $institution_name, $license['id']);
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
