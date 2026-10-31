<?php
/**
 * ScholarAIMS - Role Management Header View Partial
 */
require_once __DIR__ . '/../../layout/page_header.php';
$activeHeaderTab = (($_GET['tab'] ?? 'roles') === 'designations') ? 'designations' : 'roles';

ob_start();
?>
<div class="d-flex align-items-center gap-2 flex-wrap">
    <button type="button" id="roleHeaderCreateDesignation" class="btn btn-primary rounded-pill px-3 shadow-sm role-header-desktop-action<?= $activeHeaderTab === 'designations' ? '' : ' d-none' ?>" data-role-create-action="designations" data-bs-toggle="modal" data-bs-target="#addDesignationModal">
        <i class="fas fa-plus me-1.5"></i> Create Designation
    </button>
    <button type="button" id="roleHeaderCreateRole" class="btn btn-primary rounded-pill px-3 shadow-sm role-header-desktop-action<?= $activeHeaderTab === 'roles' ? '' : ' d-none' ?>" data-role-create-action="roles" data-bs-toggle="modal" data-bs-target="#addRoleModal">
        <i class="fas fa-plus me-1.5"></i> Create Role
    </button>
</div>
<?php
$rolesHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'fas fa-shield-alt',
    'title' => 'Role & Designation Management',
    'subtitle' => 'Define authority roles, assignable designations, and granular module access',
    'actions' => $rolesHeaderActions,
]);

?>
<button type="button" class="role-create-fab sa-mobile-fab<?= $activeHeaderTab === 'roles' ? '' : ' d-none' ?>" data-role-create-action="roles" data-bs-toggle="modal" data-bs-target="#addRoleModal" aria-label="Create role" title="Create Role">
    <i class="fas fa-plus" aria-hidden="true"></i>
</button>
<button type="button" class="role-create-fab sa-mobile-fab<?= $activeHeaderTab === 'designations' ? '' : ' d-none' ?>" data-role-create-action="designations" data-bs-toggle="modal" data-bs-target="#addDesignationModal" aria-label="Create designation" title="Create Designation">
    <i class="fas fa-plus" aria-hidden="true"></i>
</button>
