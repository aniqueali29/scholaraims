<?php

require_once __DIR__ . '/../includes/RolePermissionCatalog.php';

$categorized = array_merge(...array_values(RolePermissionCatalog::CATEGORIES));
$catalogKeys = array_keys(RolePermissionCatalog::MODULES);

sort($categorized);
sort($catalogKeys);

if ($categorized !== $catalogKeys || count($categorized) !== count(array_unique($categorized))) {
    fwrite(STDERR, "FAIL: Every permission must appear in exactly one access-card category.\n");
    exit(1);
}

$accessModal = file_get_contents(__DIR__ . '/../student_management/views/settings/staff/access_modal.php');
$addModal = file_get_contents(__DIR__ . '/../student_management/views/settings/staff/add_modal.php');
$staffCss = file_get_contents(__DIR__ . '/../student_management/assets/css/staff_management.css');
$staffJs = file_get_contents(__DIR__ . '/../student_management/assets/js/staff_management.js');

if (strpos($accessModal, 'foreach($permission_categories as $category => $permissionKeys)') === false
    || strpos($addModal, 'foreach($permission_categories as $category => $permissionKeys)') === false
    || strpos($accessModal, 'data-staff-action="jump-permission-category"') === false
    || strpos($addModal, 'data-staff-action="jump-permission-category"') === false) {
    fwrite(STDERR, "FAIL: Staff permission forms are not rendered by category.\n");
    exit(1);
}

if (strpos($accessModal, 'data-staff-action="scroll-permission-categories"') === false
    || strpos($addModal, 'data-staff-action="scroll-permission-categories"') === false
    || strpos($staffCss, '.staff-permission-jumpbar::-webkit-scrollbar') === false
    || strpos($staffCss, 'scrollbar-width: none') === false
    || strpos($staffJs, 'syncStaffPermissionScrollCues') === false) {
    fwrite(STDERR, "FAIL: Staff permission category strips are missing hidden scrollbars or edge controls.\n");
    exit(1);
}

echo "Staff permission category coverage check passed.\n";
