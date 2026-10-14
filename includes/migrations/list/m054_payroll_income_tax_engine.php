<?php
/**
 * Migration: Income Tax Withholding Engine & Slabs Table
 */
return function(mysqli $conn): bool {
    $queries = [
        "ALTER TABLE `payroll_settings` ADD COLUMN IF NOT EXISTS `enable_income_tax_withholding` TINYINT(1) NOT NULL DEFAULT 1 AFTER `allow_manual_override`",
        "ALTER TABLE `payroll_settings` ADD COLUMN IF NOT EXISTS `tax_calculation_basis` ENUM('taxable_gross','basic_salary') NOT NULL DEFAULT 'taxable_gross' AFTER `enable_income_tax_withholding`",
        "ALTER TABLE `payroll_settings` ADD COLUMN IF NOT EXISTS `annualization_mode` ENUM('monthly_x12') NOT NULL DEFAULT 'monthly_x12' AFTER `tax_calculation_basis`",
        "ALTER TABLE `payroll_settings` ADD COLUMN IF NOT EXISTS `allow_tax_manual_override` TINYINT(1) NOT NULL DEFAULT 1 AFTER `annualization_mode`",
        "ALTER TABLE `payroll_settings` ADD COLUMN IF NOT EXISTS `tax_effective_from` DATE NOT NULL DEFAULT '1970-01-01' AFTER `allow_tax_manual_override`",
        "ALTER TABLE `payroll_settings` ADD COLUMN IF NOT EXISTS `tax_effective_to` DATE DEFAULT NULL AFTER `tax_effective_from`",

        "CREATE TABLE IF NOT EXISTS `payroll_tax_slabs` (
            `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
            `institution_id` INT(10) UNSIGNED NOT NULL,
            `fiscal_year` VARCHAR(20) NOT NULL,
            `slab_name` VARCHAR(100) NOT NULL,
            `annual_income_from` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `annual_income_to` DECIMAL(12,2) DEFAULT NULL,
            `fixed_tax_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `rate_percent` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            `excess_over_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `effective_from` DATE NOT NULL DEFAULT '1970-01-01',
            `effective_to` DATE DEFAULT NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_inst_tax_slabs` (`institution_id`, `fiscal_year`, `is_active`),
            KEY `idx_inst_tax_range` (`institution_id`, `is_active`, `annual_income_from`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];

    foreach ($queries as $sql) {
        if (!$conn->query($sql)) {
            return false;
        }
    }

    return true;
};
