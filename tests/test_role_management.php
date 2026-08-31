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
$exitCode = 0;

try {
    $institution = $conn->query('SELECT id FROM institutions ORDER BY id ASC LIMIT 1')->fetch_assoc();
    role_assert(is_array($institution), 'No institution is available for role checks.');
    $institutionId = (int)$institution['id'];
    $email = 'E2E_TEST_role_' . $suffix . '@example.invalid';

    $reserved = RoleService::createRole($conn, $institutionId, 'E2E Test Reserved', 'admin', $email);
    role_assert(($reserved['success'] ?? true) === false && ($reserved['code'] ?? 0) === 409, 'Reserved system role slug was accepted.');

    $slug = 'e2e_role_' . $suffix;
    $created = RoleService::createRole($conn, $institutionId, 'E2E Test Role ' . $suffix, $slug, $email);
    role_assert(($created['success'] ?? false) === true, 'Custom role creation failed.');

    $roleStmt = $conn->prepare('SELECT id, permissions, is_system FROM roles WHERE institution_id = ? AND role_slug = ? LIMIT 1');
    $roleStmt->bind_param('is', $institutionId, $slug);
    $roleStmt->execute();
    $role = $roleStmt->get_result()->fetch_assoc();
    $roleStmt->close();
    role_assert(is_array($role) && (int)$role['is_system'] === 0, 'Custom role was not stored correctly.');
    $roleId = (int)$role['id'];

    $updated = RoleService::updatePermissions($conn, $institutionId, $roleId, ['students', 'not_a_permission', 'attendance'], $email);
    role_assert(($updated['success'] ?? false) === true, 'Custom role permission update failed.');

    $permissionsStmt = $conn->prepare('SELECT permissions FROM roles WHERE id = ? AND institution_id = ?');
    $permissionsStmt->bind_param('ii', $roleId, $institutionId);
    $permissionsStmt->execute();
    $permissions = (string)($permissionsStmt->get_result()->fetch_assoc()['permissions'] ?? '');
    $permissionsStmt->close();
    role_assert($permissions === 'students,attendance', 'Unknown role permission was persisted.');

    $systemRoleStmt = $conn->prepare("SELECT id FROM roles WHERE institution_id = ? AND is_system = 1 LIMIT 1");
    $systemRoleStmt->bind_param('i', $institutionId);
    $systemRoleStmt->execute();
    $systemRole = $systemRoleStmt->get_result()->fetch_assoc();
    $systemRoleStmt->close();
    role_assert(is_array($systemRole), 'No system role is available for protection test.');

    $systemUpdate = RoleService::updatePermissions($conn, $institutionId, (int)$systemRole['id'], ['students'], $email);
    role_assert(($systemUpdate['success'] ?? true) === false && ($systemUpdate['code'] ?? 0) === 403, 'System role permissions were modified.');

    echo "Role management checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    if ($roleId > 0) {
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
