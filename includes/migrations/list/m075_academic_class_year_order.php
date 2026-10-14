<?php
/**
 * Migration 075: Add generic academic level metadata to class setup.
 */
return function(mysqli $conn): bool {
    $queries = [
        "ALTER TABLE `academic_classes` ADD COLUMN IF NOT EXISTS `academic_year_no` TINYINT UNSIGNED NULL AFTER `class_name`",
        "ALTER TABLE `academic_classes` ADD COLUMN IF NOT EXISTS `sequence_no` SMALLINT UNSIGNED NULL AFTER `academic_year_no`",
    ];

    foreach ($queries as $sql) {
        if (!$conn->query($sql)) {
            throw new Exception('Failed to update academic class level metadata: ' . $conn->error);
        }
    }

    $idx = $conn->query("SHOW INDEX FROM `academic_classes` WHERE Key_name = 'idx_academic_classes_inst_year'");
    if ($idx && $idx->num_rows === 0) {
        if (!$conn->query("ALTER TABLE `academic_classes` ADD KEY `idx_academic_classes_inst_year` (`institution_id`, `is_active`, `academic_year_no`, `sequence_no`, `class_name`)")) {
            throw new Exception('Failed to add academic class year index: ' . $conn->error);
        }
    }

    return true;
};
