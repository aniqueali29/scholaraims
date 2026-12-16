<?php
/**
 * ScholarAIMS - Academic Departments & Technology Programs Controller
 * Refactored Orchestrator Controller (Step 77)
 */

ob_start();

require_once __DIR__ . '/../includes/bootstrap.php';
require_once('../includes/DepartmentService.php');

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

requireLogin($_SERVER['REQUEST_URI'] ?? null, $isAjax);

$institution    = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$active_session_id = (int)($institution['active_session_id'] ?? -1);

if (!checkPermission('departments')) {
    if ($isAjax) {
        http_response_code(403);
        exit(json_encode(['status' => 'error', 'message' => 'Access Denied.']));
    }
    $_SESSION['error_message'] = "Access Denied.";
    header("Location: dashboard_home.php");
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$user_email = $_SESSION['email'] ?? 'System';

// Handle AJAX queries via Service Layer
if ($isAjax && isset($_GET['action'])) {
    $action = $_GET['action'];
    if ($action === 'get_dept_roster') {
        $dept_id = !empty($_GET['dept_id']) ? (int)$_GET['dept_id'] : null;
        $roster = DepartmentService::getDepartmentStaffRoster($conn, $institution_id, $dept_id, $active_session_id);
        header('Content-Type: application/json');
        echo json_encode(['status' => 'success', 'roster' => $roster]);
        exit;
    }
    if ($action === 'get_dept_attendance') {
        $dept_id = !empty($_GET['dept_id']) ? (int)$_GET['dept_id'] : null;
        $active_sess_id = (int)($institution['active_session_id'] ?? -1);
        $attendance = DepartmentService::getDepartmentAttendanceAggregates($conn, $institution_id, $dept_id, $active_sess_id);
        header('Content-Type: application/json');
        echo json_encode(['status' => 'success', 'attendance' => $attendance]);
        exit;
    }
}

// Handle POST actions via Service Layer
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $resp = ['status' => 'error', 'message' => 'Invalid CSRF token.'];
    } else {
        $action = $_POST['action'];
        $capacityInput = $_POST['seat_capacity'] ?? '';
        if (in_array($action, ['add_technology','edit_technology'], true)
            && $capacityInput !== '' && (!is_string($capacityInput) || !ctype_digit($capacityInput) || (int)$capacityInput > 4294967295)) {
            $resp = ['status'=>'error','message'=>'Enter a non-negative whole number for seat capacity.'];
        } else switch ($action) {
            case 'get_dept_roster':
                $dept_id = !empty($_POST['dept_id']) ? (int)$_POST['dept_id'] : null;
                $resp = ['status' => 'success', 'roster' => DepartmentService::getDepartmentStaffRoster($conn, $institution_id, $dept_id, $active_session_id)];
                break;
            case 'get_dept_attendance':
                $dept_id = !empty($_POST['dept_id']) ? (int)$_POST['dept_id'] : null;
                $active_sess_id = (int)($institution['active_session_id'] ?? -1);
                $resp = ['status' => 'success', 'attendance' => DepartmentService::getDepartmentAttendanceAggregates($conn, $institution_id, $dept_id, $active_sess_id)];
                break;
            case 'archive_department':
            case 'restore_department':
            case 'archive_technology':
            case 'restore_technology':
                $group = str_ends_with($action, '_department');
                $id = (int)($_POST[$group ? 'dept_id' : 'tech_id'] ?? 0);
                $resp = DepartmentService::changeArchiveState($conn, $institution_id, $id, $group, str_starts_with($action, 'archive_'), $user_email);
                break;
            case 'add_department':
                $name        = trim($_POST['dept_name'] ?? '');
                $hod_id      = !empty($_POST['hod_id']) ? (int)$_POST['hod_id'] : null;
                $description = trim($_POST['description'] ?? '');
                $resp = DepartmentService::addDepartment($conn, $institution_id, $name, $hod_id, $description, $user_email);
                break;
            case 'edit_department':
                $id          = (int)($_POST['dept_id'] ?? 0);
                $name        = trim($_POST['dept_name'] ?? '');
                $hod_id      = !empty($_POST['hod_id']) ? (int)$_POST['hod_id'] : null;
                $description = trim($_POST['description'] ?? '');
                $resp = DepartmentService::editDepartment($conn, $institution_id, $id, $name, $hod_id, $description, $user_email);
                break;
            case 'delete_department':
                $id = (int)($_POST['dept_id'] ?? 0);
                $resp = DepartmentService::deleteDepartment($conn, $institution_id, $id, $user_email);
                break;
            case 'add_technology':
                $dept_id        = (int)($_POST['dept_id'] ?? 0);
                $name           = trim($_POST['tech_name'] ?? '');
                $coordinator_id = !empty($_POST['coordinator_id']) ? (int)$_POST['coordinator_id'] : null;
                $description    = trim($_POST['description'] ?? '');
                $seat_capacity  = max(0, (int)($_POST['seat_capacity'] ?? 0));
                $resp = DepartmentService::addTechnology($conn, $institution_id, $dept_id, $name, $coordinator_id, $description, $user_email, $seat_capacity, trim((string)($_POST['program_code'] ?? '')));
                break;
            case 'edit_technology':
                $id             = (int)($_POST['tech_id'] ?? 0);
                $name           = trim($_POST['tech_name'] ?? '');
                $coordinator_id = !empty($_POST['coordinator_id']) ? (int)$_POST['coordinator_id'] : null;
                $description    = trim($_POST['description'] ?? '');
                $seat_capacity  = (isset($_POST['seat_capacity']) && $_POST['seat_capacity'] !== '') ? max(0, (int)$_POST['seat_capacity']) : null;
                $resp = DepartmentService::editTechnology($conn, $institution_id, $id, $name, $coordinator_id, $description, $user_email, $seat_capacity, trim((string)($_POST['program_code'] ?? '')));
                break;
            case 'delete_technology':
                $id = (int)($_POST['tech_id'] ?? 0);
                $resp = DepartmentService::deleteTechnology($conn, $institution_id, $id, $user_email);
                break;
            default:
                $resp = ['status' => 'error', 'message' => 'Unknown action.'];
        }
    }

    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode($resp);
        exit;
    }

    if ($resp['status'] === 'success') {
        $_SESSION['flash_success'] = $resp['message'];
    } else {
        $_SESSION['flash_error'] = $resp['message'];
    }
    header("Location: departments.php");
    exit;
}

// Fetch Overview Data via Service Layer
$pageData = DepartmentService::getDepartmentsData($conn, $institution_id, $institution);
extract($pageData);

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/departments/departments_layout.php');
