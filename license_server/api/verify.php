<?php
/**
 * License Verification Endpoint (Envato-style, purchase-code based)
 * Path: /api/verify.php
 */
header('Content-Type: application/json');
require_once __DIR__ . '/../config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    die(json_encode(['status' => 'error', 'message' => 'Invalid Request']));
}

$pc = trim($_POST['purchase_code'] ?? '');
$domain = trim($_POST['domain'] ?? '');
$token = trim($_POST['token'] ?? '');

if (empty($pc) || empty($domain) || empty($token)) {
    die(json_encode(['status' => 'error', 'message' => 'Missing required fields']));
}

// 1. Verify request signature
$expected_token = hash_hmac('sha256', $pc . $domain, L_SECRET_KEY);
if (!hash_equals($expected_token, $token)) {
    die(json_encode(['status' => 'error', 'message' => 'Invalid Request Signature']));
}

// 2. Look up by purchase code
$stmt = $l_conn->prepare("SELECT * FROM licenses WHERE purchase_code = ?");
$stmt->bind_param("s", $pc);
$stmt->execute();
$license = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$license) {
    die(json_encode(['status' => 'error', 'message' => 'Invalid License Key']));
}

// 3. Domain move / collision detection
if (!empty($license['domain']) && $license['domain'] !== $domain) {
    $last_check_time = $license['last_check'] ? strtotime($license['last_check']) : false;
    $time_diff = $last_check_time ? (time() - $last_check_time) : PHP_INT_MAX;

    if ($time_diff < 1800) {
        // Suspicious collision: domain changed within 30 minutes of last check.
        $stmt = $l_conn->prepare("UPDATE licenses SET domain = ?, last_check = NOW(), collision_count = collision_count + 1 WHERE purchase_code = ?");
        $stmt->bind_param("ss", $domain, $pc);
        $stmt->execute();
        $stmt->close();

        if ($license['collision_count'] >= 2) { // this update makes it the 3rd collision
            $flag_stmt = $l_conn->prepare("UPDATE licenses SET is_flagged = 1 WHERE purchase_code = ?");
            $flag_stmt->bind_param("s", $pc);
            $flag_stmt->execute();
            $flag_stmt->close();
        }
    } else {
        $stmt = $l_conn->prepare("UPDATE licenses SET domain = ?, last_check = NOW() WHERE purchase_code = ?");
        $stmt->bind_param("ss", $domain, $pc);
        $stmt->execute();
        $stmt->close();
    }
} else {
    $stmt = $l_conn->prepare("UPDATE licenses SET last_check = NOW() WHERE id = ?");
    $stmt->bind_param("i", $license['id']);
    $stmt->execute();
    $stmt->close();
}

if ($license['status'] !== 'active') {
    die(json_encode(['status' => 'inactive', 'message' => 'License Blocked/Expired']));
}

die(json_encode([
    'status' => 'active',
    'data' => [
        'purchase_code' => $pc,
        'domain' => $domain,
        'status' => 'active',
        'envato_username' => $license['envato_username'],
        'activation_header' => date('Y-m-d H:i:s'),
    ],
]));
