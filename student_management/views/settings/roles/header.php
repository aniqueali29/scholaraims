<?php
/**
 * ScholarAIMS - Role Management Header View Partial
 */
require_once __DIR__ . '/../../layout/page_header.php';
$activeHeaderTab = (($_GET['tab'] ?? 'roles') === 'designations') ? 'designations' : 'roles';

ob_start();
?>
<div class="d-flex align-items-center gap-2 flex-wrap">
    <button type="button" id="roleHeaderCreateDesignation" class="btn btn-primary role-header-desktop-action<?= $activeHeaderTab === 'designations' ? '' : ' d-none' ?>" data-role-create-action="designations" data-bs-toggle="modal" data-bs-target="#addDesignationModal">
        <i class="ti ti-plus me-1"></i> Add designation
    </button>
    <button type="button" id="roleHeaderCreateRole" class="btn btn-primary role-header-desktop-action<?= $activeHeaderTab === 'roles' ? '' : ' d-none' ?>" data-role-create-action="roles" data-bs-toggle="modal" data-bs-target="#addRoleModal">
        <i class="ti ti-plus me-1"></i> Add role
    </button>
</div>
<?php
$rolesHeaderActions = ob_get_clean();

renderPageHeader([
    'title' => 'Roles & designations',
    'subtitle' => 'Roles control access. Designations describe staff job titles.',
    'actions' => $rolesHeaderActions,
]);

?>
<button type="button" class="role-create-fab sa-mobile-fab<?= $activeHeaderTab === 'roles' ? '' : ' d-none' ?>" data-role-create-action="roles" data-bs-toggle="modal" data-bs-target="#addRoleModal" aria-label="Create role" title="Add role">
    <i class="fas fa-plus" aria-hidden="true"></i>
</button>
<button type="button" class="role-create-fab sa-mobile-fab<?= $activeHeaderTab === 'designations' ? '' : ' d-none' ?>" data-role-create-action="designations" data-bs-toggle="modal" data-bs-target="#addDesignationModal" aria-label="Create designation" title="Add designation">
    <i class="fas fa-plus" aria-hidden="true"></i>
</button>
