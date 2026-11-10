<?php
/**
 * ScholarAIMS - Addon Package Installer Controller
 * Deconstructed from monolithic installer into Service-Layer Architecture (ModuleService).
 */
define('SUPPRESS_ERROR_HANDLER', true);
ini_set('display_errors', 0);
header('Content-Type: application/json');
require_once('../../includes/security_headers.php');
include('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/security.php');
require_once('../../includes/app_context.php');
require_once('../../includes/ModuleService.php');

// 1. Auth & Permission Check
requireLogin($_SERVER['REQUEST_URI'] ?? null, true, ['success' => false, 'message' => 'Session expired. Please login again.']);

if (!checkPermission('module_management')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => "Access Denied: Administrative privileges required."]);
    exit;
}

$institution = requireInstitutionApproval($conn, '../institution_register.php');
$institution_id = (int)$institution['id'];

// 2. CSRF Token Validation
$csrf_token = $_POST['csrf_token'] ?? '';
if (empty($csrf_token) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrf_token)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Security token invalid.']);
    exit;
}

// 3. Delegate Addon Verification & Installation to ModuleService
$moduleService = new ModuleService($conn);
$userEmail = $_SESSION['email'] ?? 'System';
$file = $_FILES['addon_zip'] ?? [];

$result = $moduleService->installAddon($institution_id, $file, $userEmail);
http_response_code($result['code'] ?? ($result['success'] ? 200 : 400));
unset($result['code']);
echo json_encode($result);
exit;
