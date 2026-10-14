<?php
/**
 * Migration: SESSI Statutory Workflow & Policy Table
 */
return function(mysqli $conn): bool {
    $queries = [
        "ALTER TABLE `payroll_settings` ADD COLUMN IF NOT EXISTS `enable_sessi` TINYINT(1) NOT NULL DEFAULT 1 AFTER `enable_income_tax_withholding`",
        "ALTER TABLE `staff_payroll_items` ADD COLUMN IF NOT EXISTS `sessi_employer` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `sessi_amount`",
        "ALTER TABLE `staff_payroll_runs` ADD COLUMN IF NOT EXISTS `total_sessi_employee` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `total_eobi_employer`",
        "ALTER TABLE `staff_payroll_runs` ADD COLUMN IF NOT EXISTS `total_sessi_employer` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `total_sessi_employee`",

        "CREATE TABLE IF NOT EXISTS `payroll_sessi_policies` (
            `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
            `institution_id` INT(10) UNSIGNED NOT NULL,
            `policy_name` VARCHAR(100) NOT NULL,
            `contribution_basis` ENUM('fixed','gross_salary','basic_salary') NOT NULL DEFAULT 'fixed',
            `employee_rate_percent` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            `employer_rate_percent` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            `employee_fixed_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `employer_fixed_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `wage_ceiling` DECIMAL(10,2) DEFAULT NULL,
            `effective_from` DATE NOT NULL DEFAULT '1970-01-01',
            `effective_to` DATE DEFAULT NULL,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_inst_sessi` (`institution_id`, `is_active`, `effective_from`, `effective_to`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];

    foreach ($queries as $sql) {
        if (!$conn->query($sql)) {
            return false;
        }
    }

    return true;
};
