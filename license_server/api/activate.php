<?php
/**
 * License Activation Endpoint (Envato-style, purchase-code based)
 * Path: /api/activate.php
 *
 * NOTE: This endpoint uses a different schema (purchase_code / envato_username)
 * than the admin-issued licenses in licenses.php (license_key / email). Keep
 * that in mind if both are pointed at the same `licenses` table — they are
 * two separate activation flows sharing one table.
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
$domain = sanitize_header_value($domain); // strip CRLF before it can reach an email header/subject
$user_clean = sanitize_header_value($user);

if (empty($pc) || empty($user) || empty($domain)) {
    die(json_encode(['status' => 'error', 'message' => 'Missing required fields']));
}

// 1. Enforce 'One User = One License' Policy
$stmt = $l_conn->prepare("SELECT * FROM licenses WHERE envato_username = ?");
$stmt->bind_param("s", $user);
$stmt->execute();
$existing_user_license = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($existing_user_license && $existing_user_license['purchase_code'] !== $pc) {
    die(json_encode(['status' => 'error', 'message' => 'This account already has a registered license (max 1).']));
}

// 2. Look up the purchase code
$stmt = $l_conn->prepare("SELECT * FROM licenses WHERE purchase_code = ?");
$stmt->bind_param("s", $pc);
$stmt->execute();
$license = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$license) {
    // -------------------------------------------------------------------
    // IMPORTANT / OPEN ISSUE: any purchase code that is not already in the
    // database is currently accepted and auto-activated as a brand new
    // license. That means this endpoint does NOT actually verify the code
    // against Envato (or any other source of truth) — it trusts whatever
    // the client sends. If Scholar Aims licenses are meant to be sold and
    // gated by a real purchase, this call should verify $pc against the
    // Envato "Verify Purchase" API (or your own order system) BEFORE
    // inserting a row, and reject unknown codes instead of creating one.
    // Left as-is here because that requires an Envato API token this
    // audit doesn't have access to — flagging it rather than guessing.
    // -------------------------------------------------------------------
    $stmt = $l_conn->prepare("INSERT INTO licenses (purchase_code, envato_username, domain, ip_address, status, activation_date) VALUES (?, ?, ?, ?, 'active', NOW())");
    $stmt->bind_param("ssss", $pc, $user, $domain, $ip);

    if ($stmt->execute()) {
        $stmt->close();

        $subject = "New License Activated: " . $domain;
        $body = "A new customer has activated your software!\n\n"
              . "User: $user_clean\nDomain: $domain\nPurchase Code: $pc\nIP Address: $ip\n\n"
              . "Manage this license in the admin portal.";
        @mail(APP_ADMIN_EMAIL, $subject, $body, "From: " . APP_MAIL_FROM);

        die(json_encode([
            'status' => 'active',
            'message' => 'Licensed Successfully',
            'data' => [
                'purchase_code' => $pc,
                'status' => 'active',
                'envato_username' => $user,
                'activation_date' => date('Y-m-d H:i:s'),
            ],
        ]));
    }

    $stmt->close();
    die(json_encode(['status' => 'error', 'message' => 'Storage Error']));
}

// 3. Existing purchase code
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
