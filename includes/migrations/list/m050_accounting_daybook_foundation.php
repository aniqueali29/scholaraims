<?php
/**
 * Add configurable accounting/daybook foundation tables.
 */
return function(mysqli $conn): bool {
    $queries = [
        "CREATE TABLE IF NOT EXISTS `accounting_accounts` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `institution_id` INT UNSIGNED NOT NULL,
            `account_code` VARCHAR(40) NOT NULL,
            `account_name` VARCHAR(120) NOT NULL,
            `account_type` ENUM('asset','liability','equity','income','expense') NOT NULL,
            `normal_balance` ENUM('debit','credit') NOT NULL DEFAULT 'debit',
            `opening_balance` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            `is_cash_account` TINYINT(1) NOT NULL DEFAULT 0,
            `is_bank_account` TINYINT(1) NOT NULL DEFAULT 0,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_accounting_account_code` (`institution_id`, `account_code`),
            KEY `idx_accounting_accounts_inst_type` (`institution_id`, `account_type`, `is_active`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `accounting_voucher_types` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `institution_id` INT UNSIGNED NOT NULL,
            `type_code` VARCHAR(10) NOT NULL,
            `label` VARCHAR(80) NOT NULL,
            `prefix` VARCHAR(20) NOT NULL,
            `affects_cashbook` TINYINT(1) NOT NULL DEFAULT 0,
            `affects_bankbook` TINYINT(1) NOT NULL DEFAULT 0,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_accounting_voucher_type` (`institution_id`, `type_code`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `accounting_voucher_sequences` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `institution_id` INT UNSIGNED NOT NULL,
            `type_code` VARCHAR(10) NOT NULL,
            `fiscal_year` VARCHAR(20) NOT NULL,
            `next_seq` INT UNSIGNED NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_accounting_voucher_sequence` (`institution_id`, `type_code`, `fiscal_year`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `accounting_vouchers` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `institution_id` INT UNSIGNED NOT NULL,
            `voucher_type_id` INT UNSIGNED NOT NULL,
            `voucher_no` VARCHAR(60) NOT NULL,
            `voucher_date` DATE NOT NULL,
            `fiscal_year` VARCHAR(20) NOT NULL,
            `description` TEXT NULL,
            `source_module` VARCHAR(40) NULL,
            `source_id` INT UNSIGNED NULL,
            `status` ENUM('draft','posted','void') NOT NULL DEFAULT 'posted',
            `created_by` INT UNSIGNED NULL,
            `posted_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_accounting_voucher_no` (`institution_id`, `voucher_no`),
            KEY `idx_accounting_vouchers_daybook` (`institution_id`, `voucher_date`, `status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `accounting_ledger_entries` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `institution_id` INT UNSIGNED NOT NULL,
            `voucher_id` INT UNSIGNED NOT NULL,
            `account_id` INT UNSIGNED NOT NULL,
            `entry_date` DATE NOT NULL,
            `description` VARCHAR(255) NULL,
            `debit` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            `credit` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_accounting_entries_voucher` (`institution_id`, `voucher_id`),
            KEY `idx_accounting_entries_account_date` (`institution_id`, `account_id`, `entry_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];

    foreach ($queries as $sql) {
        if (!$conn->query($sql)) {
            throw new Exception('Failed to update accounting/daybook foundation: ' . $conn->error);
        }
    }

    return true;
};
