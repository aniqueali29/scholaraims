<?php
/**
 * Migration 076: Store the academic year resolved at fee assignment time.
 */
return function(mysqli $conn): bool {
    $queries = [
        "ALTER TABLE `student_fee_plan_assignments` ADD COLUMN IF NOT EXISTS `academic_year_no` TINYINT UNSIGNED NULL AFTER `installment_count`",
    ];

    foreach ($queries as $sql) {
        if (!$conn->query($sql)) {
            throw new Exception('Failed to update student fee assignment year metadata: ' . $conn->error);
        }
    }

    $idx = $conn->query("SHOW INDEX FROM `student_fee_plan_assignments` WHERE Key_name = 'idx_sfpa_inst_year'");
    if ($idx && $idx->num_rows === 0) {
        if (!$conn->query("ALTER TABLE `student_fee_plan_assignments` ADD KEY `idx_sfpa_inst_year` (`institution_id`, `academic_year_no`, `status`)")) {
            throw new Exception('Failed to add student fee assignment year index: ' . $conn->error);
        }
    }

    return true;
};
