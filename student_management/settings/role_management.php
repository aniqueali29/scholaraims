<?php
/**
 * ScholarAIMS - Role & Permission Management Controller
 * Thin view controller delegating data seeding & retrieval to RoleService.
 */

require_once('../../includes/security_headers.php');
require_once('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/app_context.php');
require_once('../../includes/RoleService.php');

// ACCESS CONTROL: Only Institution Admin
if (!in_array($_SESSION['role'] ?? '', ['super_admin', 'institution_admin'], true)) {
    header("Location: ../index.php");
    exit;
}

$institution_id = (int)($_SESSION['institution_id'] ?? 0);
$roles = RoleService::syncAndGetRoles($conn, $institution_id);
$staff_counts = RoleService::getRoleStaffCounts($conn, $institution_id);
$full_modules_list = RoleService::getModuleCatalog();
?>
<link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists(__DIR__ . '/../assets/css/page_header.css') ? filemtime(__DIR__ . '/../assets/css/page_header.css') : time() ?>">
<link rel="stylesheet" href="assets/css/role_management.css">

<div class="sa-module-page main-wrapper-refined" data-csrf-token="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
    <?php include(__DIR__ . '/../views/settings/roles/header.php'); ?>
    <?php include(__DIR__ . '/../views/settings/roles/role_cards.php'); ?>
</div>

<?php include(__DIR__ . '/../views/settings/roles/add_role_modal.php'); ?>
<?php include(__DIR__ . '/../views/settings/roles/edit_role_modal.php'); ?>

<script src="assets/js/role_management.js"></script>
