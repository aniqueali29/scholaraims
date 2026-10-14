<?php
/**
 * Migration: m042_payroll_institution_settings
 * Adds institution-level payroll allocation and bank defaults.
 */

return function(mysqli $conn): bool {
    $sql = "CREATE TABLE IF NOT EXISTS `payroll_settings` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `institution_id` INT UNSIGNED NOT NULL,
        `basic_rate_percent` DECIMAL(5,2) NOT NULL DEFAULT 63.00,
        `house_rate_percent` DECIMAL(5,2) NOT NULL DEFAULT 17.00,
        `medical_rate_percent` DECIMAL(5,2) NOT NULL DEFAULT 10.00,
        `conveyance_rate_percent` DECIMAL(5,2) NOT NULL DEFAULT 5.00,
        `default_bank_name` VARCHAR(100) NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY `uk_inst_payroll_settings` (`institution_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    return (bool)$conn->query($sql);
};
