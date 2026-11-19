<?php
/** Read-only print preview for a named staff account handover. */
require_once __DIR__ . '/../../includes/security_headers.php';
require_once __DIR__ . '/../../includes/session_config.php';
require_once __DIR__ . '/../../includes/security.php';
require_once __DIR__ . '/../../connection/db_config.php';
require_once __DIR__ . '/../../includes/app_context.php';
require_once __DIR__ . '/../../includes/StaffService.php';

requireLogin($_SERVER['REQUEST_URI'] ?? null);
if (!checkPermission('staff_management')) {
    http_response_code(403);
    exit('Access denied.');
}

$institution = requireInstitutionApproval($conn, getLoginUrl());
$institutionId = (int)$institution['id'];
$staffId = (int)($_GET['id'] ?? 0);
$staff = (new StaffService($conn))->getAccessHandoverData(
    $institutionId, $staffId, (string)($_SESSION['role'] ?? '')
);
if (!$staff) {
    http_response_code(404);
    exit('Active staff account not found or access restricted.');
}

$appBase = getAppBaseUrl();
$institutionName = trim((string)($institution['institution_name'] ?? $institution['name'] ?? '')) ?: 'Jinnah Polytechnic Institute';
$logoUrl = '';
$root = realpath(__DIR__ . '/../..');
foreach (['logo_small_path', 'logo_path'] as $key) {
    $relative = ltrim(str_replace('\\', '/', trim((string)($institution[$key] ?? ''))), '/');
    if ($relative === '' || !preg_match('/\.(png|jpe?g|webp|svg)$/i', $relative)) continue;
    $candidate = realpath(($root ?: '') . DIRECTORY_SEPARATOR . $relative);
    if ($root && $candidate && str_starts_with($candidate, $root . DIRECTORY_SEPARATOR) && is_file($candidate)) {
        $logoUrl = $appBase . str_replace('%2F', '/', rawurlencode($relative));
        break;
    }
}
$e = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');

require __DIR__ . '/../views/settings/staff/access_handover_print.php';
