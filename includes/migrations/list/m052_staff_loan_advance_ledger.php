<?php
/**
 * Migration: Staff Loan & Advance Ledger
 */
return function(mysqli $conn): bool {
    $queries = [
        "CREATE TABLE IF NOT EXISTS `staff_loan_accounts` (
            `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
            `institution_id` INT(10) UNSIGNED NOT NULL,
            `staff_id` INT(10) UNSIGNED NOT NULL,
            `loan_type` ENUM('loan','advance') NOT NULL DEFAULT 'loan',
            `reference_no` VARCHAR(40) NOT NULL,
            `principal_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `monthly_installment` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `recovered_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `balance_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `issued_date` DATE NOT NULL,
            `status` ENUM('active','paused','settled','cancelled') NOT NULL DEFAULT 'active',
            `notes` VARCHAR(255) DEFAULT NULL,
            `created_by` INT(10) UNSIGNED DEFAULT NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_staff_loan_reference` (`institution_id`,`reference_no`),
            KEY `idx_staff_loan_staff_status` (`institution_id`,`staff_id`,`status`),
            KEY `idx_staff_loan_institution` (`institution_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `staff_loan_recoveries` (
            `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
            `institution_id` INT(10) UNSIGNED NOT NULL,
            `loan_account_id` INT(10) UNSIGNED NOT NULL,
            `staff_id` INT(10) UNSIGNED NOT NULL,
            `payroll_run_id` INT(10) UNSIGNED DEFAULT NULL,
            `recovery_date` DATE NOT NULL,
            `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `recovery_type` ENUM('payroll','manual','adjustment') NOT NULL DEFAULT 'manual',
            `notes` VARCHAR(255) DEFAULT NULL,
            `created_by` INT(10) UNSIGNED DEFAULT NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_staff_recovery_loan` (`institution_id`,`loan_account_id`),
            KEY `idx_staff_recovery_staff` (`institution_id`,`staff_id`),
            KEY `idx_staff_recovery_run` (`institution_id`,`payroll_run_id`),
            CONSTRAINT `fk_staff_loan_recoveries_account` FOREIGN KEY (`loan_account_id`) REFERENCES `staff_loan_accounts` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];

    foreach ($queries as $sql) {
        if (!$conn->query($sql)) {
            return false;
        }
    }

    return true;
};
