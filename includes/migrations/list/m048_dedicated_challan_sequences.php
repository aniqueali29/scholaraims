<?php
/**
 * Add optional dedicated challan sequence counters.
 */
return function(mysqli $conn): bool {
    $queries = [
        "CREATE TABLE IF NOT EXISTS `fee_challan_sequences` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `institution_id` INT UNSIGNED NOT NULL,
            `scope_key` VARCHAR(80) NOT NULL,
            `next_seq` INT UNSIGNED NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_challan_sequence_scope` (`institution_id`, `scope_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "ALTER TABLE `institutions` ADD COLUMN IF NOT EXISTS `challan_sequence_scope` ENUM('invoice','institution','year','session') NOT NULL DEFAULT 'invoice' AFTER `challan_serial_pattern`",
        "ALTER TABLE `fee_invoices` ADD COLUMN IF NOT EXISTS `challan_sequence_no` INT UNSIGNED NULL AFTER `consumer_number`",
    ];

    foreach ($queries as $sql) {
        if (!$conn->query($sql)) {
            throw new Exception('Failed to update dedicated challan sequences: ' . $conn->error);
        }
    }

    return true;
};
