<?php
/**
 * ScholarAIMS - Role Management Header View Partial
 */
require_once __DIR__ . '/../../layout/page_header.php';

ob_start();
?>
<button class="btn btn-primary rounded-pill px-4" data-bs-toggle="modal" data-bs-target="#addRoleModal">
    <i class="ti ti-plus me-1"></i> Create Role & Designation
</button>
<?php
$rolesHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'fas fa-shield-alt',
    'title' => 'Role & Designation Management',
    'subtitle' => 'Define authority roles, assignable designations, and granular module access',
    'actions' => $rolesHeaderActions,
]);
