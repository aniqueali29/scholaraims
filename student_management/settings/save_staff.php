<?php
/**
 * ScholarAIMS - Staff AJAX Action Dispatcher
 * Part of ScholarAIMS ERP Architectural Modularization
 * Deconstructed from 792 lines to thin API Endpoint delegating to StaffService.
 */

ob_start();
include('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/security.php');
require_once('../../includes/app_context.php');
require_once('../../includes/StaffService.php');

header('Content-Type: application/json');

function sendJson(array $data) {
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// 1. Authorization Check
requireLogin($_SERVER['REQUEST_URI'] ?? null, true, ['success' => false, 'message' => 'Session expired. Please login again.']);

if (!checkPermission('staff_management')) {
    sendJson(['success' => false, 'message' => 'Unauthorized access. Access denied by server policy.']);
}

// 2. CSRF Token Verification
$csrf_token = $_POST['csrf_token'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (empty($csrf_token) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrf_token))) {
    sendJson(['success' => false, 'message' => 'Security token invalid or session expired. Please refresh the page.']);
}

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$userEmail = $_SESSION['email'] ?? 'Unknown Admin';
$callerRole = strtolower(trim((string)($_SESSION['role'] ?? '')));
$callerId = (int)($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);
$action = $_POST['action'] ?? '';
requirePageAction('settings/save_staff', $action);

$staffService = new StaffService($conn);

try {
    switch ($action) {
        case 'create_staff':
            $res = $staffService->createStaff($institution_id, $_POST, $_FILES ?? null, $userEmail, $institution, $callerRole);
            sendJson($res);
            break;

        case 'update_staff':
            $res = $staffService->updateStaff($institution_id, $_POST, $_FILES ?? null, $userEmail, $callerRole);
            sendJson($res);
            break;

        case 'update_permissions':
            $staffId = (int)($_POST['id'] ?? 0);
            $perms = $_POST['permissions'] ?? [];
            $res = $staffService->updatePermissions($institution_id, $staffId, $perms, $userEmail, $_SESSION['role'] ?? '');
            sendJson($res);
            break;

        case 'toggle_block':
            $staffId = (int)($_POST['id'] ?? 0);
            $res = $staffService->toggleBlock($institution_id, $staffId, $userEmail, $callerRole);
            sendJson($res);
            break;

        case 'change_status':
            $staffId = (int)($_POST['id'] ?? 0);
            $newStatus = strtolower(trim((string)($_POST['status'] ?? '')));
            $res = $staffService->changeStaffStatus($institution_id, $staffId, $newStatus, $userEmail, $callerRole);
            sendJson($res);
            break;

        case 'get_staff':
            $staffId = (int)($_POST['id'] ?? 0);
            $res = $staffService->getStaffDetails($institution_id, $staffId, $callerRole);
            sendJson($res);
            break;

        case 'reset_password':
            $staffId = (int)($_POST['id'] ?? 0);
            $resetMode = ($_POST['reset_mode'] ?? 'link') === 'direct' ? 'direct' : 'link';
            $customPassword = null;
            if ($resetMode === 'direct') {
                $customPassword = (string)($_POST['new_password'] ?? '');
                $confirmation = (string)($_POST['confirm_password'] ?? '');
                if ($customPassword !== $confirmation) {
                    sendJson(['success' => false, 'message' => 'Password and confirmation do not match.']);
                }
            }
            $res = $staffService->resetPassword($institution_id, $staffId, $userEmail, $institution, $customPassword, $callerRole);
            sendJson($res);
            break;

        case 'set_profile_lock':
            $staffId = (int)($_POST['id'] ?? 0);
            $lockLevel = (string)($_POST['lock_level'] ?? 'none');
            $reason = (string)($_POST['reason'] ?? '');
            $res = $staffService->setProfileLock($institution_id, $staffId, $lockLevel, $reason, $userEmail, $callerId, $callerRole);
            sendJson($res);
            break;

        case 'delete_staff':
            $staffId = (int)($_POST['id'] ?? 0);
            $res = $staffService->deleteStaff($institution_id, $staffId, $userEmail, $callerRole);
            sendJson($res);
            break;

        case 'get_role_permissions':
            $roleSlug = $_POST['role_slug'] ?? '';
            $perms = $staffService->getRolePermissions($institution_id, $roleSlug);
            sendJson(['success' => true, 'permissions' => $perms]);
            break;


        default:
            sendJson(['success' => false, 'message' => 'Invalid or unrecognized staff action.']);
    }
} catch (Exception $e) {
    error_log("Staff Action Error: " . $e->getMessage());
    sendJson(['success' => false, 'message' => 'An unexpected server error occurred. Please try again.']);
}
