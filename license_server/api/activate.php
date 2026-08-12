<?php
/**
 * License Activation Endpoint (purchase-code based)
 * Path: /api/activate.php
 */
header('Content-Type: application/json');
require_once __DIR__ . '/../config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    die(json_encode(['status' => 'error', 'message' => 'Invalid Request']));
}

$ip = $_SERVER['REMOTE_ADDR'] ?? '';

if (is_rate_limited($l_conn, $ip, 'activate', 3)) {
    http_response_code(429);
    die(json_encode(['status' => 'error', 'message' => 'Too many requests. Please try again in a minute.']));
}

$pc = trim($_POST['purchase_code'] ?? '');
$user = trim($_POST['envato_username'] ?? '');
$domain = preg_replace('/^https?:\/\//', '', trim($_POST['domain'] ?? ''));
$domain = sanitize_header_value($domain);

if (empty($pc) || empty($user) || empty($domain)) {
    die(json_encode(['status' => 'error', 'message' => 'Missing required fields']));
}

$stmt = $l_conn->prepare("SELECT * FROM licenses WHERE envato_username = ?");
$stmt->bind_param("s", $user);
$stmt->execute();
$existing_user_license = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($existing_user_license && $existing_user_license['purchase_code'] !== $pc) {
    die(json_encode(['status' => 'error', 'message' => 'This account already has a registered license (max 1).']));
}

$stmt = $l_conn->prepare("SELECT * FROM licenses WHERE purchase_code = ?");
$stmt->bind_param("s", $pc);
$stmt->execute();
$license = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$license) {
    die(json_encode(['status' => 'invalid', 'message' => 'Purchase code is not recognized.']));
}

if ($license['status'] !== 'active') {
    die(json_encode(['status' => 'error', 'message' => 'License is blocked or expired']));
}

$stmt = $l_conn->prepare("UPDATE licenses SET domain = ?, ip_address = ?, last_check = NOW() WHERE purchase_code = ?");
$stmt->bind_param("sss", $domain, $ip, $pc);
$stmt->execute();
$stmt->close();

die(json_encode([
    'status' => 'active',
    'data' => [
        'purchase_code' => $pc,
        'status' => 'active',
        'envato_username' => $license['envato_username'],
        'activation_date' => $license['activation_date'],
    ],
]));

