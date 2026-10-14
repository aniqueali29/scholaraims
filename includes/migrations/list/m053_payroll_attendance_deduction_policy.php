<?php
/**
 * Migration: Excess Leave & Late Joining Payroll Deduction Policy & Monthly Adjustments
 */
return function(mysqli $conn): bool {
    $queries = [
        "ALTER TABLE `payroll_settings` ADD COLUMN IF NOT EXISTS `enable_excess_leave_deduction` TINYINT(1) NOT NULL DEFAULT 1 AFTER `default_bank_name`",
        "ALTER TABLE `payroll_settings` ADD COLUMN IF NOT EXISTS `enable_late_joining_deduction` TINYINT(1) NOT NULL DEFAULT 1 AFTER `enable_excess_leave_deduction`",
        "ALTER TABLE `payroll_settings` ADD COLUMN IF NOT EXISTS `salary_day_divisor` INT(10) UNSIGNED NOT NULL DEFAULT 30 AFTER `enable_late_joining_deduction`",
        "ALTER TABLE `payroll_settings` ADD COLUMN IF NOT EXISTS `paid_leave_allowance_per_month` DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER `salary_day_divisor`",
        "ALTER TABLE `payroll_settings` ADD COLUMN IF NOT EXISTS `deduction_basis` ENUM('gross_salary','basic_salary') NOT NULL DEFAULT 'gross_salary' AFTER `paid_leave_allowance_per_month`",
        "ALTER TABLE `payroll_settings` ADD COLUMN IF NOT EXISTS `allow_manual_override` TINYINT(1) NOT NULL DEFAULT 1 AFTER `deduction_basis`",

        "CREATE TABLE IF NOT EXISTS `staff_payroll_month_adjustments` (
            `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
            `institution_id` INT(10) UNSIGNED NOT NULL,
            `staff_id` INT(10) UNSIGNED NOT NULL,
            `payroll_month` VARCHAR(20) NOT NULL,
            `payroll_year` INT(11) NOT NULL,
            `excess_leave_days` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            `manual_excess_leave_deduction` DECIMAL(10,2) DEFAULT NULL,
            `notes` VARCHAR(255) DEFAULT NULL,
            `created_by` INT(10) UNSIGNED DEFAULT NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_staff_month_adj` (`institution_id`,`staff_id`,`payroll_month`,`payroll_year`),
            KEY `idx_inst_month_year` (`institution_id`,`payroll_month`,`payroll_year`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];

    foreach ($queries as $sql) {
        if (!$conn->query($sql)) {
            return false;
        }
    }

    return true;
};
