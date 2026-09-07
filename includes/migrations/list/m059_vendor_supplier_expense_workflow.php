<?php
/**
 * Migration: m059_vendor_supplier_expense_workflow
 * FoxPro Finance Parity Phase 6.5 — Advanced Vendor/Supplier Expense Management
 *
 * 1. Creates `expense_vendors` table for tenant-scoped vendor/supplier master records.
 * 2. Creates `expense_items` table for multi-item supplier bills.
 * 3. Enhances `expenses` table with vendor_id, bill_number, payment_method, status workflow,
 *    approval tracking, voucher linking, payment_date, and notes.
 */
return function(mysqli $conn): bool {
    $dbName = '';
    $res = $conn->query("SELECT DATABASE()");
    if ($res && $row = $res->fetch_row()) {
        $dbName = $row[0];
    }

    $columnExists = function($conn, $dbName, $tableName, $columnName) {
        $stmt = $conn->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema = ? AND table_name = ? AND column_name = ? LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param("sss", $dbName, $tableName, $columnName);
        $stmt->execute();
        $r = $stmt->get_result();
        $exists = ($r && $r->num_rows > 0);
        $stmt->close();
        return $exists;
    };

    $indexExists = function($conn, $dbName, $tableName, $indexName) {
        $stmt = $conn->prepare("SELECT 1 FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ? LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param("sss", $dbName, $tableName, $indexName);
        $stmt->execute();
        $r = $stmt->get_result();
        $exists = ($r && $r->num_rows > 0);
        $stmt->close();
        return $exists;
    };

    // 1. Table: expense_vendors
    $sqlVendors = "CREATE TABLE IF NOT EXISTS `expense_vendors` (
        `id` INT(11) NOT NULL AUTO_INCREMENT,
        `institution_id` INT(11) NOT NULL,
        `vendor_name` VARCHAR(150) NOT NULL,
        `contact_person` VARCHAR(100) NULL,
        `phone` VARCHAR(50) NULL,
        `email` VARCHAR(100) NULL,
        `address` TEXT NULL,
        `ntn_tax_number` VARCHAR(50) NULL,
        `is_active` TINYINT(1) NOT NULL DEFAULT 1,
        `created_by` INT(11) NULL,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uk_inst_vendor_name` (`institution_id`, `vendor_name`),
        KEY `idx_inst_vendor_active` (`institution_id`, `is_active`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sqlVendors)) {
        error_log("[MIGRATION_ERROR] Failed to create expense_vendors table: " . $conn->error);
        return false;
    }

    // 2. Table: expense_items
    $sqlItems = "CREATE TABLE IF NOT EXISTS `expense_items` (
        `id` INT(11) NOT NULL AUTO_INCREMENT,
        `institution_id` INT(11) NOT NULL,
        `expense_id` INT(11) NOT NULL,
        `item_description` VARCHAR(255) NOT NULL,
        `category` VARCHAR(100) NULL,
        `quantity` DECIMAL(10,2) NOT NULL DEFAULT 1.00,
        `unit_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `sort_order` INT(11) NOT NULL DEFAULT 0,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_inst_expense_id` (`institution_id`, `expense_id`),
        KEY `idx_expense_id` (`expense_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sqlItems)) {
        error_log("[MIGRATION_ERROR] Failed to create expense_items table: " . $conn->error);
        return false;
    }

    // 3. Alter expenses table columns
    if (!$columnExists($conn, $dbName, 'expenses', 'vendor_id')) {
        if (!$conn->query("ALTER TABLE `expenses` ADD COLUMN `vendor_id` INT(11) NULL DEFAULT NULL AFTER `session_id`")) {
            error_log("[MIGRATION_ERROR] Failed to add vendor_id to expenses: " . $conn->error);
            return false;
        }
    }

    if (!$columnExists($conn, $dbName, 'expenses', 'bill_number')) {
        if (!$conn->query("ALTER TABLE `expenses` ADD COLUMN `bill_number` VARCHAR(100) NULL DEFAULT NULL AFTER `title`")) {
            error_log("[MIGRATION_ERROR] Failed to add bill_number to expenses: " . $conn->error);
            return false;
        }
    }

    if (!$columnExists($conn, $dbName, 'expenses', 'payment_method')) {
        if (!$conn->query("ALTER TABLE `expenses` ADD COLUMN `payment_method` ENUM('cash', 'bank', 'cheque', 'online') NOT NULL DEFAULT 'cash' AFTER `amount`")) {
            error_log("[MIGRATION_ERROR] Failed to add payment_method to expenses: " . $conn->error);
            return false;
        }
    }

    if (!$columnExists($conn, $dbName, 'expenses', 'status')) {
        if (!$conn->query("ALTER TABLE `expenses` ADD COLUMN `status` ENUM('draft', 'submitted', 'approved', 'rejected', 'paid') NOT NULL DEFAULT 'paid' AFTER `payment_method`")) {
            error_log("[MIGRATION_ERROR] Failed to add status to expenses: " . $conn->error);
            return false;
        }
    }

    if (!$columnExists($conn, $dbName, 'expenses', 'approved_by')) {
        if (!$conn->query("ALTER TABLE `expenses` ADD COLUMN `approved_by` INT(11) NULL DEFAULT NULL AFTER `status`")) {
            error_log("[MIGRATION_ERROR] Failed to add approved_by to expenses: " . $conn->error);
            return false;
        }
    }

    if (!$columnExists($conn, $dbName, 'expenses', 'approved_at')) {
        if (!$conn->query("ALTER TABLE `expenses` ADD COLUMN `approved_at` DATETIME NULL DEFAULT NULL AFTER `approved_by`")) {
            error_log("[MIGRATION_ERROR] Failed to add approved_at to expenses: " . $conn->error);
            return false;
        }
    }

    if (!$columnExists($conn, $dbName, 'expenses', 'voucher_id')) {
        if (!$conn->query("ALTER TABLE `expenses` ADD COLUMN `voucher_id` INT(11) NULL DEFAULT NULL AFTER `approved_at`")) {
            error_log("[MIGRATION_ERROR] Failed to add voucher_id to expenses: " . $conn->error);
            return false;
        }
    }

    if (!$columnExists($conn, $dbName, 'expenses', 'payment_date')) {
        if (!$conn->query("ALTER TABLE `expenses` ADD COLUMN `payment_date` DATE NULL DEFAULT NULL AFTER `voucher_id`")) {
            error_log("[MIGRATION_ERROR] Failed to add payment_date to expenses: " . $conn->error);
            return false;
        }
    }

    if (!$columnExists($conn, $dbName, 'expenses', 'notes')) {
        if (!$conn->query("ALTER TABLE `expenses` ADD COLUMN `notes` TEXT NULL DEFAULT NULL AFTER `description`")) {
            error_log("[MIGRATION_ERROR] Failed to add notes to expenses: " . $conn->error);
            return false;
        }
    }

    // 4. Add indexes on expenses
    if (!$indexExists($conn, $dbName, 'expenses', 'idx_inst_vendor')) {
        $conn->query("ALTER TABLE `expenses` ADD KEY `idx_inst_vendor` (`institution_id`, `vendor_id`)");
    }

    if (!$indexExists($conn, $dbName, 'expenses', 'idx_inst_status')) {
        $conn->query("ALTER TABLE `expenses` ADD KEY `idx_inst_status` (`institution_id`, `status`)");
    }

    if (!$indexExists($conn, $dbName, 'expenses', 'idx_inst_exp_date')) {
        $conn->query("ALTER TABLE `expenses` ADD KEY `idx_inst_exp_date` (`institution_id`, `expense_date`)");
    }

    if (!$indexExists($conn, $dbName, 'expenses', 'idx_voucher_id')) {
        $conn->query("ALTER TABLE `expenses` ADD KEY `idx_voucher_id` (`voucher_id`)");
    }

    return true;
};
