<?php
/**
 * Migration 061: Store configured class/section pairs for student enrollment dropdowns.
 */
return function(mysqli $conn): bool {
    $sql = "CREATE TABLE IF NOT EXISTS `academic_class_sections` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `institution_id` INT UNSIGNED NOT NULL,
        `class_name` VARCHAR(50) NOT NULL,
        `section` VARCHAR(10) NOT NULL,
        `is_active` TINYINT(1) NOT NULL DEFAULT 1,
        `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_academic_class_section` (`institution_id`, `class_name`, `section`),
        KEY `idx_academic_class_sections_inst_active` (`institution_id`, `is_active`, `class_name`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

    if (!$conn->query($sql)) {
        throw new Exception('Failed to create academic_class_sections table: ' . $conn->error);
    }

    return true;
};
