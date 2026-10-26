<?php
/**
 * Test suite to verify:
 * 1. Active staff row dropdown has NO "Delete Staff".
 * 2. Inactive staff row dropdown HAS "Delete Staff".
 * 3. Left staff row dropdown HAS "Delete Staff".
 * 4. All rows have "Change Status" submenu with Active, Inactive, Left options.
 */
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/StaffService.php';

function assert_test(bool $cond, string $msg): void {
    if (!$cond) {
        echo "  [FAIL] $msg\n";
        throw new RuntimeException("Assertion failed: $msg");
    }
    echo "  [PASS] $msg\n";
}

if (!defined('CSP_NONCE')) {
    define('CSP_NONCE', 'test_nonce_12345');
}

echo "========================================================================\n";
echo "   Staff Management Row Action Dropdown UI Verification Suite          \n";
echo "========================================================================\n\n";

// Helper function to render a single row or simulated table with mock staff items
function renderStaffTable(array $staffList, int $institutionId = 1): string {
    $staff_members = $staffList;
    $overview = [
        'current_page'  => 1,
        'limit'         => 20,
        'total_records' => count($staffList),
        'total_pages'   => 1,
    ];
    $filters = [
        'role'        => '',
        'dept'        => '',
        'designation' => '',
        'status'      => 'all',
        'search'      => '',
        'sort'        => 'u.created_at',
        'order'       => 'DESC',
    ];
    $institution_id = $institutionId;
    $departments = [];
    $roles = [];
    $staffTableInstitutionId = $institutionId;

    ob_start();
    include __DIR__ . '/../student_management/views/settings/staff/table.php';
    return (string)ob_get_clean();
}

$mockActiveStaff = [
    'id' => 9001,
    'name' => 'Active Test Teacher',
    'email' => 'active_test@example.invalid',
    'phone' => '03001234567',
    'role' => 'teacher',
    'designation' => 'Math Teacher',
    'employment_type' => 'full_time',
    'staff_status' => 'active',
    'department_name' => 'Academics',
    'technology_names' => 'Math',
    'profile_photo' => null,
];

$mockInactiveStaff = [
    'id' => 9002,
    'name' => 'Inactive Test Teacher',
    'email' => 'inactive_test@example.invalid',
    'phone' => '03001234568',
    'role' => 'teacher',
    'designation' => 'Physics Teacher',
    'employment_type' => 'full_time',
    'staff_status' => 'inactive',
    'department_name' => 'Academics',
    'technology_names' => 'Physics',
    'profile_photo' => null,
];

$mockLeftStaff = [
    'id' => 9003,
    'name' => 'Left Test Teacher',
    'email' => 'left_test@example.invalid',
    'phone' => '03001234569',
    'role' => 'teacher',
    'designation' => 'Chem Teacher',
    'employment_type' => 'full_time',
    'staff_status' => 'left',
    'department_name' => 'Academics',
    'technology_names' => 'Chemistry',
    'profile_photo' => null,
];

echo "--- 1. Testing Active Staff Dropdown ---\n";
$htmlActive = renderStaffTable([$mockActiveStaff]);
assert_test(strpos($htmlActive, 'class="staff-technologies-cell"') !== false, "Technologies column has a dedicated responsive cell");
assert_test(strpos($htmlActive, 'class="staff-technologies-list"') !== false, "Technology badges render inside a wrapping container");
$staffCss = (string)file_get_contents(__DIR__ . '/../student_management/assets/css/staff_management.css');
$editStaffModal = (string)file_get_contents(__DIR__ . '/../student_management/views/settings/staff/edit_modal.php');
assert_test((bool)preg_match('/\.staff-technologies-list\s*\{[^}]*flex-wrap:\s*wrap;/s', $staffCss), "Technology badge container wraps instead of widening the page");
assert_test((bool)preg_match('/td\.staff-technologies-cell\s*\{[^}]*white-space:\s*normal;/s', $staffCss), "Technologies cell overrides the table-wide no-wrap rule");
assert_test((bool)preg_match('/\.table-responsive\s*\{[^}]*max-width:\s*100%;[^}]*overflow-x:\s*auto\s*!important;/s', $staffCss), "Staff table keeps horizontal overflow inside its responsive container");
assert_test(strpos($staffCss, '@media (min-width: 992px)') === false || !preg_match('/@media\s*\(min-width:\s*992px\)[\s\S]*?\.table-responsive\s*\{[^}]*overflow:\s*visible/s', $staffCss), "Desktop layout does not disable responsive table scrolling");
assert_test((bool)preg_match('/\.main-wrapper-refined\s*\{[^}]*min-width:\s*0;[^}]*max-width:\s*100%;[^}]*overflow-x:\s*hidden;/s', $staffCss), "Staff page cannot widen the application shell");
assert_test(strpos($editStaffModal, 'gap-3 staff-edit-modal-title') !== false, "Edit Staff heading keeps visible space between its icon and title");
assert_test(strpos($staffCss, '#editStaffModal .modal-content') !== false && strpos($staffCss, 'calc(100dvh - 16px)') !== false && strpos($staffCss, '@media (max-width: 359.98px)') !== false, "Edit Staff modal adapts to tablet, phone, and narrow-phone viewports");
assert_test(strpos($htmlActive, 'data-staff-action="delete-staff"') === false, "Active staff dropdown strictly DOES NOT contain 'Delete Staff'");
assert_test(strpos($htmlActive, 'data-staff-action="toggle-status-submenu"') !== false, "Active staff dropdown contains 'Change Status' submenu toggle");
assert_test(strpos($htmlActive, 'dropdown-submenu-menu') !== false, "Active staff dropdown contains nested dropdown-submenu-menu");
assert_test(strpos($htmlActive, 'data-status="active"') !== false, "Nested menu contains Mark Active option");
assert_test(strpos($htmlActive, 'data-status="inactive"') !== false, "Nested menu contains Mark Inactive option");
assert_test(strpos($htmlActive, 'data-status="left"') !== false, "Nested menu contains Mark Left option");
assert_test(strpos($htmlActive, 'Current</span>') !== false, "Active status is visually indicated with 'Current' badge");

echo "\n--- 2. Testing Inactive Staff Dropdown ---\n";
$htmlInactive = renderStaffTable([$mockInactiveStaff]);
assert_test(strpos($htmlInactive, 'data-staff-action="delete-staff"') !== false, "Inactive staff dropdown DOES contain 'Delete Staff'");
assert_test(strpos($htmlInactive, 'data-staff-action="toggle-status-submenu"') !== false, "Inactive staff dropdown contains 'Change Status' submenu toggle");
assert_test(strpos($htmlInactive, 'data-status="active"') !== false, "Inactive staff submenu contains Mark Active");
assert_test(strpos($htmlInactive, 'data-status="left"') !== false, "Inactive staff submenu contains Mark Left");

echo "\n--- 3. Testing Left Staff Dropdown ---\n";
$htmlLeft = renderStaffTable([$mockLeftStaff]);
assert_test(strpos($htmlLeft, 'data-staff-action="delete-staff"') !== false, "Left staff dropdown DOES contain 'Delete Staff'");
assert_test(strpos($htmlLeft, 'data-staff-action="toggle-status-submenu"') !== false, "Left staff dropdown contains 'Change Status' submenu toggle");
assert_test(strpos($htmlLeft, 'data-status="active"') !== false, "Left staff submenu contains Mark Active");
assert_test(strpos($htmlLeft, 'data-status="inactive"') !== false, "Left staff submenu contains Mark Inactive");

echo "\n========================================================================\n";
echo "🎉 ALL STAFF DROPDOWN UI TESTS PASSED SUCCESSFULLY!\n";
echo "========================================================================\n";
