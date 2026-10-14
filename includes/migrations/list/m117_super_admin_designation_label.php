<?php

return function(mysqli $conn): bool {
    $legacyName = 'Institution ' . 'admin';
    $legacyKey = 'institution ' . 'admin';
    $canonicalName = 'Super Admin';
    $canonicalKey = 'super admin';

    $canonicalRole = 'super_admin';
    $conn->begin_transaction();
    try {
        $deleteDuplicate = $conn->prepare(
            'DELETE legacy FROM staff_designations legacy INNER JOIN staff_designations canonical ON canonical.institution_id = legacy.institution_id AND canonical.normalized_name = ? WHERE legacy.normalized_name = ?'
        );
        $updateLegacy = $conn->prepare(
            'UPDATE staff_designations SET name = ?, normalized_name = ?, recommended_role = ? WHERE LOWER(name) = LOWER(?) OR normalized_name = ?'
        );
        $updateCanonical = $conn->prepare(
            'UPDATE staff_designations SET name = ?, recommended_role = ? WHERE normalized_name = ?'
        );
        foreach ([$deleteDuplicate, $updateLegacy, $updateCanonical] as $statement) {
            if (!$statement) {
                throw new RuntimeException('m117 could not prepare designation migration: ' . $conn->error);
            }
        }

        $deleteDuplicate->bind_param('ss', $canonicalKey, $legacyKey);
        $deleteDuplicate->execute();
        $updateLegacy->bind_param('sssss', $canonicalName, $canonicalKey, $canonicalRole, $legacyName, $legacyKey);
        $updateLegacy->execute();
        $updateCanonical->bind_param('sss', $canonicalName, $canonicalRole, $canonicalKey);
        $updateCanonical->execute();

        $deleteDuplicate->close();
        $updateLegacy->close();
        $updateCanonical->close();
        $conn->commit();
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
};
