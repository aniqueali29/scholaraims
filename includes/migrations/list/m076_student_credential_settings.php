<?php
/**
 * Migration 076: Student Credential & Security Settings
 * Modular Student Credentials, Password Structure, and Roll-Number Authentication Policy.
 * ScholarAIMS Modular Architecture.
 */

return function(mysqli $conn): bool {
    // 1. Table: student_credential_settings
    $sqlTable = "CREATE TABLE IF NOT EXISTS `student_credential_settings` (
        `institution_id` INT UNSIGNED NOT NULL,
        `password_pattern` ENUM('prefix_roll', 'roll_number', 'dob', 'fixed', 'random_memorable', 'random_hex') NOT NULL DEFAULT 'prefix_roll',
        `password_prefix` VARCHAR(30) NOT NULL DEFAULT 'Std@',
        `fixed_password` VARCHAR(100) NOT NULL DEFAULT 'Scholar@123',
        `dob_format` VARCHAR(20) NOT NULL DEFAULT 'dmY',
        `roll_transform` ENUM('raw', 'clean', 'upper', 'lower') NOT NULL DEFAULT 'raw',
        `username_prefix` VARCHAR(20) NOT NULL DEFAULT 'std',
        `username_pattern` ENUM('prefix_year_roll', 'roll_only', 'custom') NOT NULL DEFAULT 'prefix_year_roll',
        `allow_roll_login` TINYINT(1) NOT NULL DEFAULT 1,
        `force_password_change` TINYINT(1) NOT NULL DEFAULT 1,
        `allow_portal_self_service` TINYINT(1) NOT NULL DEFAULT 1,
        `min_password_length` INT UNSIGNED NOT NULL DEFAULT 6,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`institution_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sqlTable)) {
        throw new Exception("m076: Failed to create student_credential_settings: " . $conn->error);
    }

    // 2. Ensure columns in users table for force password change tracking
    $colCheck1 = $conn->query("SHOW COLUMNS FROM `users` LIKE 'force_password_change'");
    if ($colCheck1 && $colCheck1->num_rows === 0) {
        if (!$conn->query("ALTER TABLE `users` ADD COLUMN `force_password_change` TINYINT(1) NOT NULL DEFAULT 0 AFTER `password`")) {
            throw new Exception("m076: Failed to add force_password_change to users: " . $conn->error);
        }
    }

    $colCheck2 = $conn->query("SHOW COLUMNS FROM `users` LIKE 'last_password_change'");
    if ($colCheck2 && $colCheck2->num_rows === 0) {
        if (!$conn->query("ALTER TABLE `users` ADD COLUMN `last_password_change` TIMESTAMP NULL DEFAULT NULL AFTER `force_password_change`")) {
            throw new Exception("m076: Failed to add last_password_change to users: " . $conn->error);
        }
    }

    return true;
};
