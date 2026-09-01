<?php

return function($conn) {
    $columns = [];
    $result = $conn->query("SHOW COLUMNS FROM subjects");
    while ($result && $row = $result->fetch_assoc()) {
        $columns[$row['Field']] = true;
    }

    if (!isset($columns['code'])) {
        if (!$conn->query("ALTER TABLE subjects ADD code VARCHAR(20) NULL AFTER section")) {
            return false;
        }
    }

    // 1. Normalize only empty strings and whitespace-only strings to SQL NULL (do not touch literal valid codes like 'NULL')
    if (!$conn->query("UPDATE subjects SET code = NULL WHERE code IS NOT NULL AND TRIM(code) = ''")) {
        return false;
    }

    // 2. Trim whitespace on non-empty codes
    if (!$conn->query("UPDATE subjects SET code = TRIM(code) WHERE code IS NOT NULL")) {
        return false;
    }

    // 3. Detect and safely disambiguate pre-existing duplicate codes per tenant without losing data
    $dupQuery = "SELECT institution_id, code, COUNT(*) as cnt
                 FROM subjects
                 WHERE code IS NOT NULL
                 GROUP BY institution_id, code
                 HAVING cnt > 1";
    $dupRes = $conn->query($dupQuery);
    if ($dupRes === false) {
        return false;
    }

    while ($dupRow = $dupRes->fetch_assoc()) {
        $instId = (int)$dupRow['institution_id'];
        $code = (string)$dupRow['code'];

        $stmt = $conn->prepare("SELECT id FROM subjects WHERE institution_id = ? AND code = ? ORDER BY id ASC");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param("is", $instId, $code);
        if (!$stmt->execute()) {
            $stmt->close();
            return false;
        }
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        // Keep the lowest ID with the original code; disambiguate subsequent duplicates
        for ($i = 1; $i < count($rows); $i++) {
            $subId = (int)$rows[$i]['id'];
            $disambiguatedCode = null;

            // Generate a guaranteed-unique disambiguated code within this tenant
            for ($attempt = 0; $attempt < 100; $attempt++) {
                $suffix = ($attempt === 0) ? '-' . $subId : '-' . $subId . '-' . $attempt;
                $maxBaseLen = 20 - strlen($suffix);
                $baseCode = ($maxBaseLen > 0) ? substr($code, 0, $maxBaseLen) : 'S';
                $candidate = $baseCode . $suffix;

                $chkStmt = $conn->prepare("SELECT id FROM subjects WHERE institution_id = ? AND code = ? AND id != ?");
                if (!$chkStmt) {
                    return false;
                }
                $chkStmt->bind_param("isi", $instId, $candidate, $subId);
                if (!$chkStmt->execute()) {
                    $chkStmt->close();
                    return false;
                }
                $collides = ($chkStmt->get_result()->num_rows > 0);
                $chkStmt->close();

                if (!$collides) {
                    $disambiguatedCode = $candidate;
                    break;
                }
            }

            if ($disambiguatedCode === null) {
                // Fail closed with actionable migration error rather than silently removing or nullifying code
                error_log("[MIGRATION_ERROR] Failed to generate unique code for subject ID $subId (institution ID $instId)");
                return false;
            }

            $upStmt = $conn->prepare("UPDATE subjects SET code = ? WHERE id = ? AND institution_id = ?");
            if (!$upStmt) {
                return false;
            }
            $upStmt->bind_param("sii", $disambiguatedCode, $subId, $instId);
            $upOk = $upStmt->execute();
            $upStmt->close();
            if (!$upOk) {
                return false;
            }
        }
    }

    // 4. Ensure unique index unique_subject_code exists
    $indexes = [];
    $result = $conn->query("SHOW INDEX FROM subjects");
    while ($result && $row = $result->fetch_assoc()) {
        $indexes[$row['Key_name']] = true;
    }

    if (!isset($indexes['unique_subject_code'])) {
        if (!$conn->query("ALTER TABLE subjects ADD UNIQUE KEY unique_subject_code (institution_id, code)")) {
            return false;
        }
    }

    return true;
};
