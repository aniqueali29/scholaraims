<?php
define('SUPPRESS_ERROR_HANDLER', true);
ini_set('display_errors', '0');
header('Content-Type: application/json');
require_once '../../includes/security_headers.php';
require_once '../../connection/db_config.php';
require_once '../../includes/session_config.php';
require_once '../../includes/security.php';
require_once '../../includes/app_context.php';
require_once '../../includes/AddonLicenseService.php';
require_once '../../includes/license_helper.php';

requireLogin($_SERVER['REQUEST_URI'] ?? null, true, ['success' => false, 'message' => 'Session expired. Please login again.']);

if (!checkPermission('module_management')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access denied.']);
    exit;
}
if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Security token invalid.']);
    exit;
}

$institution = requireInstitutionApproval($conn, '../institution_register.php');
$portalLicense = LicenseHelper::getLicenseData();
$portalLicenseEmail = (string)($portalLicense['email'] ?? '');
$result = AddonLicenseService::activateSmsPro(
    $conn,
    (int)$institution['id'],
    (string)($_POST['license_key'] ?? ''),
    (string)($_POST['activation_token'] ?? ''),
    $portalLicenseEmail,
    (string)($_SESSION['email'] ?? 'System')
);
http_response_code($result['code'] ?? ($result['success'] ? 200 : 400));
unset($result['code']);
echo json_encode($result);
