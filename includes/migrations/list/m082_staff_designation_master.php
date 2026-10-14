<?php
/**
 * Migration: m082_staff_designation_master
 * Creates the staff_designations master table, seeds system designations,
 * and backfills distinct designations from users table with recommended roles.
 * ScholarAIMS Modular Architecture
 */

return function(mysqli $conn): bool {
    // 1. Create staff_designations table
    $createTableSql = "
        CREATE TABLE IF NOT EXISTS `staff_designations` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `institution_id` int(11) NOT NULL,
            `name` varchar(150) NOT NULL,
            `normalized_name` varchar(150) NOT NULL,
            `recommended_role` varchar(100) DEFAULT NULL,
            `is_active` tinyint(1) NOT NULL DEFAULT 1,
            `source` enum('system','manual','imported') NOT NULL DEFAULT 'manual',
            `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
            `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_inst_norm_designation` (`institution_id`, `normalized_name`),
            KEY `idx_inst_designation_active` (`institution_id`, `is_active`),
            KEY `idx_inst_recommended_role` (`institution_id`, `recommended_role`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
    ";

    if (!$conn->query($createTableSql)) {
        error_log("Migration m082 Error creating staff_designations table: " . $conn->error);
        return false;
    }

    // Heuristics to infer recommended role from designation title
    $inferRole = function(string $name): ?string {
        $n = strtolower(trim($name));
        if (preg_match('/\b(head of department|hod|associate h\s*o\s*d)\b/i', $n)) return 'hod';
        if (preg_match('/\b(principal|vice principal)\b/i', $n)) return 'principal';
        if (preg_match('/\b(admin|administrator|director admin)\b/i', $n)) return 'admin';
        if (preg_match('/\b(coordinator|academic coordinator|exam coordinator|vigilance coordinator)\b/i', $n)) return 'coordinator';
        if (preg_match('/\b(accountant|accounts|cashier|auditor|finance)\b/i', $n)) return 'accountant';
        if (preg_match('/\b(data entry operator|operator)\b/i', $n)) return 'operator';
        if (preg_match('/\b(instructor|lecturer|professor|teacher)\b/i', $n)) return 'teacher';
        if (preg_match('/\b(driver|electrician|gardener|gardner|sweeper|naib qasid|lab assistant|lab attendant|shop assistant|clerk|front desk|store keeper|night watchman|liaison|care taker|peon|gate supervisor|superintendent|staff)\b/i', $n)) return 'staff';
        return 'staff';
    };

    $cleanName = function(string $name): string {
        return trim(preg_replace('/\s+/', ' ', $name));
    };

    $normKey = function(string $name) use ($cleanName): string {
        return strtolower($cleanName($name));
    };

    // System baseline designations
    $systemDefaults = [
        'Administrator'        => 'admin',
        'Principal'            => 'principal',
        'Teacher / Lecturer'   => 'teacher',
        'Office Staff'         => 'staff',
        'Head of Department'   => 'hod',
        'Program Coordinator'  => 'coordinator',
        'Accountant'           => 'accountant',
        'Data Entry Operator'  => 'operator'
    ];

    // Fetch all institutions
    $instRes = $conn->query("SELECT id FROM institutions");
    if (!$instRes) {
        return true;
    }

    $institutions = [];
    while ($row = $instRes->fetch_assoc()) {
        $institutions[] = (int)$row['id'];
    }

    $insertStmt = $conn->prepare("
        INSERT INTO staff_designations (institution_id, name, normalized_name, recommended_role, is_active, source)
        VALUES (?, ?, ?, ?, 1, ?)
        ON DUPLICATE KEY UPDATE 
            recommended_role = COALESCE(staff_designations.recommended_role, VALUES(recommended_role))
    ");

    if (!$insertStmt) {
        error_log("Migration m082 Error preparing insertStmt: " . $conn->error);
        return false;
    }

    foreach ($institutions as $instId) {
        // A. Seed standard system designations
        foreach ($systemDefaults as $name => $role) {
            $cleaned = $cleanName($name);
            $normalized = $normKey($name);
            $source = 'system';
            $insertStmt->bind_param("issss", $instId, $cleaned, $normalized, $role, $source);
            $insertStmt->execute();
        }

        // B. Seed from roles table default_designation
        $rolesStmt = $conn->prepare("SELECT role_slug, default_designation FROM roles WHERE institution_id = ? AND default_designation IS NOT NULL AND TRIM(default_designation) != ''");
        if ($rolesStmt) {
            $rolesStmt->bind_param("i", $instId);
            $rolesStmt->execute();
            $rolesRes = $rolesStmt->get_result();
            while ($rRow = $rolesRes->fetch_assoc()) {
                $rawDesig = (string)$rRow['default_designation'];
                $cleaned = $cleanName($rawDesig);
                $normalized = $normKey($rawDesig);
                $roleSlug = strtolower(trim((string)$rRow['role_slug']));
                $source = 'system';
                $insertStmt->bind_param("issss", $instId, $cleaned, $normalized, $roleSlug, $source);
                $insertStmt->execute();
            }
            $rolesStmt->close();
        }

        // C. Backfill from users.designation
        $uStmt = $conn->prepare("SELECT DISTINCT designation FROM users WHERE institution_id = ? AND designation IS NOT NULL AND TRIM(designation) != ''");
        if ($uStmt) {
            $uStmt->bind_param("i", $instId);
            $uStmt->execute();
            $uRes = $uStmt->get_result();
            while ($uRow = $uRes->fetch_assoc()) {
                $raw = (string)$uRow['designation'];
                $cleaned = $cleanName($raw);
                $normalized = $normKey($raw);
                $recRole = $inferRole($cleaned);
                $source = 'imported';
                $insertStmt->bind_param("issss", $instId, $cleaned, $normalized, $recRole, $source);
                $insertStmt->execute();
            }
            $uStmt->close();
        }

        // D. Normalize existing users.designation case & whitespace to canonical master name
        $masterStmt = $conn->prepare("SELECT name, normalized_name FROM staff_designations WHERE institution_id = ?");
        if ($masterStmt) {
            $masterStmt->bind_param("i", $instId);
            $masterStmt->execute();
            $mRes = $masterStmt->get_result();
            $normToCanonical = [];
            while ($mRow = $mRes->fetch_assoc()) {
                $normToCanonical[$mRow['normalized_name']] = $mRow['name'];
            }
            $masterStmt->close();

            $userQuery = $conn->prepare("SELECT id, designation FROM users WHERE institution_id = ? AND designation IS NOT NULL AND TRIM(designation) != ''");
            if ($userQuery) {
                $userQuery->bind_param("i", $instId);
                $userQuery->execute();
                $uRes = $userQuery->get_result();
                $updUser = $conn->prepare("UPDATE users SET designation = ? WHERE id = ?");
                if ($updUser) {
                    while ($uRow = $uRes->fetch_assoc()) {
                        $raw = (string)$uRow['designation'];
                        $norm = $normKey($raw);
                        $canonical = $normToCanonical[$norm] ?? $cleanName($raw);
                        if ($canonical !== $raw) {
                            $uId = (int)$uRow['id'];
                            $updUser->bind_param("si", $canonical, $uId);
                            $updUser->execute();
                        }
                    }
                    $updUser->close();
                }
                $userQuery->close();
            }
        }
    }

    $insertStmt->close();
    return true;
};
