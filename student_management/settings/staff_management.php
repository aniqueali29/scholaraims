<?php
/**
 * ScholarAIMS - Staff & Personnel Management Controller
 * Part of ScholarAIMS ERP Architectural Modularization
 * Deconstructed from 1,700 lines into Service-Layer Architecture.
 */

require_once('../../includes/security_headers.php');
include('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/security.php');
require_once('../../includes/app_context.php');
require_once('../../includes/StaffService.php');

// REQUIRE LOGIN
requireLogin($_SERVER['REQUEST_URI'] ?? null);

// ACCESS CONTROL: Authorized staff with 'staff_management' permission.
$isAjax = isset($_GET['ajax']) || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
if (!checkPermission('staff_management')) {
    if ($isAjax) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode(['status' => 'error', 'message' => 'You do not have permission to access Staff Management.']));
    }
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'student') {
        header("Location: ../student_portal.php");
        exit;
    }
    header("Location: ../index.php");
    exit;
}

$institution = requireInstitutionApproval($conn, '../institution_register.php');
$institution_id = (int)$institution['id'];

$staffService = new StaffService($conn);

// Filters & Pagination
$filters = [
    'role'        => $_GET['role'] ?? '',
    'dept'        => $_GET['dept'] ?? '',
    'staff_department' => $_GET['staff_department'] ?? '',
    'designation' => $_GET['designation'] ?? '',
    'status'      => $_GET['status'] ?? 'active',
    'search'      => $_GET['search'] ?? '',
    'sort'        => $_GET['sort'] ?? 'u.created_at',
    'order'       => $_GET['order'] ?? 'DESC'
];
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 24;
if (!in_array($limit, [12, 24, 48, 96], true)) $limit = 24;

$includeAdministrators = (($_SESSION['role'] ?? '') === 'super_admin');
$currentStaffActorRole = strtolower(trim((string)($_SESSION['role'] ?? '')));
$overview = $staffService->getStaffOverview($institution_id, $filters, $page, $limit, $includeAdministrators);

$staff_members       = $overview['staff_members'];
$totalRecords        = $overview['total_records'];
$totalPages          = $overview['total_pages'];
$current_staff_count = $overview['current_staff_count'];
$staff_limit         = $overview['staff_limit'];
$can_add_more        = $overview['can_add_more'];
$is_pro              = $overview['is_pro'];
$departments_tree          = $overview['departments_tree'];
$staff_departments         = $overview['staff_departments'] ?? [];
$dynamic_roles             = $overview['dynamic_roles'];
$filter_counts             = $overview['filter_counts'] ?? [];
$role_default_designations = $overview['role_default_designations'] ?? [];
$available_designations    = $overview['available_designations'] ?? [];
$designation_master_list   = $overview['designation_master_list'] ?? [];
$full_modules_list         = $overview['full_modules_list'];
$permission_categories     = $overview['permission_categories'];
$filters                   = $overview['filters'];
$filters['status']         = $overview['filters']['status'] ?? ($filters['status'] ?? 'active');

?>

<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Management — ScholarAIMS</title>
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="../../css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
<?php endif; ?>

<link rel="stylesheet" href="assets/vendors/intl-tel-input/css/intlTelInput.css">
<link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists(__DIR__ . '/../assets/css/page_header.css') ? filemtime(__DIR__ . '/../assets/css/page_header.css') : time(); ?>">
<link rel="stylesheet" href="assets/css/responsive_filter_drawer.css?v=<?php echo file_exists(__DIR__ . '/../assets/css/responsive_filter_drawer.css') ? filemtime(__DIR__ . '/../assets/css/responsive_filter_drawer.css') : getAssetVersion(); ?>">
<link rel="stylesheet" href="assets/css/permission_editor.css?v=<?= filemtime(__DIR__ . '/../assets/css/permission_editor.css') ?>">
<link rel="stylesheet" href="assets/css/staff_management.css?v=<?php echo file_exists(__DIR__ . '/../assets/css/staff_management.css') ? filemtime(__DIR__ . '/../assets/css/staff_management.css') : getAssetVersion(); ?>">

<div class="sa-module-page main-wrapper-refined staff-directory">
    <!-- Header Partial -->
    <?php include(__DIR__ . '/../views/settings/staff/header.php'); ?>

    <!-- Table & List Partial -->
    <?php include(__DIR__ . '/../views/settings/staff/table.php'); ?>
</div>

<!-- Add Staff Modal Partial -->
<?php include(__DIR__ . '/../views/settings/staff/add_modal.php'); ?>

<!-- Edit Staff Modal Partial -->
<?php include(__DIR__ . '/../views/settings/staff/edit_modal.php'); ?>

<!-- Manage Access Modal Partial -->
<?php include(__DIR__ . '/../views/settings/staff/access_modal.php'); ?>

<!-- Reset Password Modals Partial -->
<?php include(__DIR__ . '/../views/settings/staff/reset_modal.php'); ?>

<!-- Profile Protection Modal Partial -->
<?php include(__DIR__ . '/../views/settings/staff/profile_lock_modal.php'); ?>

<script nonce="<?= CSP_NONCE ?>">
    window.currentStaffSort = <?= json_encode($filters['sort']) ?>;
    window.currentStaffOrder = <?= json_encode($filters['order']) ?>;
    window.roleDefaultDesignations = <?= json_encode($role_default_designations) ?>;
    window.currentStaffActorRole = <?= json_encode($currentStaffActorRole) ?>;
</script>
<script src="assets/vendors/intl-tel-input/js/intlTelInput.min.js"></script>
<script src="assets/js/permission_editor.js?v=<?= filemtime(__DIR__ . '/../assets/js/permission_editor.js') ?>"></script>
<script src="assets/js/staff_management.js?v=<?php echo file_exists(__DIR__ . '/../assets/js/staff_management.js') ? filemtime(__DIR__ . '/../assets/js/staff_management.js') : getAssetVersion(); ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
