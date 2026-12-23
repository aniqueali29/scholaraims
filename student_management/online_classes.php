<?php
/**
 * ScholarAIMS - Live & Online Classes Subsystem Controller
 * Refactored Orchestrator Controller (Step 54)
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/OnlineClassService.php');
require_once('../includes/security.php');

// REQUIRE LOGIN
requireLogin($_SERVER['REQUEST_URI'] ?? null);

// Prevent student accounts from accessing this admin page
if (isset($_SESSION['role']) && $_SESSION['role'] === 'student') {
    header("Location: student_portal.php");
    exit;
}

$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = (int)$institution['id'];
$active_session_id = (int)($institution['active_session_id'] ?? -1);
$user_id = (int)$_SESSION['user_id'];
$isAjax = isset($_GET['ajax']);

// PERMISSION CHECK
if (!checkPermission('online_classes')) {
    http_response_code(403);
    echo "<div class='alert alert-danger m-4'>You do not have permission to access this module.</div>";
    exit;
}

$onlineClassService = new OnlineClassService($conn, $institution_id, $active_session_id, $user_id);
$csrf_token = $_SESSION['csrf_token'] ?? '';
$flash_text = '';
$flash_type = '';

// Access Restriction: Define role and technologies early
$user_role = strtolower($_SESSION['role'] ?? '');
$is_restricted_role = !hasInstitutionWideAcademicScopeForRole($user_role);

// Fetch ALL assigned technologies for the user via Service Layer
$user_tech_ids = $onlineClassService->getUserAssignedTechnologyIds($user_id);
$user_tech_id = !empty($user_tech_ids) ? $user_tech_ids[0] : intval($_SESSION['technology_id'] ?? 0);

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        $res = ['success' => false, 'message' => 'Your session token expired. Refresh the page and try again.'];
        if ($isAjax) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode($res);
            exit;
        }
        $flash_text = $res['message'];
        $flash_type = 'danger';
    } else {
        $action = $_POST['action'];
        if (!checkPermission('online_classes')) {
            http_response_code(403);
            exit(json_encode(['success' => false, 'message' => 'Online classes permission required.']));
        }
        requirePageAction('online_classes', $action);

        if ($action === 'preview_online_class_audience') {
            $res = $onlineClassService->getAudiencePreview($_POST, $user_tech_ids, $is_restricted_role);
            header('Content-Type: application/json');
            echo json_encode($res);
            exit;
        } elseif ($action === 'add_online_class') {
            $res = $onlineClassService->scheduleOnlineClass($_POST, $user_tech_ids, $is_restricted_role);
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode($res);
                exit;
            }
            $flash_text = $res['message'] ?? '';
            $flash_type = !empty($res['success']) ? 'success' : 'danger';
        } elseif ($action === 'delete_online_class') {
            $id = intval($_POST['id'] ?? 0);
            $res = $onlineClassService->deleteOnlineClass($id);
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode($res);
                exit;
            }
            $flash_text = $res['message'] ?? '';
            $flash_type = !empty($res['success']) ? 'success' : 'danger';
        }
    }
}

// Fetch Filters
$class_filter = $_GET['class_name'] ?? '';
$section_filter = trim($_GET['section'] ?? '');
$status_filter = $_GET['status'] ?? '';
$filter_dt = $_GET['filter_dt'] ?? '';
$dt_parts = explode('_', $filter_dt);
$f_dept = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
$f_tech = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 20;

// Query via Service Layer
$classes = $onlineClassService->getClasses();
$class_sections = $onlineClassService->getClassSections();
$filter_sections = AcademicClassService::filterSectionOptions($class_sections, $class_filter, $f_dept, $f_tech, $user_tech_ids, $is_restricted_role);
if ($section_filter !== '' && !in_array($section_filter, $filter_sections, true)) $section_filter = '';
$departments = $onlineClassService->getDepartmentsWithPrograms();
$subjects = $onlineClassService->getSubjects();

$search_filter = trim((string)($_GET['search'] ?? ''));
$data = $onlineClassService->getOnlineClassesList($page, $limit, $class_filter, $status_filter, $f_tech, $f_dept, $user_tech_ids, $is_restricted_role, $section_filter, $search_filter);
$online_classes = $data['items'];
$total_records = $data['total_records'];
$total_pages = $data['total_pages'];
$current_page = $data['current_page'];
$offset = $data['offset'];

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/online_classes/online_classes_layout.php');
