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

requireLogin($_SERVER['REQUEST_URI'] ?? null, true, ['success' => false, 'message' => 'Session expired. Please login again.']);

if (!isset($_SESSION['role'])) {
    http_response_code(401);
    die(json_encode(['success' => false, 'message' => 'Session expired. Please login again.']));
}

if (!in_array($_SESSION['role'] ?? '', ['super_admin', 'institution_admin'], true)) {
    http_response_code(403);
    die(json_encode(['success' => false, 'message' => 'Unauthorized: Only Institution Administrators can manage authority roles and permissions.']));
}

$institution_id = (int)($_SESSION['institution_id'] ?? 0);
$user_email = (string)($_SESSION['email'] ?? '');
$action = $_POST['action'] ?? $_GET['action'] ?? '';
$is_mutation = in_array($action, ['add_role', 'update_permissions', 'delete_role'], true);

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
        $res   = RoleService::createRole($conn, $institution_id, $name, $slug, $user_email, $desig);
        http_response_code($res['code'] ?? 200);
        echo json_encode($res);
        exit;
    case 'get_role':
        $id = intval($_GET['id'] ?? 0);
        $role = RoleService::getRoleForEdit($conn, $institution_id, $id);
        header('Content-Type: text/html');
        echo $role ? RoleService::renderRoleEditHtml($role) : "<div class='alert alert-danger'>Role not found.</div>";
        exit;
    case 'update_permissions':
        header('Content-Type: application/json');
        $id = intval($_POST['role_id'] ?? 0);
        $submitted_perms = is_array($_POST['permissions'] ?? null) ? $_POST['permissions'] : [];
        $desig = isset($_POST['default_designation']) ? trim($_POST['default_designation']) : null;
        $res = RoleService::updatePermissions($conn, $institution_id, $id, $submitted_perms, $user_email, $desig);
        http_response_code($res['code'] ?? 200);
        echo json_encode($res);
        exit;
    case 'delete_role':
        header('Content-Type: application/json');
        $id = intval($_POST['id'] ?? 0);
        $res = RoleService::deleteRole($conn, $institution_id, $id, $user_email);
        http_response_code($res['code'] ?? 200);
        echo json_encode($res);
        exit;
    default:
        header('Content-Type: application/json');
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        exit;
}
