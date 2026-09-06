<?php
/**
 * Migration: Bank Scroll Upload and Reconciliation Tables
 */
return function(mysqli $conn): bool {
    $queries = [
        "CREATE TABLE IF NOT EXISTS `fee_bank_scroll_batches` (
            `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
            `institution_id` INT(10) UNSIGNED NOT NULL,
            `uploaded_by` INT(10) UNSIGNED NOT NULL,
            `original_filename` VARCHAR(255) NOT NULL,
            `stored_filename` VARCHAR(255) NULL,
            `bank_name` VARCHAR(100) NULL,
            `statement_date` DATE NULL,
            `status` ENUM('uploaded','reviewed','posted','failed') NOT NULL DEFAULT 'uploaded',
            `total_rows` INT(10) UNSIGNED NOT NULL DEFAULT 0,
            `matched_rows` INT(10) UNSIGNED NOT NULL DEFAULT 0,
            `exception_rows` INT(10) UNSIGNED NOT NULL DEFAULT 0,
            `posted_rows` INT(10) UNSIGNED NOT NULL DEFAULT 0,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_inst_scroll_batch` (`institution_id`, `created_at`),
            KEY `idx_batch_status` (`institution_id`, `status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS `fee_bank_scroll_rows` (
            `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
            `institution_id` INT(10) UNSIGNED NOT NULL,
            `batch_id` INT(10) UNSIGNED NOT NULL,
            `row_number` INT(10) UNSIGNED NOT NULL,
            `reference_no` VARCHAR(100) NOT NULL,
            `paid_amount` DECIMAL(10,2) NOT NULL,
            `paid_date` DATE NULL,
            `raw_payload` TEXT NULL,
            `matched_invoice_id` INT(10) UNSIGNED NULL,
            `match_status` ENUM('matched','partial','duplicate','unmatched','invalid','posted') NOT NULL DEFAULT 'unmatched',
            `exception_reason` VARCHAR(255) NULL,
            `posted_payment_id` INT(10) UNSIGNED NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_inst_batch` (`institution_id`, `batch_id`),
            KEY `idx_batch_match_status` (`batch_id`, `match_status`),
            KEY `idx_inst_matched_inv` (`institution_id`, `matched_invoice_id`),
            KEY `idx_inst_dup_lookup` (`institution_id`, `reference_no`, `paid_amount`, `paid_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];

    foreach ($queries as $sql) {
        if (!$conn->query($sql)) {
            error_log("Migration m056 query failed: " . $conn->error . " | SQL: " . $sql);
            return false;
        }
    }

    return true;
};
