<?php
/**
 * ScholarAIMS - Academic Performance AJAX Dispatcher
 * Thin controller managing authentication, authorization, CSRF, and domain service delegation.
 */

header('Content-Type: application/json');
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/PerformanceService.php');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Session expired. Please log in again.']);
    exit;
}

if (($_SESSION['role'] ?? '') === 'student' || !empty($_SESSION['student_id'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Permission Denied']);
    exit;
}

$inst_check = checkInstitutionApproval($conn);
if (!$inst_check['approved'] || empty($inst_check['institution'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => $inst_check['message'] ?? 'Institution is not approved']);
    exit;
}

$institution = $inst_check['institution'];
$GLOBALS['institution'] = $institution;
date_default_timezone_set($institution['timezone'] ?? 'Asia/Karachi');

$institution_id = (int)$institution['id'];
$action = $_POST['action'] ?? '';

if (empty($_SESSION['csrf_token']) || empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid security token']);
    exit;
}

if (!checkPermission('performance')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Permission Denied']);
    exit;
}

switch ($action) {
    case 'get_performance_history':
        $res = PerformanceService::getPerformanceHistory($conn, $institution_id, $_POST, $institution);
        echo json_encode($res);
        break;

    case 'get_session_filters':
        $res = PerformanceService::getSessionFilters($conn, $institution_id, $_POST);
        echo json_encode($res);
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        break;
}
exit;
