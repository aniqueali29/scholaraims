<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../config.php';

function addonLicenseResponse(string $status, string $message, int $code = 200): void {
    http_response_code($code);
    echo json_encode(['status' => $status, 'message' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    addonLicenseResponse('error', 'Invalid request.', 405);
}

if (is_rate_limited($l_conn, $_SERVER['REMOTE_ADDR'] ?? '', 'verify_addon', 20)) {
    addonLicenseResponse('error', 'Too many requests. Please slow down.', 429);
}

$addonSlug = trim((string)($_POST['addon_slug'] ?? ''));
$licenseKey = trim((string)($_POST['license_key'] ?? ''));
$customerEmail = strtolower(trim((string)($_POST['customer_email'] ?? '')));
$institutionId = filter_var($_POST['institution_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$appInstanceId = trim((string)($_POST['app_instance_id'] ?? ''));
$domainRaw = trim((string)($_POST['domain'] ?? ''));
$domainParts = @parse_url($domainRaw);
$domain = $domainParts['host'] ?? $domainParts['path'] ?? $domainRaw;
$domain = strtolower(trim(preg_replace('/^www\\./i', '', $domain), '/ '));

$stmt = $l_conn->prepare("SELECT id FROM addons WHERE slug = ? LIMIT 1");
$stmt->bind_param('s', $addonSlug);
$stmt->execute();
$addonExists = (bool)$stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$addonExists || $licenseKey === '' || strlen($licenseKey) > 96 || !filter_var($customerEmail, FILTER_VALIDATE_EMAIL) || $institutionId === false || !preg_match('/^SAI-[A-F0-9]{4}-[A-F0-9]{4}$/i', $appInstanceId) || $domain === '' || strlen($domain) > 255) {
    addonLicenseResponse('invalid', 'Invalid add-on activation details.', 400);
}

$stmt = $l_conn->prepare('SELECT id, customer_email, status, expires_at, domain, app_instance_id, activation_token, institution_id FROM addon_licenses WHERE license_key = ? AND addon_slug = ? LIMIT 1');
$stmt->bind_param('ss', $licenseKey, $addonSlug);
$stmt->execute();
$license = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$license || $license['status'] !== 'active') {
    addonLicenseResponse('invalid', 'The add-on license key is invalid or inactive.', 403);
}
if (!hash_equals(strtolower((string)$license['customer_email']), $customerEmail)) {
    addonLicenseResponse('invalid', 'This add-on key does not belong to the registered portal license email.', 403);
}
if (!has_active_portal_license($l_conn, $customerEmail)) {
    addonLicenseResponse('portal_inactive', 'The linked portal license is inactive or expired.', 403);
}
if (!empty($license['expires_at']) && strtotime($license['expires_at']) < time()) {
    addonLicenseResponse('expired', 'The add-on license has expired.', 403);
}

if (empty($license['app_instance_id'])) {
    $suppliedToken = trim((string)($_POST['activation_token'] ?? ''));
    $storedToken = (string)($license['activation_token'] ?? '');
    if ($storedToken === '' || $suppliedToken === '' || !password_verify($suppliedToken, $storedToken)) {
        addonLicenseResponse('invalid', 'Invalid or missing add-on activation secret. Contact licensing support if this is a legacy key.', 403);
    }
    $stmt = $l_conn->prepare("UPDATE addon_licenses SET domain = ?, app_instance_id = ?, institution_id = ?, activation_date = NOW(), last_check = NOW(), activation_token = NULL WHERE id = ? AND (app_instance_id IS NULL OR app_instance_id = '') AND activation_token = ?");
    $stmt->bind_param('ssiis', $domain, $appInstanceId, $institutionId, $license['id'], $storedToken);
    $stmt->execute();
    $claimed = $stmt->affected_rows === 1;
    $stmt->close();
    if (!$claimed) {
        addonLicenseResponse('assigned_elsewhere', 'This activation secret was already consumed by another portal.', 409);
    }
} elseif (!hash_equals((string)$license['app_instance_id'], $appInstanceId) || (int)$license['institution_id'] !== $institutionId || !hash_equals((string)$license['domain'], $domain)) {
    addonLicenseResponse('assigned_elsewhere', 'This add-on key is already assigned to another portal.', 403);
} else {
    $stmt = $l_conn->prepare('UPDATE addon_licenses SET last_check = NOW() WHERE id = ?');
    $stmt->bind_param('i', $license['id']);
    $stmt->execute();
    $stmt->close();
}

echo json_encode(['status' => 'valid', 'addon_slug' => $addonSlug, 'expires_at' => $license['expires_at'] ?: 'lifetime']);
