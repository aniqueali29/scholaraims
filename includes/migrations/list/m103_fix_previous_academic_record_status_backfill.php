<?php
/**
 * Migration: m103_fix_previous_academic_record_status_backfill
 * Corrects earlier previous-academic status defaults and blank-record backfill.
 */

return function(mysqli $conn): bool {
    $colCheck = $conn->query("SHOW COLUMNS FROM `students` LIKE 'previous_academic_record_status'");
    if (!$colCheck) {
        throw new RuntimeException("m103 failed checking students.previous_academic_record_status: " . $conn->error);
    }
    if ($colCheck->num_rows === 0) {
        throw new RuntimeException("m103 requires students.previous_academic_record_status. Run m102 first.");
    }

    $alterSql = "ALTER TABLE `students` MODIFY COLUMN `previous_academic_record_status` ENUM('complete','pending') NOT NULL DEFAULT 'pending'";
    if (!$conn->query($alterSql)) {
        throw new RuntimeException("m103 failed updating previous academic status default: " . $conn->error);
    }

    $backfillSql = "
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
    if (!$conn->query($backfillSql)) {
        throw new RuntimeException("m103 failed backfilling blank previous academic records: " . $conn->error);
    }

    return true;
};
