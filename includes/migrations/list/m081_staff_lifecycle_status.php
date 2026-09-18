<?php
/**
 * Migration: Staff Lifecycle Status (Active, Inactive, Left)
 *
 * 1. Adds `staff_status ENUM('active','inactive','left') NOT NULL DEFAULT 'active'` column to `users` table.
 * 2. Adds index `idx_users_inst_staff_status (institution_id, staff_status)`.
 * 3. Backfills existing staff records:
 *    - Staff with `blocked = 1` set to `staff_status = 'inactive'`.
 *    - Staff with `blocked = 0` or NULL set to `staff_status = 'active'`.
 *    - Strictly excludes non-staff roles ('super_admin', 'institution_admin', 'admin', 'owner', 'student').
 */
return function(mysqli $conn): bool {
    // 1. Check if column already exists
    $colCheck = $conn->query("SHOW COLUMNS FROM users LIKE 'staff_status'");
    if ($colCheck && $colCheck->num_rows === 0) {
        $alterSql = "ALTER TABLE users ADD COLUMN staff_status ENUM('active','inactive','left') NOT NULL DEFAULT 'active' AFTER employment_type";
        if (!$conn->query($alterSql)) {
            error_log("Migration m081 Error adding staff_status column: " . $conn->error);
            return false;
        }
    }

    // 2. Add index if not exists
    $idxCheck = $conn->query("SHOW INDEX FROM users WHERE Key_name = 'idx_users_inst_staff_status'");
    if ($idxCheck && $idxCheck->num_rows === 0) {
        $idxSql = "ALTER TABLE users ADD INDEX idx_users_inst_staff_status (institution_id, staff_status)";
        if (!$conn->query($idxSql)) {
            error_log("Migration m081 Error adding idx_users_inst_staff_status index: " . $conn->error);
            return false;
        }
    }

    // 3. Backfill existing staff records
    // Map blocked staff to 'inactive' by default (temporary pause/suspension, not departed)
    $backfillInactive = "UPDATE users 
        SET staff_status = 'inactive' 
        WHERE blocked = 1 
          AND role NOT IN ('super_admin', 'institution_admin', 'admin', 'owner', 'student')";
    if (!$conn->query($backfillInactive)) {
        error_log("Migration m081 Error backfilling inactive staff: " . $conn->error);
        return false;
    }

    // Map unblocked staff to 'active'
    $backfillActive = "UPDATE users 
        SET staff_status = 'active' 
        WHERE (blocked = 0 OR blocked IS NULL) 
          AND role NOT IN ('super_admin', 'institution_admin', 'admin', 'owner', 'student')";
    if (!$conn->query($backfillActive)) {
        error_log("Migration m081 Error backfilling active staff: " . $conn->error);
        return false;
    }

    return true;
};
