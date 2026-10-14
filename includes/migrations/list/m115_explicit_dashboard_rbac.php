<?php

require_once __DIR__ . '/../../RolePermissionCatalog.php';

return function(mysqli $conn): bool {
    $institutionIds = [];
    $result = $conn->query('SELECT id FROM institutions ORDER BY id');
    if (!$result) {
        throw new RuntimeException('m115 could not load institutions: ' . $conn->error);
    }
    while ($row = $result->fetch_assoc()) {
        $institutionIds[] = (int)$row['id'];
    }
    $result->free();

    $selectRole = $conn->prepare('SELECT id FROM roles WHERE institution_id = ? AND role_slug = ? LIMIT 1');
    $insertRole = $conn->prepare('INSERT INTO roles (institution_id, role_name, role_slug, permissions, default_designation, is_system) VALUES (?, ?, ?, ?, ?, 1)');
    $updateRole = $conn->prepare('UPDATE roles SET role_name = ?, permissions = ?, default_designation = ?, is_system = 1 WHERE id = ? AND institution_id = ?');
    $updateUsers = $conn->prepare("UPDATE users SET permissions = CONCAT(TRIM(BOTH ',' FROM permissions), ',dashboard_faculty') WHERE institution_id = ? AND role IN ('teacher','faculty','instructor','professor','staff','hod','coordinator') AND permissions IS NOT NULL AND permissions <> '' AND permissions <> 'all' AND FIND_IN_SET('dashboard_faculty', REPLACE(permissions, ' ', '')) = 0");
    $updateFinanceUsers = $conn->prepare("UPDATE users SET permissions = CONCAT(TRIM(BOTH ',' FROM permissions), ',dashboard_finance') WHERE institution_id = ? AND role IN ('accountant','finance','accounts','finance_hod') AND permissions IS NOT NULL AND permissions <> '' AND permissions <> 'all' AND FIND_IN_SET('dashboard_finance', REPLACE(permissions, ' ', '')) = 0");
    $updateAdmissionUsers = $conn->prepare("UPDATE users SET permissions = CONCAT(TRIM(BOTH ',' FROM permissions), ',dashboard_admissions') WHERE institution_id = ? AND role IN ('admissions','admission_officer','admissions_hod','registrar','registration','operator') AND permissions IS NOT NULL AND permissions <> '' AND permissions <> 'all' AND FIND_IN_SET('dashboard_admissions', REPLACE(permissions, ' ', '')) = 0");

    foreach ([$selectRole, $insertRole, $updateRole, $updateUsers, $updateFinanceUsers, $updateAdmissionUsers] as $statement) {
        if (!$statement) {
            throw new RuntimeException('m115 could not prepare RBAC statements: ' . $conn->error);
        }
    }

    $conn->begin_transaction();
    try {
        foreach ($institutionIds as $institutionId) {
            foreach (RolePermissionCatalog::systemRoles() as $slug => $definition) {
                $selectRole->bind_param('is', $institutionId, $slug);
                $selectRole->execute();
                $existing = $selectRole->get_result()->fetch_assoc();

                $name = $definition['name'];
                $permissions = $definition['perms'];
                $designation = $definition['default_designation'];
                if ($existing) {
                    $roleId = (int)$existing['id'];
                    $updateRole->bind_param('sssii', $name, $permissions, $designation, $roleId, $institutionId);
                    $updateRole->execute();
                } else {
                    $insertRole->bind_param('issss', $institutionId, $name, $slug, $permissions, $designation);
                    $insertRole->execute();
                }
            }

            $updateUsers->bind_param('i', $institutionId);
            $updateUsers->execute();
            $updateFinanceUsers->bind_param('i', $institutionId);
            $updateFinanceUsers->execute();
            $updateAdmissionUsers->bind_param('i', $institutionId);
            $updateAdmissionUsers->execute();
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    } finally {
        $selectRole->close();
        $insertRole->close();
        $updateRole->close();
        $updateUsers->close();
        $updateFinanceUsers->close();
        $updateAdmissionUsers->close();
    }

    return true;
};
