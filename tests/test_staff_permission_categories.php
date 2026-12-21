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
$editor = file_get_contents(__DIR__ . '/../student_management/views/settings/staff/permission_editor.php');
$staffJs = file_get_contents(__DIR__ . '/../student_management/assets/js/staff_management.js');

$pages = require __DIR__ . '/../student_management/views/settings/staff/access_pages.php';
$keys = [];
if (array_keys($pages) !== ['Core', 'Academic Operations', 'Campus Management', 'System & Settings']) {
    throw new RuntimeException('Staff navigation must follow the portal sidebar.');
}
foreach ($pages as $group) {
    foreach ($group as $area) {
        foreach ($area as $list) $keys = array_merge($keys, explode(' ', $list));
    }
}
sort($keys);
if ($keys !== array_values(array_diff($catalogKeys, array_keys(RolePermissionCatalog::LEGACY_ALIASES)))
    || !str_contains($accessModal, 'permission_editor.php')
    || !str_contains($addModal, 'permission_editor.php')
    || !str_contains($editor, 'access_pages.php')
    || !str_contains($staffJs, 'initPermissionEditor')) {
    throw new RuntimeException('Staff forms must use the shared editor and cover each assignable grant once.');
}

define('CSP_NONCE', 'fixture');
$_SESSION['csrf_token'] = 'fixture';
$full_modules_list = RolePermissionCatalog::MODULES;
$permission_categories = [['homework', 'registration_records']];
ob_start();
require __DIR__ . '/../student_management/views/settings/staff/access_modal.php';
$markup = ob_get_clean();
if (substr_count($markup, '<optgroup') !== 2 || substr_count($markup, 'data-area=') !== 2
    || !str_contains($markup, 'id="accGroup0"') || !str_contains($markup, 'id="accGroup1"')
    || str_contains($markup, 'System &amp; Settings') || str_contains($markup, 'acc_p_students')
    || !str_contains($markup, 'acc_p_homework') || !str_contains($markup, 'acc_p_registration_records')) {
    throw new RuntimeException('Empty groups must be omitted without changing the assignable subset.');
}

$render = require __DIR__ . '/../student_management/views/settings/staff/permission_editor.php';
ob_start();
$render('add', $permission_categories, $full_modules_list);
$render('edit_role', $permission_categories, $full_modules_list, ['homework']);
$combined = ob_get_clean() . $markup;
preg_match_all('/\sid="([^"]+)"/', $combined, $matches);
if (count($matches[1]) !== count(array_unique($matches[1])) || substr_count($combined, ' checked') !== 1
    || !str_contains($combined, 'id="add_p_homework"') || !str_contains($combined, 'id="edit_role_p_homework"')) {
    throw new RuntimeException('Editor IDs and checked permissions must be scoped to their host.');
}
echo "Staff permission category coverage check passed.\n";
