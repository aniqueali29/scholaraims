<?php
/**
 * Migration: Backfill Staff Department & Employment Type
 *
 * 1. Normalizes all blank/invalid `users.employment_type` to `'full_time'`, strictly scoped to staff roles.
 * 2. Assigns default DAE program group (`department_id`) to staff where missing, strictly scoped per institution.
 * 
 * Note: Pure DB-native migration. Zero filesystem or DBF dependencies.
 */
return function(mysqli $conn): bool {
    // 1. Normalize invalid/empty employment_type values strictly scoped to staff roles
    $normSql = "UPDATE users
        SET employment_type = 'full_time'
        WHERE (employment_type IS NULL
           OR employment_type = ''
           OR employment_type NOT IN ('full_time', 'part_time', 'contract'))
          AND role NOT IN ('super_admin', 'institution_admin', 'admin', 'owner', 'student')";
    if (!$conn->query($normSql)) {
        error_log("Migration m079 Error normalizing staff employment_type: " . $conn->error);
        return false;
    }

    // 2. Assign default DAE department per tenant for staff with missing department_id
    $instRes = $conn->query("SELECT DISTINCT id FROM institutions");
    if ($instRes) {
        while ($inst = $instRes->fetch_assoc()) {
            $instId = (int)$inst['id'];

            // Find DAE department first, or fallback to first department
            $dStmt = $conn->prepare("SELECT id FROM departments WHERE institution_id = ? AND (name LIKE '%D.A.E%' OR name LIKE '%DAE%' OR description LIKE '%DAE%') ORDER BY id ASC LIMIT 1");
            $defaultDeptId = null;
            if ($dStmt) {
                $dStmt->bind_param("i", $instId);
                $dStmt->execute();
                $dRow = $dStmt->get_result()->fetch_assoc();
                $dStmt->close();
                if ($dRow && !empty($dRow['id'])) {
                    $defaultDeptId = (int)$dRow['id'];
                }
            }

            if (!$defaultDeptId) {
                $dStmt2 = $conn->prepare("SELECT id FROM departments WHERE institution_id = ? ORDER BY id ASC LIMIT 1");
                if ($dStmt2) {
                    $dStmt2->bind_param("i", $instId);
                    $dStmt2->execute();
                    $dRow2 = $dStmt2->get_result()->fetch_assoc();
                    $dStmt2->close();
                    if ($dRow2 && !empty($dRow2['id'])) {
                        $defaultDeptId = (int)$dRow2['id'];
                    }
                }
            }

            if ($defaultDeptId) {
                $uStmt = $conn->prepare("UPDATE users SET department_id = ? WHERE institution_id = ? AND (department_id IS NULL OR department_id = 0) AND role NOT IN ('super_admin', 'institution_admin', 'admin', 'owner', 'student')");
                if ($uStmt) {
                    $uStmt->bind_param("ii", $defaultDeptId, $instId);
                    $uStmt->execute();
                    $uStmt->close();
                }
            }
        }
    }

    return true;
};
