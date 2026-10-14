<?php
/**
 * Migration m089: Student location master data.
 */
return function(mysqli $conn): bool {
    $sql = "
        CREATE TABLE IF NOT EXISTS `student_location_options` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `institution_id` INT NOT NULL,
            `province` VARCHAR(100) NOT NULL,
            `district` VARCHAR(100) NOT NULL,
            `area` VARCHAR(150) NOT NULL,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_student_location_option` (`institution_id`, `province`, `district`, `area`),
            KEY `idx_student_location_institution_active` (`institution_id`, `is_active`),
            CONSTRAINT `fk_student_location_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ";

    if (!$conn->query($sql)) {
        throw new RuntimeException('m089 failed creating student_location_options: ' . $conn->error);
    }

    return true;
};
