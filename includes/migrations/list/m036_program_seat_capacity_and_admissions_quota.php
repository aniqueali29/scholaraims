<?php
/**
 * Migration m036: Program / Technology Seat Capacity & Admissions Quota Tracking
 * ScholarAIMS Modular Architecture
 */

return function(mysqli $conn): bool {
    // 1. Column existence check
    $columns = [];
    $colRes = $conn->query("SHOW COLUMNS FROM technologies");
    if (!$colRes) {
        return false;
    }
    while ($row = $colRes->fetch_assoc()) {
        $columns[$row['Field']] = true;
    }

    if (!isset($columns['seat_capacity'])) {
        $afterClause = isset($columns['description']) ? " AFTER description" : "";
        $sql = "ALTER TABLE technologies ADD COLUMN seat_capacity INT UNSIGNED NOT NULL DEFAULT 0{$afterClause}";
        if (!$conn->query($sql)) {
            return false;
        }
    }

    // 2. Index existence check for technologies
    $indexes = [];
    $idxRes = $conn->query("SHOW INDEX FROM technologies");
    if (!$idxRes) {
        return false;
    }
    while ($row = $idxRes->fetch_assoc()) {
        $indexes[$row['Key_name']] = true;
    }

    if (!isset($indexes['idx_technology_dept'])) {
        if (!$conn->query("ALTER TABLE technologies ADD KEY idx_technology_dept (dept_id)")) {
            return false;
        }
    }

    // 3. Add technology_id to reg_submissions for deterministic program seat reservation
    $subCols = [];
    $subColRes = $conn->query("SHOW COLUMNS FROM reg_submissions");
    if (!$subColRes) {
        return false;
    }
    while ($row = $subColRes->fetch_assoc()) {
        $subCols[$row['Field']] = true;
    }

    if (!isset($subCols['technology_id'])) {
        $afterSubCol = isset($subCols['assigned_at']) ? " AFTER assigned_at" : "";
        if (!$conn->query("ALTER TABLE reg_submissions ADD COLUMN technology_id INT NULL{$afterSubCol}")) {
            return false;
        }
    }

    $subIdxs = [];
    $subIdxRes = $conn->query("SHOW INDEX FROM reg_submissions");
    if (!$subIdxRes) {
        return false;
    }
    while ($row = $subIdxRes->fetch_assoc()) {
        $subIdxs[$row['Key_name']] = true;
    }

    if (!isset($subIdxs['idx_reg_submission_tech'])) {
        if (!$conn->query("ALTER TABLE reg_submissions ADD KEY idx_reg_submission_tech (session_id, technology_id, status)")) {
            return false;
        }
    }

    // Foreign key constraint check
    $chkFk = $conn->query("
        SELECT CONSTRAINT_NAME
        FROM information_schema.TABLE_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE()
          AND TABLE_NAME = 'reg_submissions'
          AND CONSTRAINT_NAME = 'fk_reg_submission_tech'
    ");
    if ($chkFk === false) {
        return false;
    }
    $fkExists = ($chkFk->num_rows > 0);
    $chkFk->close();

    if (!$fkExists) {
        // Sanitize any invalid references before creating constraint
        $conn->query("
            UPDATE reg_submissions r
            LEFT JOIN technologies t ON r.technology_id = t.id
            SET r.technology_id = NULL
            WHERE r.technology_id IS NOT NULL AND t.id IS NULL
        ");

        if (!$conn->query("
            ALTER TABLE reg_submissions
            ADD CONSTRAINT fk_reg_submission_tech
            FOREIGN KEY (technology_id) REFERENCES technologies (id)
            ON DELETE SET NULL
        ")) {
            return false;
        }
    }

    // Backfill technology_id from enrolled students (strictly tenant-validated)
    $conn->query("
        UPDATE reg_submissions r
        JOIN students s ON r.student_id = s.id
        JOIN academic_sessions sess ON r.session_id = sess.id
        JOIN technologies t ON s.technology_id = t.id
        JOIN departments d ON t.dept_id = d.id AND d.institution_id = sess.institution_id
        SET r.technology_id = s.technology_id
        WHERE r.technology_id IS NULL AND s.technology_id IS NOT NULL
    ");

    return true;
};
