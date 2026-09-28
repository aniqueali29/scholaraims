<?php
/**
 * Migration: m102_previous_academic_record_status
 * Adds persistent tracking for student previous academic record status (complete vs pending).
 */

return function(mysqli $conn): bool {
    // 1. Add previous_academic_record_status column if missing
    $colCheck = $conn->query("SHOW COLUMNS FROM `students` LIKE 'previous_academic_record_status'");
    if (!$colCheck) {
        throw new RuntimeException("m102 failed checking students.previous_academic_record_status: " . $conn->error);
    }
    if ($colCheck && $colCheck->num_rows === 0) {
        $sql = "ALTER TABLE `students` ADD COLUMN `previous_academic_record_status` ENUM('complete','pending') NOT NULL DEFAULT 'pending' AFTER `ssc_grade`";
        if (!$conn->query($sql)) {
            throw new RuntimeException("m102 failed adding students.previous_academic_record_status: " . $conn->error);
        }
    }

    // 2. Add tenant-scoped index on institution_id and previous_academic_record_status if missing
    $idxCheck = $conn->query("SHOW INDEX FROM `students` WHERE Key_name = 'idx_students_inst_prev_acad'");
    if (!$idxCheck) {
        throw new RuntimeException("m102 failed checking idx_students_inst_prev_acad: " . $conn->error);
    }
    if ($idxCheck && $idxCheck->num_rows === 0) {
        $idxSql = "ALTER TABLE `students` ADD INDEX `idx_students_inst_prev_acad` (`institution_id`, `previous_academic_record_status`)";
        if (!$conn->query($idxSql)) {
            throw new RuntimeException("m102 failed adding idx_students_inst_prev_acad: " . $conn->error);
        }
    }

    $completeBackfillSql = "
        UPDATE `students`
        SET `previous_academic_record_status` = 'complete'
        WHERE NULLIF(TRIM(COALESCE(`ssc_exam_passed`, '')), '') IS NOT NULL
          AND NULLIF(TRIM(COALESCE(`ssc_board`, '')), '') IS NOT NULL
          AND NULLIF(TRIM(COALESCE(`ssc_roll_no`, '')), '') IS NOT NULL
          AND NULLIF(TRIM(COALESCE(`ssc_passing_year`, '')), '') IS NOT NULL
          AND NULLIF(TRIM(COALESCE(`ssc_marks_obtained`, '')), '') IS NOT NULL
          AND NULLIF(TRIM(COALESCE(`ssc_total_marks`, '')), '') IS NOT NULL
    ";
    if (!$conn->query($completeBackfillSql)) {
        throw new RuntimeException("m102 failed backfilling complete previous academic records: " . $conn->error);
    }

    $pendingBackfillSql = "
        UPDATE `students`
        SET `previous_academic_record_status` = 'pending'
        WHERE `previous_academic_record_status` = 'complete'
          AND NULLIF(TRIM(COALESCE(`ssc_exam_passed`, '')), '') IS NULL
          AND NULLIF(TRIM(COALESCE(`ssc_board`, '')), '') IS NULL
          AND NULLIF(TRIM(COALESCE(`ssc_roll_no`, '')), '') IS NULL
          AND NULLIF(TRIM(COALESCE(`ssc_passing_year`, '')), '') IS NULL
          AND NULLIF(TRIM(COALESCE(`ssc_marks_obtained`, '')), '') IS NULL
          AND NULLIF(TRIM(COALESCE(`ssc_total_marks`, '')), '') IS NULL
    ";
    if (!$conn->query($pendingBackfillSql)) {
        throw new RuntimeException("m102 failed backfilling blank previous academic records: " . $conn->error);
    }

    return true;
};
