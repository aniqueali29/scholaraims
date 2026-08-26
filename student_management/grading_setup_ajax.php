<?php
/**
 * ScholarAIMS - Grading Setup AJAX Controller
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/security.php');
require_once('../includes/GradingSetupService.php');

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    exit(json_encode(['status' => 'error', 'message' => 'Unauthorized']));
}

$institution    = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];

if ($_SESSION['role'] !== 'admin') {
    http_response_code(403);
    exit(json_encode(['status' => 'error', 'message' => 'Access Denied.']));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    exit(json_encode(['status' => 'error', 'message' => 'Invalid Request or CSRF token.']));
}

$action = trim($_POST['action'] ?? '');
$user_id = (int)$_SESSION['user_id'];

switch ($action) {
    case 'get_schemes':
        echo json_encode(['status' => 'success', 'data' => GradingSetupService::getGradingSchemesWithCategories($conn, $institution_id)]);
        break;

    case 'create_scheme':
        $name = trim($_POST['name'] ?? '');
        $res = GradingSetupService::createGradingScheme($conn, $institution_id, $name, $user_id);
        echo json_encode($res);
        break;

    case 'update_status':
        $scheme_id = (int)($_POST['scheme_id'] ?? 0);
        $status = trim($_POST['status'] ?? '');
        $res = GradingSetupService::updateGradingSchemeStatus($conn, $institution_id, $scheme_id, $status);
        echo json_encode($res);
        break;

    case 'add_category':
        $scheme_id = (int)($_POST['scheme_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $weight = floatval($_POST['weight'] ?? 0);
        $aggMethod = trim($_POST['aggregation_method'] ?? 'Simple Average');
        $res = GradingSetupService::addCategory($conn, $institution_id, $scheme_id, $name, $weight, $aggMethod);
        echo json_encode($res);
        break;

    case 'delete_category':
        $category_id = (int)($_POST['category_id'] ?? 0);
        echo json_encode(GradingSetupService::deleteCategory($conn, $institution_id, $category_id));
        break;
        
    case 'get_events':
        $session_id = (int)($_POST['session_id'] ?? 0);
        echo json_encode(['status' => 'success', 'data' => GradingSetupService::getAssessmentEventsWithCounts($conn, $institution_id, $session_id)]);
        break;
        
    case 'create_event':
        $category_id = (int)($_POST['category_id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $session_id = (int)($_POST['session_id'] ?? 0);
        $subject_id = (int)($_POST['subject_id'] ?? 0) ?: null;
        $max_marks = floatval($_POST['max_marks'] ?? 100);
        $date = trim($_POST['date_conducted'] ?? date('Y-m-d'));
        
        echo json_encode(GradingSetupService::createAssessmentEvent($conn, $institution_id, $category_id, $title, $session_id, $subject_id, $max_marks, $date, $user_id));
        break;

    default:
        echo json_encode(['status' => 'error', 'message' => 'Unknown action.']);
}
