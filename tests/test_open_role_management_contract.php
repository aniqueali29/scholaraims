<?php

$root = dirname(__DIR__);
$checks = [];

function contract_check(bool $ok, string $message): void {
    global $checks;
    if (!$ok) $checks[] = $message;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
}

$service = file_get_contents($root . '/includes/RoleService.php');
$catalog = file_get_contents($root . '/includes/RolePermissionCatalog.php');
$page = file_get_contents($root . '/student_management/settings/role_management.php');
$ajax = file_get_contents($root . '/student_management/settings/save_role_ajax.php');
$view = file_get_contents($root . '/student_management/views/settings/roles/role_cards.php');
$header = file_get_contents($root . '/student_management/views/settings/roles/header.php');
$sidebar = file_get_contents($root . '/student_management/views/layout/sidebar.php');
$staffAdd = file_get_contents($root . '/student_management/views/settings/staff/add_modal.php');
$staffEdit = file_get_contents($root . '/student_management/views/settings/staff/edit_modal.php');
$addRoleModal = file_get_contents($root . '/student_management/views/settings/roles/add_role_modal.php');
$editRoleModal = file_get_contents($root . '/student_management/views/settings/roles/edit_role_modal.php');
$addDesignationModal = file_get_contents($root . '/student_management/views/settings/roles/add_designation_modal.php');
$editDesignationModal = file_get_contents($root . '/student_management/views/settings/roles/edit_designation_modal.php');
$roleJs = file_get_contents($root . '/student_management/assets/js/role_management.js');
$roleCss = file_get_contents($root . '/student_management/assets/css/role_management.css');

contract_check(str_contains($catalog, "'role_management'"), 'Role management is an assignable permission.');
contract_check(str_contains($page, "checkPermission('role_management')"), 'Role page uses permission-based authorization.');
contract_check(str_contains($ajax, "checkPermission('role_management')"), 'Role mutations use permission-based authorization.');
contract_check(str_contains($sidebar, "\$can_see_role_mgmt = checkPermission('role_management')"), 'Sidebar visibility uses permission-based authorization.');
contract_check(!str_contains($service, 'System roles cannot be deleted'), 'Role service has no system-role deletion lock.');
contract_check(!str_contains($service, 'protected system role'), 'Role service has no system-role permission lock.');
contract_check(str_contains($service, 'Reassign them first.'), 'Assigned staff block role deletion.');
contract_check(str_contains($service, 'last role that can manage roles'), 'Last-manager anti-lockout guard is present.');
contract_check(str_contains($view, 'role-table-desktop'), 'Desktop role register uses a table.');
contract_check(str_contains($view, 'role-cards-grid d-lg-none'), 'Role cards are retained for mobile only.');
contract_check(!str_contains($view, 'data-role-filter="system"'), 'System/custom role filters were removed.');
contract_check(str_contains($staffAdd, 'Organizational Department') && str_contains($staffEdit, 'Organizational Department'), 'Staff forms use departments as the primary organizational unit.');
contract_check(str_contains($staffAdd, 'Academic Program') && str_contains($staffAdd, '(optional)'), 'Academic programs are explicitly optional for non-teaching staff.');
contract_check(str_contains($service, 'RolePermissionCatalog::CATEGORIES'), 'Role editor shares the canonical staff permission categories.');
contract_check(str_contains($service, "permissionCategories['Other Permissions']"), 'Uncategorized future permissions remain visible in the role editor.');
contract_check(str_contains($roleJs, 'data-role-permission-target') && str_contains($roleCss, '.role-permission-category-title'), 'Role permission sections provide category navigation and section styling.');
contract_check(str_contains($addRoleModal, 'Create Authority Role') && !str_contains($addRoleModal, 'name="default_designation"'), 'Role creation is separated from designation management.');
contract_check(
    array_reduce(
        [$addRoleModal, $editRoleModal, $addDesignationModal, $editDesignationModal],
        fn(bool $safe, string $modal): bool => $safe && str_contains($modal, 'method="post"') && str_contains($modal, 'data-ajax-self'),
        true
    ),
    'Role and designation mutation forms bypass the global SPA GET handler.'
);
contract_check(str_contains($roleJs, "['role_name', 'role_slug', 'default_designation']"), 'Legacy role form fields are removed from the browser URL.');
contract_check(
    str_contains($service, "<select name='default_designation'")
        && str_contains($service, '__add_new_designation__')
        && str_contains($ajax, 'DesignationService::getDesignations'),
    'Role designation is selected from the institution designation master.'
);
contract_check(str_contains($roleJs, 'openDesignationMasterForNewTitle'), 'Add New designation opens the Designation Master workflow.');
contract_check(
    str_contains($service, 'data-role-permission-scroll')
        && str_contains($roleJs, 'syncPermissionScrollCues')
        && str_contains($roleCss, '.role-permission-scroll-cue'),
    'Permission category strip provides responsive left and right scroll cues.'
);
contract_check(!str_contains($view, 'desig-avatar-icon'), 'Designation table rows use clean text without repeated decorative icons.');
contract_check(str_contains($roleCss, 'white-space: nowrap;'), 'Staff usage badges keep counts, labels, and icons on one line.');
contract_check(
    str_contains($header, 'roleHeaderCreateRole')
        && str_contains($header, 'roleHeaderCreateDesignation')
        && !str_contains($header, 'Add Designation')
        && str_contains($roleJs, 'syncRoleHeaderAction'),
    'Header shows only the create action belonging to the active tab.'
);
contract_check(
    substr_count($header, 'role-create-fab') === 2
        && str_contains($header, 'data-role-create-action="roles"')
        && str_contains($header, 'data-role-create-action="designations"')
        && substr_count($header, 'fas fa-plus') >= 4,
    'Mobile uses a contextual bottom-right create widget for each tab.'
);
contract_check(
    str_contains($view, 'role-kpi-copy')
        && str_contains($roleCss, '.role-tab-label-short')
        && str_contains($roleCss, 'flex: 1 1 50%')
        && str_contains($roleCss, '.role-create-fab:not(.d-none)'),
    'Role page uses compact responsive stats, one-row mobile tabs, and a floating create action.'
);
contract_check(
    str_contains($view, 'renderResponsiveFilterDrawer')
        && str_contains($view, "'id' => 'roleFilterDrawer'")
        && str_contains($view, "'id' => 'designationFilterDrawer'"),
    'Role and designation search controls use the shared responsive filter drawer.'
);
contract_check(
    str_contains($view, 'id="roleStaffFilter"')
        && str_contains($view, 'id="roleAccessFilter"')
        && str_contains($view, 'id="roleDesignationFilter"')
        && str_contains($view, 'data-staff-state=')
        && str_contains($view, 'data-access-scope=')
        && str_contains($view, 'data-designation-state=')
        && str_contains($roleJs, "['roleStaffFilter', 'roleAccessFilter', 'roleDesignationFilter']"),
    'Role filters cover staff assignment, permission scope, and designation linkage.'
);
contract_check(
    str_contains($view, 'designation-title-cell')
        && str_contains($view, 'designation-role-cell')
        && str_contains($view, 'designation-actions-cell')
        && str_contains($roleCss, 'grid-template-areas:')
        && str_contains($roleCss, '"title status"')
        && str_contains($roleCss, '"actions actions"'),
    'Designation rows become structured cards on mobile while retaining the desktop table.'
);
contract_check(
    substr_count($addDesignationModal . $editDesignationModal, 'modal-dialog-scrollable designation-form-dialog') === 2
        && substr_count($addDesignationModal . $editDesignationModal, 'designation-form-footer') === 2
        && substr_count($addDesignationModal . $editDesignationModal, 'gap-3 designation-form-heading') === 2
        && !str_contains($addDesignationModal . $editDesignationModal, 'gap-2.5')
        && str_contains($roleCss, 'max-height: calc(100dvh - 1rem)')
        && str_contains($roleCss, 'grid-template-columns: auto minmax(0, 1fr)'),
    'Designation add and edit modals stay within the mobile viewport with a visible action footer.'
);

exit($checks === [] ? 0 : 1);
