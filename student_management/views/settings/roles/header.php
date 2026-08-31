<?php
/**
 * ScholarAIMS - Role Management Header View Partial
 */
require_once __DIR__ . '/../../layout/page_header.php';

ob_start();
?>
<button class="btn btn-primary rounded-pill px-4" data-bs-toggle="modal" data-bs-target="#addRoleModal">
    <i class="ti ti-plus me-1"></i> Create New Role
</button>
<?php
$rolesHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'fas fa-shield-alt',
    'title' => 'Role & Permission Manager',
    'subtitle' => 'Define dynamic administrative roles and granular module access',
    'actions' => $rolesHeaderActions,
]);
