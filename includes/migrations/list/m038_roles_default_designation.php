<?php
/**
 * Migration: m038_roles_default_designation
 * Add default_designation column to roles table and seed system role default designations.
 * ScholarAIMS Modular Architecture
 */

return function(mysqli $conn): bool {
    $colRes = $conn->query("SHOW COLUMNS FROM roles LIKE 'default_designation'");
    if (!$colRes) {
        return false;
    }

    if ($colRes->num_rows === 0) {
        if (!$conn->query("ALTER TABLE roles ADD default_designation VARCHAR(100) NULL AFTER permissions")) {
            return false;
        }
    }

    // Backfill system role default designations if empty
    $systemDefaults = [
        'admin'       => 'Administrator',
        'principal'   => 'Principal',
        'teacher'     => 'Teacher / Lecturer',
        'staff'       => 'Office Staff',
        'hod'         => 'Head of Department',
        'coordinator' => 'Program Coordinator',
        'accountant'  => 'Accountant',
        'operator'    => 'Data Entry Operator'
    ];

    $updStmt = $conn->prepare("UPDATE roles SET default_designation = ? WHERE role_slug = ? AND (default_designation IS NULL OR default_designation = '')");
    if ($updStmt) {
        foreach ($systemDefaults as $slug => $desig) {
            $updStmt->bind_param("ss", $desig, $slug);
            $updStmt->execute();
        }
        $updStmt->close();
    }

    return true;
};
