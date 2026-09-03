<?php
/**
 * Migration: m039_users_role_varchar
 * Convert users.role from fixed ENUM to VARCHAR(50) to support dynamic and custom institutional roles.
 * ScholarAIMS Modular Architecture
 */

return function(mysqli $conn): bool {
    $colRes = $conn->query("SHOW COLUMNS FROM users LIKE 'role'");
    if (!$colRes) {
        return false;
    }

    $col = $colRes->fetch_assoc();
    if ($col && stripos($col['Type'], 'enum') !== false) {
        if (!$conn->query("ALTER TABLE users MODIFY COLUMN role VARCHAR(50) NOT NULL DEFAULT 'staff'")) {
            return false;
        }
    }

    return true;
};
