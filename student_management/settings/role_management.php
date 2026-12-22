<?php
/**
 * ScholarAIMS - Role & Permission Management Controller
 * Thin view controller delegating data seeding & retrieval to RoleService.
 */

require_once(__DIR__ . '/../../includes/security_headers.php');
require_once(__DIR__ . '/../../connection/db_config.php');
require_once(__DIR__ . '/../../includes/session_config.php');
require_once(__DIR__ . '/../../includes/security.php');
require_once(__DIR__ . '/../../includes/app_context.php');
require_once(__DIR__ . '/../../includes/RoleService.php');
require_once(__DIR__ . '/../../includes/DesignationService.php');

$isAjax = isset($_GET['ajax']) || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
requireLogin($_SERVER['REQUEST_URI'] ?? null, $isAjax, ['status' => 'error', 'message' => 'Session expired. Please login again.']);

if (!checkPermission('role_management')) {
    if ($isAjax) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode(['status' => 'error', 'message' => 'You do not have permission to access Role & Designation.']));
    }
    header("Location: ../index.php");
    exit;
}

$institution = requireInstitutionApproval($conn, '../institution_register.php');
$institution_id = (int)$institution['id'];
$roles = RoleService::syncAndGetRoles($conn, $institution_id);
$staff_counts = RoleService::getRoleStaffCounts($conn, $institution_id);
$full_modules_list = RoleService::getModuleCatalog();
$designations = DesignationService::getDesignations($conn, $institution_id);

$total_roles = count($roles);
$total_staff_assigned = array_sum($staff_counts);
$total_designations = count($designations);
$active_designations_count = count(array_filter($designations, fn($d) => (int)($d['is_active'] ?? 0) === 1));
$unique_designations_count = $total_designations;
?>
<link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists(__DIR__ . '/../assets/css/page_header.css') ? filemtime(__DIR__ . '/../assets/css/page_header.css') : time() ?>">
<link rel="stylesheet" href="assets/css/responsive_filter_drawer.css?v=<?= file_exists(__DIR__ . '/../assets/css/responsive_filter_drawer.css') ? filemtime(__DIR__ . '/../assets/css/responsive_filter_drawer.css') : time() ?>">
<link rel="stylesheet" href="assets/css/permission_editor.css?v=<?= filemtime(__DIR__ . '/../assets/css/permission_editor.css') ?>">
<link rel="stylesheet" href="assets/css/role_management.css?v=<?= file_exists(__DIR__ . '/../assets/css/role_management.css') ? filemtime(__DIR__ . '/../assets/css/role_management.css') : time() ?>">

<div class="sa-module-page role-directory" data-csrf-token="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
    <?php include(__DIR__ . '/../views/settings/roles/header.php'); ?>
    <?php include(__DIR__ . '/../views/settings/roles/role_cards.php'); ?>
</div>

<?php include(__DIR__ . '/../views/settings/roles/add_role_modal.php'); ?>
<?php include(__DIR__ . '/../views/settings/roles/edit_role_modal.php'); ?>
<?php include(__DIR__ . '/../views/settings/roles/add_designation_modal.php'); ?>
<?php include(__DIR__ . '/../views/settings/roles/edit_designation_modal.php'); ?>
<?php include(__DIR__ . '/../views/settings/roles/staff_members_modal.php'); ?>

<script src="assets/js/permission_editor.js?v=<?= filemtime(__DIR__ . '/../assets/js/permission_editor.js') ?>"></script>
<script src="assets/js/role_management.js?v=<?= file_exists(__DIR__ . '/../assets/js/role_management.js') ? filemtime(__DIR__ . '/../assets/js/role_management.js') : time() ?>"></script>
