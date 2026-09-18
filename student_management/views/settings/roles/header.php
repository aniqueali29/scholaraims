<?php
/**
 * ScholarAIMS - Role Management Header View Partial
 */
require_once __DIR__ . '/../../layout/page_header.php';

ob_start();
?>
<div class="d-flex align-items-center gap-2 flex-wrap">
    <button class="btn btn-outline-primary rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#addDesignationModal">
        <i class="fas fa-id-badge me-1.5"></i> Add Designation
    </button>
    <button class="btn btn-primary rounded-pill px-3 shadow-sm" data-bs-toggle="modal" data-bs-target="#addRoleModal">
        <i class="fas fa-plus me-1.5"></i> Create Custom Role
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
