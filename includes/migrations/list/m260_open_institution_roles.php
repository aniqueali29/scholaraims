<?php
/**
 * Convert legacy protected role rows into institution-owned editable roles.
 * The column remains for backwards-compatible schema reads but is no longer authoritative.
 */
return function(mysqli $conn): bool {
    $seedSql = "INSERT INTO roles (institution_id, role_name, role_slug, permissions, default_designation, is_system)
        SELECT i.id, 'Super Admin', 'super_admin', 'all', 'Administrator', 0
        FROM institutions i
        WHERE NOT EXISTS (
            SELECT 1 FROM roles r WHERE r.institution_id = i.id AND r.role_slug = 'super_admin'
        )";
    if (!$conn->query($seedSql)) return false;
    if (!$conn->query("UPDATE roles SET is_system = 0 WHERE is_system <> 0")) return false;
    return (bool)$conn->query("UPDATE staff_designations SET source = 'manual' WHERE source = 'system'");
};
