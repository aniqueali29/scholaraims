<?php
/**
 * Migration 062: Store configured classes independently from their sections.
 */
return function(mysqli $conn): bool {
    $sql = "CREATE TABLE IF NOT EXISTS `academic_classes` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `institution_id` INT UNSIGNED NOT NULL,
        `class_name` VARCHAR(50) NOT NULL,
        `is_active` TINYINT(1) NOT NULL DEFAULT 1,
        `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_academic_class` (`institution_id`, `class_name`),
        KEY `idx_academic_classes_inst_active` (`institution_id`, `is_active`, `class_name`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

    if (!$conn->query($sql)) {
        throw new Exception('Failed to create academic_classes table: ' . $conn->error);
    }

    $backfill = "
        INSERT INTO academic_classes (institution_id, class_name, is_active)
        SELECT institution_id, class_name, 1
        FROM (
            SELECT institution_id, class_name FROM academic_class_sections WHERE class_name != '' AND class_name IS NOT NULL
            UNION
            SELECT institution_id, class_name FROM students WHERE class_name != '' AND class_name IS NOT NULL
            UNION
            SELECT institution_id, class_name FROM timetables WHERE class_name != '' AND class_name IS NOT NULL
        ) classes
        ON DUPLICATE KEY UPDATE updated_at = CURRENT_TIMESTAMP
    ";

    if (!$conn->query($backfill)) {
        throw new Exception('Failed to backfill academic_classes table: ' . $conn->error);
    }

    return true;
};

