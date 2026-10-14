<?php
/**
 * Migration: m035_library_transaction_fee_invoice_id
 * Adds dedicated fee_invoice_id foreign key constraint & composite index to library_transactions,
 * and performs deterministic backfill of historical fee invoices.
 */

return function (mysqli $conn): bool {
    // 1. Independent Column Check & Creation
    $chkCol = $conn->query("SHOW COLUMNS FROM `library_transactions` LIKE 'fee_invoice_id'");
    if (!$chkCol) {
        error_log("[MIGRATION m035] Failed to check columns on library_transactions: " . $conn->error);
        return false;
    }
    if ($chkCol->num_rows === 0) {
        $sql = "ALTER TABLE `library_transactions` ADD COLUMN `fee_invoice_id` INT NULL DEFAULT NULL AFTER `lost_penalty_fee`";
        if (!$conn->query($sql)) {
            error_log("[MIGRATION m035] Failed to add fee_invoice_id column: " . $conn->error);
            return false;
        }
    }

    // 2. Independent Index Check & Creation
    $chkIdx = $conn->query("SHOW INDEX FROM `library_transactions` WHERE Key_name = 'idx_lib_tx_fee_invoice'");
    if (!$chkIdx) {
        error_log("[MIGRATION m035] Failed to check indexes on library_transactions: " . $conn->error);
        return false;
    }
    if ($chkIdx->num_rows === 0) {
        $sql = "ALTER TABLE `library_transactions` ADD INDEX `idx_lib_tx_fee_invoice` (`institution_id`, `fee_invoice_id`)";
        if (!$conn->query($sql)) {
            error_log("[MIGRATION m035] Failed to add idx_lib_tx_fee_invoice index: " . $conn->error);
            return false;
        }
    }

    // 3. Deterministic Historical Backfill (resolves duplicates safely using MIN(fi.id))
    $backfillSql = "
        UPDATE library_transactions t
        JOIN (
            SELECT t_sub.id AS transaction_id, MIN(fi.id) AS matched_invoice_id
            FROM library_transactions t_sub
            JOIN fee_invoices fi ON (
                fi.institution_id = t_sub.institution_id
                AND fi.student_id = t_sub.student_id
                AND (
                    fi.title LIKE CONCAT('Library Lost Book Penalty #', t_sub.id, ' - %')
                    OR fi.title LIKE CONCAT('Library Damaged Book Replacement Penalty #', t_sub.id, ' - %')
                    OR fi.title LIKE CONCAT('Library Overdue / Damage Fine #', t_sub.id, ' - %')
                    OR fi.title LIKE CONCAT('Library Overdue Fine #', t_sub.id, ' - %')
                    OR fi.title LIKE CONCAT('Library Damage Fine #', t_sub.id, ' - %')
                    OR fi.title LIKE CONCAT('Library Late / Damage Fine #', t_sub.id, ' - %')
                )
            )
            WHERE t_sub.fee_invoice_id IS NULL
            GROUP BY t_sub.id
        ) m ON m.transaction_id = t.id
        SET t.fee_invoice_id = m.matched_invoice_id
        WHERE t.fee_invoice_id IS NULL
    ";
    if (!$conn->query($backfillSql)) {
        error_log("[MIGRATION m035] Failed to execute backfill query on library_transactions: " . $conn->error);
        return false;
    }

    // 4. Sanitize Orphaned Foreign Key References Before Constraint Enforcement
    $sanitizeSql = "
        UPDATE library_transactions t
        LEFT JOIN fee_invoices fi ON fi.id = t.fee_invoice_id
        SET t.fee_invoice_id = NULL
        WHERE t.fee_invoice_id IS NOT NULL AND fi.id IS NULL
    ";
    if (!$conn->query($sanitizeSql)) {
        error_log("[MIGRATION m035] Failed to sanitize orphaned fee_invoice_id values: " . $conn->error);
        return false;
    }

    // 5. Independent Foreign Key Constraint Check & Creation
    $chkFk = $conn->query("
        SELECT CONSTRAINT_NAME 
        FROM information_schema.TABLE_CONSTRAINTS 
        WHERE TABLE_SCHEMA = DATABASE() 
          AND TABLE_NAME = 'library_transactions' 
          AND CONSTRAINT_NAME = 'fk_lib_tx_fee_invoice'
    ");
    if (!$chkFk) {
        error_log("[MIGRATION m035] Failed to check foreign key constraints on library_transactions: " . $conn->error);
        return false;
    }
    if ($chkFk->num_rows === 0) {
        $fkSql = "ALTER TABLE `library_transactions` 
                  ADD CONSTRAINT `fk_lib_tx_fee_invoice` 
                  FOREIGN KEY (`fee_invoice_id`) REFERENCES `fee_invoices` (`id`) ON DELETE SET NULL";
        if (!$conn->query($fkSql)) {
            error_log("[MIGRATION m035] Failed to add fk_lib_tx_fee_invoice foreign key constraint: " . $conn->error);
            return false;
        }
    }

    return true;
};
