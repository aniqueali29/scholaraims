<?php
/**
 * Migration: m034_library_stock_audit_sessions
 * Creates tables for physical stock-take, shelf audit sessions, and item-level reconciliation
 */

return function (mysqli $conn): bool {
    $sqls = [
        // 1. Audit Sessions Table
        "CREATE TABLE IF NOT EXISTS `library_audit_sessions` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `institution_id` INT NOT NULL,
            `session_name` VARCHAR(150) NOT NULL,
            `target_rack` VARCHAR(100) NULL,
            `target_category` VARCHAR(100) NULL,
            `status` ENUM('in_progress', 'completed', 'cancelled') NOT NULL DEFAULT 'in_progress',
            `total_expected_books` INT NOT NULL DEFAULT 0,
            `total_scanned_copies` INT NOT NULL DEFAULT 0,
            `total_matched_titles` INT NOT NULL DEFAULT 0,
            `total_missing_titles` INT NOT NULL DEFAULT 0,
            `total_discrepancies` INT NOT NULL DEFAULT 0,
            `notes` TEXT NULL,
            `created_by` VARCHAR(255) NOT NULL,
            `completed_at` DATETIME NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_lib_audit_inst_status` (`institution_id`, `status`),
            INDEX `idx_lib_audit_created` (`institution_id`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;",

        // 2. Audit Session Items Table
        "CREATE TABLE IF NOT EXISTS `library_audit_session_items` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `institution_id` INT NOT NULL,
            `session_id` INT NOT NULL,
            `book_id` INT NULL,
            `scanned_isbn` VARCHAR(100) NOT NULL,
            `scanned_title` VARCHAR(255) NULL,
            `expected_qty` INT NOT NULL DEFAULT 0,
            `scanned_qty` INT NOT NULL DEFAULT 0,
            `discrepancy_qty` INT NOT NULL DEFAULT 0,
            `item_status` ENUM('matched', 'missing', 'surplus', 'unexpected', 'damaged') NOT NULL DEFAULT 'missing',
            `reconciliation_status` ENUM('pending', 'reconciled', 'ignored') NOT NULL DEFAULT 'pending',
            `reconciliation_note` VARCHAR(255) NULL,
            `last_scanned_at` DATETIME NULL,
            INDEX `idx_lib_audit_items_session` (`session_id`, `institution_id`),
            INDEX `idx_lib_audit_items_book` (`book_id`, `institution_id`),
            INDEX `idx_lib_audit_items_status` (`session_id`, `item_status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;"
    ];

    foreach ($sqls as $sql) {
        if (!$conn->query($sql)) {
            error_log("Migration m034 failed on SQL: " . substr($sql, 0, 80) . " Error: " . $conn->error);
            return false;
        }
    }

    return true;
};
