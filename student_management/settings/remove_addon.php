<?php
define('SUPPRESS_ERROR_HANDLER', true);
ini_set('display_errors', 0);

header('Content-Type: application/json');
require_once('../../includes/security_headers.php');
include('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/security.php');
require_once('../../includes/app_context.php');
require_once('../../includes/ModuleService.php');

// 1. AUTH CHECK
requireLogin($_SERVER['REQUEST_URI'] ?? null, true, ['success' => false, 'message' => 'Session expired. Please login again.']);

if (!checkPermission('module_management')) {
    echo json_encode(['success' => false, 'message' => "Access Denied: Administrative privileges required."]);
    exit;
}

$institution = requireInstitutionApproval($conn, '../institution_register.php');
$institution_id = (int)$institution['id'];

// 2. CSRF CHECK
$csrf_token = $_POST['csrf_token'] ?? '';
if (empty($csrf_token) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrf_token)) {
    die(json_encode(['success' => false, 'message' => 'Invalid security token.']));
}

$addon = $_POST['addon'] ?? '';
$moduleService = new ModuleService($conn);
$userEmail = $_SESSION['email'] ?? 'System';

$result = $moduleService->removeAddon($institution_id, $addon, $userEmail);
echo json_encode($result);
exit;
