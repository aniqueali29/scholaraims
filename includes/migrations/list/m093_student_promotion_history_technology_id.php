<?php
/**
 * Migration: m093_student_promotion_history_technology_id
 * Adds technology_id column to student_promotion_history for persistent program-scoped auditing.
 * ScholarAIMS Modular Architecture
 */

return function(mysqli $conn): bool {
    $colRes = $conn->query("SHOW COLUMNS FROM student_promotion_history LIKE 'technology_id'");
    if (!$colRes) {
        return false;
    }
    if ($colRes->num_rows === 0) {
        if (!$conn->query("ALTER TABLE student_promotion_history ADD COLUMN technology_id INT(11) DEFAULT NULL AFTER session_id")) {
            return false;
        }
    }

    $idxRes = $conn->query("SHOW INDEX FROM student_promotion_history WHERE Key_name = 'idx_sph_inst_tech'");
    if (!$idxRes) {
        return false;
    }
    if ($idxRes->num_rows === 0 && !$conn->query("ALTER TABLE student_promotion_history ADD INDEX idx_sph_inst_tech (institution_id, technology_id)")) {
        return false;
    }

    // Backfill technology_id for existing records from students table. Run even when the column already existed.
    if (!$conn->query("
        UPDATE student_promotion_history h
        JOIN students s ON h.student_id = s.id AND h.institution_id = s.institution_id
        SET h.technology_id = s.technology_id
        WHERE h.technology_id IS NULL AND s.technology_id IS NOT NULL
    ")) {
        return false;
    }

    return true;
};
