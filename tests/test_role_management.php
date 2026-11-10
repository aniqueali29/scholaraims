<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../includes/RoleService.php';

function role_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = strtolower(bin2hex(random_bytes(4)));
$institutionId = 0;
$roleId = 0;
$assignedUserId = 0;
$roleDepartmentId = 0;
$exitCode = 0;

try {
    $institution = $conn->query('SELECT id FROM institutions ORDER BY id ASC LIMIT 1')->fetch_assoc();
    role_assert(is_array($institution), 'No institution is available for role checks.');
    $institutionId = (int)$institution['id'];
    $email = 'E2E_TEST_role_' . $suffix . '@example.invalid';

    $reserved = RoleService::createRole($conn, $institutionId, 'E2E Test Reserved', 'student', $email);
    role_assert(($reserved['success'] ?? true) === false && ($reserved['code'] ?? 0) === 409, 'Reserved student identity slug was accepted.');

    $slug = 'e2e_role_' . $suffix;
    $created = RoleService::createRole($conn, $institutionId, 'E2E Test Role ' . $suffix, $slug, $email);
    role_assert(($created['success'] ?? false) === true, 'Custom role creation failed.');

    $roleStmt = $conn->prepare('SELECT id, permissions, is_system FROM roles WHERE institution_id = ? AND role_slug = ? LIMIT 1');
    $roleStmt->bind_param('is', $institutionId, $slug);
    $roleStmt->execute();
    $role = $roleStmt->get_result()->fetch_assoc();
    $roleStmt->close();
    role_assert(is_array($role) && (int)$role['is_system'] === 0, 'Role was not stored correctly.');
    $roleId = (int)$role['id'];

    $escalation = RoleService::updatePermissions(
        $conn,
        $institutionId,
        $roleId,
        ['students', 'fee_payment_reverse'],
        $email,
        'custom_manager',
        ['role_management', 'students']
    );
    role_assert(($escalation['success'] ?? true) === false && ($escalation['code'] ?? 0) === 403, 'A role manager delegated authority they did not hold.');

    $updated = RoleService::updatePermissions($conn, $institutionId, $roleId, ['students', 'not_a_permission', 'attendance'], $email, 'super_admin', ['all']);
    role_assert(($updated['success'] ?? false) === true, 'Custom role permission update failed.');

    $strongRoleEdit = RoleService::updatePermissions(
        $conn,
        $institutionId,
        $roleId,
        ['students'],
        $email,
        'custom_manager',
        ['role_management', 'students']
    );
    role_assert(($strongRoleEdit['success'] ?? true) === false && ($strongRoleEdit['code'] ?? 0) === 403, 'A role manager modified a role containing authority above their own.');

    $permissionsStmt = $conn->prepare('SELECT permissions FROM roles WHERE id = ? AND institution_id = ?');
    $permissionsStmt->bind_param('ii', $roleId, $institutionId);
    $permissionsStmt->execute();
    $permissions = (string)($permissionsStmt->get_result()->fetch_assoc()['permissions'] ?? '');
    $permissionsStmt->close();
    role_assert($permissions === 'students,attendance', 'Unknown role permission was persisted.');

    $conn->query("UPDATE roles SET is_system = 1 WHERE id = {$roleId} AND institution_id = {$institutionId}");
    $openUpdate = RoleService::updatePermissions($conn, $institutionId, $roleId, ['students', 'attendance'], $email, 'super_admin', ['all']);
    role_assert(($openUpdate['success'] ?? false) === true, 'A legacy system-marked role remained locked.');
    $openRole = RoleService::getRole($conn, $institutionId, $roleId);
    role_assert((int)($openRole['is_system'] ?? 1) === 0, 'Editing did not normalize the legacy system marker.');

    $enableHead = RoleService::updatePermissions($conn, $institutionId, $roleId, ['students', 'attendance'], $email, 'super_admin', ['all'], null, true);
    role_assert(($enableHead['success'] ?? false) === true, 'Department Head toggle could not be enabled.');
    $departmentStmt = $conn->prepare('SELECT id FROM staff_departments WHERE institution_id = ? AND source_role_id = ? LIMIT 1');
    $departmentStmt->bind_param('ii', $institutionId, $roleId);
    $departmentStmt->execute();
    $roleDepartmentId = (int)($departmentStmt->get_result()->fetch_assoc()['id'] ?? 0);
    $departmentStmt->close();
    role_assert($roleDepartmentId > 0, 'Department Head role did not produce an organizational department.');

    $headStaffEmail = 'E2E_TEST_head_staff_' . $suffix . '@example.invalid';
    $headStaff = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, staff_department_id, staff_status, blocked, created_at) VALUES (?, 'E2E Head Staff', ?, 'hash', ?, ?, 'active', 0, NOW())");
    $headStaff->bind_param('issi', $institutionId, $headStaffEmail, $slug, $roleDepartmentId);
    $headStaff->execute();
    $assignedUserId = (int)$conn->insert_id;
    $headStaff->close();

    $disableAssignedHead = RoleService::updatePermissions($conn, $institutionId, $roleId, ['students', 'attendance'], $email, 'super_admin', ['all'], null, false);
    role_assert(($disableAssignedHead['success'] ?? true) === false && ($disableAssignedHead['code'] ?? 0) === 409, 'Assigned role-backed department was disabled without transferring staff.');

    $deleteHeadStaff = $conn->prepare('DELETE FROM users WHERE id = ? AND institution_id = ?');
    $deleteHeadStaff->bind_param('ii', $assignedUserId, $institutionId);
    $deleteHeadStaff->execute();
    $deleteHeadStaff->close();
    $assignedUserId = 0;

    $disableHead = RoleService::updatePermissions($conn, $institutionId, $roleId, ['students', 'attendance'], $email, 'super_admin', ['all'], null, false);
    role_assert(($disableHead['success'] ?? false) === true, 'Unassigned Department Head toggle could not be disabled.');
    $departmentCheck = $conn->prepare('SELECT id FROM staff_departments WHERE institution_id = ? AND source_role_id = ? LIMIT 1');
    $departmentCheck->bind_param('ii', $institutionId, $roleId);
    $departmentCheck->execute();
    role_assert($departmentCheck->get_result()->num_rows === 0, 'Disabling the head toggle left an orphan department.');
    $departmentCheck->close();
    $roleDepartmentId = 0;

    $staffEmail = 'E2E_TEST_role_staff_' . $suffix . '@example.invalid';
    $staffStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, staff_status, blocked, created_at) VALUES (?, 'E2E Role Staff', ?, 'hash', ?, 'active', 0, NOW())");
    $staffStmt->bind_param('iss', $institutionId, $staffEmail, $slug);
    $staffStmt->execute();
    $assignedUserId = (int)$conn->insert_id;
    $staffStmt->close();

    $deleteAssigned = RoleService::deleteRole($conn, $institutionId, $roleId, $email, 'super_admin', ['all']);
    role_assert(($deleteAssigned['success'] ?? true) === false && ($deleteAssigned['code'] ?? 0) === 409, 'Assigned role was deleted or did not fail with 409.');

    $deleteUser = $conn->prepare('DELETE FROM users WHERE id = ? AND institution_id = ?');
    $deleteUser->bind_param('ii', $assignedUserId, $institutionId);
    $deleteUser->execute();
    $deleteUser->close();
    $assignedUserId = 0;

    $deleteUnassigned = RoleService::deleteRole($conn, $institutionId, $roleId, $email, 'super_admin', ['all']);
    role_assert(($deleteUnassigned['success'] ?? false) === true, 'Unassigned role could not be deleted.');
    $roleId = 0;

    echo "Role management checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    if ($assignedUserId > 0) {
        $deleteUser = $conn->prepare('DELETE FROM users WHERE id = ? AND institution_id = ?');
        $deleteUser->bind_param('ii', $assignedUserId, $institutionId);
        $deleteUser->execute();
        $deleteUser->close();
    }
    if ($roleId > 0) {
        $deleteDepartment = $conn->prepare('DELETE FROM staff_departments WHERE institution_id = ? AND source_role_id = ?');
        $deleteDepartment->bind_param('ii', $institutionId, $roleId);
        $deleteDepartment->execute();
        $deleteDepartment->close();
        $deleteRole = $conn->prepare('DELETE FROM roles WHERE id = ? AND institution_id = ? AND is_system = 0');
        $deleteRole->bind_param('ii', $roleId, $institutionId);
        $deleteRole->execute();
        $deleteRole->close();
    }
    if ($institutionId > 0) {
        $pattern = '%E2E_TEST_role_' . $suffix . '%';
        $deleteLogs = $conn->prepare('DELETE FROM admin_logs WHERE institution_id = ? AND details LIKE ?');
        $deleteLogs->bind_param('is', $institutionId, $pattern);
        $deleteLogs->execute();
        $deleteLogs->close();
    }
}

exit($exitCode);
