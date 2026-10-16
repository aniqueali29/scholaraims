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

// 1. AUTHENTICATION CHECK
requireLogin($_SERVER['REQUEST_URI'] ?? null, true, ['success' => false, 'message' => 'Session expired. Please login again.']);

// 2. CSRF VALIDATION
$csrf_token = $_POST['csrf_token'] ?? '';
if (empty($csrf_token) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrf_token)) {
    die(json_encode(['success' => false, 'message' => 'Security token invalid. Please refresh the page.']));
}

// 3. AUTHORIZATION CHECK
if (!checkPermission('module_management')) {
    echo json_encode(['success' => false, 'message' => "Access Denied: Administrative privileges required."]);
    exit;
}

$institution = requireInstitutionApproval($conn, '../institution_register.php');
$institution_id = (int)$institution['id'];
$action = $_POST['action'] ?? '';

if ($action === 'update_all_modules') {
    $moduleService = new ModuleService($conn);
    $userEmail = $_SESSION['email'] ?? 'System';
    echo json_encode($moduleService->updateAllModules(
        $institution_id,
        trim($_POST['institution_modules'] ?? ''),
        trim($_POST['student_portal_modules'] ?? ''),
        $userEmail
    ));
    exit;
} elseif ($action === 'update_modules') {
    $modules_str = trim($_POST['modules'] ?? '');
    $moduleService = new ModuleService($conn);
    $userEmail = $_SESSION['email'] ?? 'System';

    $result = $moduleService->updateEnabledModules($institution_id, $modules_str, $userEmail);
    echo json_encode($result);
    exit;
} elseif ($action === 'update_student_portal_modules') {
    $modules_str = trim($_POST['modules'] ?? '');
    $moduleService = new ModuleService($conn);
    $userEmail = $_SESSION['email'] ?? 'System';

    echo json_encode($moduleService->updateStudentPortalModules($institution_id, $modules_str, $userEmail));
    exit;
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid action requested.']);
    exit;
}
