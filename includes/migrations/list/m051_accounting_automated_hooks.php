<?php
/**
 * Add accounting account mappings table and voucher source lookup index for automated hooks.
 */
return function(mysqli $conn): bool {
    $tableSql = "CREATE TABLE IF NOT EXISTS `accounting_account_mappings` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `institution_id` INT UNSIGNED NOT NULL,
        `mapping_key` VARCHAR(50) NOT NULL,
        `account_id` INT UNSIGNED NOT NULL,
        `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_inst_mapping_key` (`institution_id`, `mapping_key`),
        KEY `idx_accounting_mappings_account` (`institution_id`, `account_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($tableSql)) {
        throw new Exception('Failed to create accounting_account_mappings: ' . $conn->error);
    }

    // Drop legacy non-unique source index if present
    $oldIndexCheck = $conn->query("SHOW INDEX FROM `accounting_vouchers` WHERE Key_name = 'idx_accounting_vouchers_source'");
    if ($oldIndexCheck && $oldIndexCheck->num_rows > 0) {
        $conn->query("ALTER TABLE `accounting_vouchers` DROP INDEX `idx_accounting_vouchers_source`");
    }

    // Add unique source index to accounting_vouchers if missing
    $indexCheck = $conn->query("SHOW INDEX FROM `accounting_vouchers` WHERE Key_name = 'uniq_accounting_vouchers_source'");
    if ($indexCheck && $indexCheck->num_rows === 0) {
        $indexSql = "ALTER TABLE `accounting_vouchers` ADD UNIQUE KEY `uniq_accounting_vouchers_source` (`institution_id`, `source_module`, `source_id`)";
        if (!$conn->query($indexSql)) {
            throw new Exception('Failed to add unique index on accounting_vouchers: ' . $conn->error);
        }
    }

    return true;
};
