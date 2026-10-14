<?php

return function(mysqli $conn): bool {
    $legacyRole = 'institution_' . 'admin';
    $canonicalRole = 'super_admin';
    $conn->begin_transaction();
    try {
        $deleteCollisions = $conn->prepare('DELETE legacy FROM roles legacy INNER JOIN roles canonical ON canonical.institution_id = legacy.institution_id AND canonical.role_slug = ? WHERE legacy.role_slug = ?');
        $updateUsers = $conn->prepare('UPDATE users SET role = ? WHERE role = ?');
        $updateRoles = $conn->prepare("UPDATE roles SET role_slug = ?, role_name = 'Super Admin' WHERE role_slug = ?");
        $updateDesignations = $conn->prepare('UPDATE staff_designations SET recommended_role = ? WHERE recommended_role = ?');
        foreach ([$deleteCollisions, $updateUsers, $updateRoles, $updateDesignations] as $statement) {
            if (!$statement) throw new RuntimeException('m116 could not prepare role migration: ' . $conn->error);
        }

        $deleteCollisions->bind_param('ss', $canonicalRole, $legacyRole);
        $deleteCollisions->execute();
        $updateUsers->bind_param('ss', $canonicalRole, $legacyRole);
        $updateUsers->execute();
        $updateRoles->bind_param('ss', $canonicalRole, $legacyRole);
        $updateRoles->execute();
        $updateDesignations->bind_param('ss', $canonicalRole, $legacyRole);
        $updateDesignations->execute();

        $deleteCollisions->close();
        $updateUsers->close();
        $updateRoles->close();
        $updateDesignations->close();
        $conn->commit();
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
};
