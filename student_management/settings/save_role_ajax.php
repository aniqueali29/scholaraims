<?php
/**
 * ScholarAIMS - Role Management AJAX Controller
 * Thin controller managing authentication, authorization, CSRF, and RoleService delegation.
 */
require_once('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/security.php');
require_once('../../includes/app_context.php');
require_once('../../includes/RoleService.php');
require_once('../../includes/DesignationService.php');

requireLogin($_SERVER['REQUEST_URI'] ?? null, true, ['success' => false, 'message' => 'Session expired. Please login again.']);

if (!isset($_SESSION['role'])) {
    http_response_code(401);
    die(json_encode(['success' => false, 'message' => 'Session expired. Please login again.']));
}

if (!checkPermission('role_management')) {
    http_response_code(403);
    die(json_encode(['success' => false, 'message' => 'You do not have permission to manage roles and designations.']));
}

$institution_id = (int)($_SESSION['institution_id'] ?? 0);
$user_email = (string)($_SESSION['email'] ?? '');
$action = $_POST['action'] ?? $_GET['action'] ?? '';
$is_mutation = in_array($action, [
    'add_role', 'update_permissions', 'delete_role',
    'add_designation', 'update_designation', 'toggle_designation_status', 'delete_designation'
], true);

if ($is_mutation) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        die(json_encode(['success' => false, 'message' => 'Invalid request method. POST required for mutations.']));
    }
    $csrf_token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $csrf_token)) {
        http_response_code(403);
        die(json_encode(['success' => false, 'message' => 'Security token invalid (CSRF).']));
    }
}

switch ($action) {
    case 'add_role':
        header('Content-Type: application/json');
        $name  = trim($_POST['role_name'] ?? '');
        $slug  = trim($_POST['role_slug'] ?? '');
        $desig = isset($_POST['default_designation']) ? trim($_POST['default_designation']) : null;
        $isDepartmentHead = isset($_POST['is_department_head']) && $_POST['is_department_head'] === '1';
        $res   = RoleService::createRole($conn, $institution_id, $name, $slug, $user_email, $desig, $isDepartmentHead);
        http_response_code($res['code'] ?? 200);
        echo json_encode($res);
        exit;
    case 'get_role':
        $id = intval($_GET['id'] ?? 0);
        $role = RoleService::getRoleForEdit($conn, $institution_id, $id);
        $designations = DesignationService::getDesignations($conn, $institution_id);
        $callerRole = (string)($_SESSION['role'] ?? '');
        $callerPermissions = is_array($_SESSION['permissions'] ?? null) ? $_SESSION['permissions'] : [];
        header('Content-Type: text/html');
        if (!$role) {
            http_response_code(404);
            echo "<div class='alert alert-danger'>Role not found.</div>";
        } elseif (!RoleService::canManagePermissionSet((string)($role['permissions'] ?? ''), $callerRole, $callerPermissions)) {
            http_response_code(403);
            echo "<div class='alert alert-danger'>This role contains permissions above your authority.</div>";
        } else {
            echo RoleService::renderRoleEditHtml($role, $designations, RoleService::getAssignablePermissions($callerRole, $callerPermissions));
        }
        exit;
    case 'update_permissions':
        header('Content-Type: application/json');
        $id = intval($_POST['role_id'] ?? 0);
        $submitted_perms = is_array($_POST['permissions'] ?? null) ? $_POST['permissions'] : [];
        $desig = isset($_POST['default_designation']) ? trim($_POST['default_designation']) : null;
        $isDepartmentHead = isset($_POST['is_department_head']) && $_POST['is_department_head'] === '1';
        $res = RoleService::updatePermissions(
            $conn,
            $institution_id,
            $id,
            $submitted_perms,
            $user_email,
            (string)($_SESSION['role'] ?? ''),
            is_array($_SESSION['permissions'] ?? null) ? $_SESSION['permissions'] : [],
            $desig,
            $isDepartmentHead
        );
        http_response_code($res['code'] ?? 200);
        echo json_encode($res);
        exit;
    case 'delete_role':
        header('Content-Type: application/json');
        $id = intval($_POST['id'] ?? 0);
        $res = RoleService::deleteRole(
            $conn,
            $institution_id,
            $id,
            $user_email,
            (string)($_SESSION['role'] ?? ''),
            is_array($_SESSION['permissions'] ?? null) ? $_SESSION['permissions'] : []
        );
        http_response_code($res['code'] ?? 200);
        echo json_encode($res);
        exit;
    case 'add_designation':
        header('Content-Type: application/json');
        $name = trim($_POST['name'] ?? '');
        $recommended_role = isset($_POST['recommended_role']) ? trim($_POST['recommended_role']) : null;
        $res = DesignationService::createDesignation($conn, $institution_id, $name, $recommended_role, 'manual', $user_email);
        http_response_code($res['code'] ?? 200);
        echo json_encode($res);
        exit;
    case 'get_designation':
        header('Content-Type: application/json');
        $id = intval($_GET['id'] ?? 0);
        $desig = DesignationService::getDesignationById($conn, $institution_id, $id);
        if ($desig) {
            echo json_encode(['success' => true, 'data' => $desig]);
        } else {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Designation not found.']);
        }
        exit;
    case 'get_designation_staff_members':
        header('Content-Type: application/json');
        $id = intval($_GET['designation_id'] ?? $_POST['designation_id'] ?? $_GET['id'] ?? 0);
        $res = DesignationService::getStaffByDesignation($conn, $institution_id, $id);
        http_response_code($res['code'] ?? 200);
        echo json_encode($res);
        exit;
    case 'update_designation':
        header('Content-Type: application/json');
        $id = intval($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $recommended_role = isset($_POST['recommended_role']) ? trim($_POST['recommended_role']) : null;
        $is_active = isset($_POST['is_active']) ? (int)$_POST['is_active'] : 1;
        $res = DesignationService::updateDesignation($conn, $institution_id, $id, $name, $recommended_role, $is_active, $user_email);
        http_response_code($res['code'] ?? 200);
        echo json_encode($res);
        exit;
    case 'toggle_designation_status':
        header('Content-Type: application/json');
        $id = intval($_POST['id'] ?? 0);
        $is_active = intval($_POST['is_active'] ?? 1);
        $res = DesignationService::toggleStatus($conn, $institution_id, $id, $is_active, $user_email);
        http_response_code($res['code'] ?? 200);
        echo json_encode($res);
        exit;
    case 'delete_designation':
        header('Content-Type: application/json');
        $id = intval($_POST['id'] ?? 0);
        $res = DesignationService::deleteDesignation($conn, $institution_id, $id, $user_email);
        http_response_code($res['code'] ?? 200);
        echo json_encode($res);
        exit;
    default:
        header('Content-Type: application/json');
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        exit;
}
