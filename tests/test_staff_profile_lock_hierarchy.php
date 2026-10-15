<?php
require_once __DIR__ . '/../includes/StaffService.php';
require_once __DIR__ . '/../includes/AuditActionRegistry.php';

function lock_assert(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

lock_assert(StaffService::canManageProfile('staff', 'teacher', 'none'), 'authorized staff can manage an unlocked ordinary profile');
lock_assert(!StaffService::canManageProfile('staff', 'teacher', 'admin'), 'admin lock blocks ordinary staff');
lock_assert(StaffService::canManageProfile('admin', 'teacher', 'admin'), 'admin can manage an admin-locked ordinary profile');
lock_assert(!StaffService::canManageProfile('admin', 'teacher', 'super_admin'), 'super-admin lock blocks administrators');
lock_assert(StaffService::canManageProfile('super_admin', 'teacher', 'super_admin'), 'super admin can manage a super-admin-locked ordinary profile');
lock_assert(!StaffService::canManageProfile('admin', 'admin', 'none'), 'administrator cannot manage another administrator');
lock_assert(StaffService::canManageProfile('super_admin', 'admin', 'none'), 'super admin can manage an administrator');
lock_assert(StaffService::canManageProfile('super_admin', 'admin', 'super_admin'), 'super admin can manage a super-admin-protected administrator');
lock_assert(!StaffService::canManageProfile('super_admin', 'super_admin', 'none'), 'super-admin accounts remain outside staff lifecycle management');
lock_assert(!StaffService::canManageProfile('super_admin', 'owner', 'none'), 'owner accounts remain outside staff lifecycle management');
lock_assert(!StaffService::canManageProfile('super_admin', 'student', 'none'), 'student accounts remain outside staff management');
lock_assert(AuditActionRegistry::has('STAFF_PROFILE_LOCKED'), 'profile lock changes use a registered audit action');
lock_assert(AuditActionRegistry::has('STAFF_PROFILE_UNLOCKED'), 'profile unlock changes use a registered audit action');

$staffTableSource = str_replace("\r\n", "\n", (string)file_get_contents(__DIR__ . '/../student_management/views/settings/staff/table.php'));
$staffServiceSource = (string)file_get_contents(__DIR__ . '/../includes/StaffService.php');
$staffJsSource = (string)file_get_contents(__DIR__ . '/../student_management/assets/js/staff_management.js');
lock_assert(
    !str_contains($staffTableSource, "<?php if (\$targetRole !== 'admin'): ?>\n                                            <li><button type=\"button\" class=\"dropdown-item py-2 rounded-3 d-flex align-items-center gap-2\" data-staff-action=\"manage-access\""),
    'manageable administrator profiles expose module permissions to super admins'
);
lock_assert(
    !str_contains($staffServiceSource, 'Administrator permissions are controlled by the protected system role.'),
    'permission updates rely on the central profile hierarchy instead of a duplicate administrator block'
);
lock_assert(
    str_contains($staffJsSource, "document.body.appendChild(menu)") && str_contains($staffJsSource, "strategy: 'fixed'"),
    'staff action dropdowns escape the responsive table clipping container'
);

echo "Staff profile lock hierarchy checks passed.\n";
