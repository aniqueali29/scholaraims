<?php
/**
 * Migration: Cleanup Non-Staff Employment Type & Set Column Default NULL
 *
 * 1. Modifies `users.employment_type` column default to NULL so students/admins do not get 'full_time' by default.
 * 2. Resets `employment_type = NULL` for all non-staff accounts (super_admin, institution_admin, student).
 */
return function(mysqli $conn): bool {
    // 1. Alter users.employment_type column default to NULL
    $alterSql = "ALTER TABLE users MODIFY COLUMN employment_type ENUM('full_time', 'part_time', 'contract') DEFAULT NULL";
    if (!$conn->query($alterSql)) {
        error_log("Migration m080 Error altering users.employment_type default: " . $conn->error);
        return false;
    }

    // 2. Reset employment_type to NULL for non-staff accounts
    $cleanupSql = "UPDATE users 
        SET employment_type = NULL 
        WHERE role IN ('super_admin', 'institution_admin', 'admin', 'owner', 'student')";
    if (!$conn->query($cleanupSql)) {
        error_log("Migration m080 Error resetting non-staff employment_type: " . $conn->error);
        return false;
    }

    return true;
};
