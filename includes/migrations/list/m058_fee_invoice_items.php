<?php
/**
 * Migration: m058_fee_invoice_items
 * FoxPro Finance Reports Phase 4 — True Fee Itemization
 * 
 * 1. Creates `fee_heads`: master catalog of chargeable fee heads for institutions
 *    inspired by FoxPro other_name.DBF, counter_fee_name, and voucher_other_name.
 * 2. Creates `fee_invoice_items`: relational line-item ledger per invoice/challan.
 */
return function(mysqli $conn): bool {
    // 1. Table: fee_heads
    $sqlFeeHeads = "CREATE TABLE IF NOT EXISTS `fee_heads` (
        `id` INT(11) NOT NULL AUTO_INCREMENT,
        `institution_id` INT(11) NOT NULL,
        `head_code` VARCHAR(50) NULL,
        `title` VARCHAR(150) NOT NULL,
        `category_type` ENUM('tuition_academic', 'other_auxiliary', 'sbte_board') NOT NULL DEFAULT 'tuition_academic',
        `default_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `is_active` TINYINT(1) NOT NULL DEFAULT 1,
        `is_system` TINYINT(1) NOT NULL DEFAULT 0,
        `sort_order` INT(11) NOT NULL DEFAULT 0,
        `description` VARCHAR(255) NULL,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uk_fee_heads_inst_code` (`institution_id`, `head_code`),
        UNIQUE KEY `uk_fee_heads_inst_title` (`institution_id`, `title`),
        KEY `idx_inst_category` (`institution_id`, `category_type`),
        KEY `idx_inst_active` (`institution_id`, `is_active`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sqlFeeHeads)) {
        error_log("Migration m058 fee_heads failed: " . $conn->error);
        return false;
    }

    // 2. Table: fee_invoice_items
    $sqlFeeInvoiceItems = "CREATE TABLE IF NOT EXISTS `fee_invoice_items` (
        `id` INT(11) NOT NULL AUTO_INCREMENT,
        `institution_id` INT(11) NOT NULL,
        `invoice_id` INT(11) NOT NULL,
        `fee_plan_item_id` INT(11) NULL,
        `fee_head_code` VARCHAR(50) NULL,
        `fee_head_title` VARCHAR(255) NOT NULL,
        `category_type` ENUM('tuition_academic', 'other_auxiliary', 'sbte_board') NOT NULL DEFAULT 'tuition_academic',
        `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `discount_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `paid_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `sort_order` INT(11) NOT NULL DEFAULT 0,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_inst_invoice` (`institution_id`, `invoice_id`),
        KEY `idx_inst_category` (`institution_id`, `category_type`),
        KEY `idx_inst_head_title` (`institution_id`, `fee_head_title`),
        KEY `idx_invoice_id` (`invoice_id`),
        KEY `idx_fee_plan_item_id` (`fee_plan_item_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sqlFeeInvoiceItems)) {
        error_log("Migration m058 fee_invoice_items failed: " . $conn->error);
        return false;
    }

    // 3. Schema consistency & idempotent index alignment for existing dev DBs
    $dbName = '';
    $res = $conn->query("SELECT DATABASE()");
    if ($res && $row = $res->fetch_row()) {
        $dbName = $row[0];
    }
    if (!empty($dbName)) {
        // Unify fee_heads title unique key to uk_fee_heads_inst_title
        $titleCheck = $conn->prepare("SELECT index_name FROM information_schema.statistics WHERE table_schema = ? AND table_name = 'fee_heads' AND index_name IN ('uk_inst_head_title', 'uk_fee_heads_inst_title') LIMIT 1");
        if ($titleCheck) {
            $titleCheck->bind_param("s", $dbName);
            $titleCheck->execute();
            $tRes = $titleCheck->get_result();
            $existingTitleIdx = $tRes ? ($tRes->fetch_assoc()['index_name'] ?? null) : null;
            $titleCheck->close();

            if ($existingTitleIdx === 'uk_inst_head_title') {
                $conn->query("ALTER TABLE `fee_heads` DROP INDEX `uk_inst_head_title`, ADD UNIQUE KEY `uk_fee_heads_inst_title` (`institution_id`, `title`)");
            } elseif (!$existingTitleIdx) {
                $conn->query("ALTER TABLE `fee_heads` ADD UNIQUE KEY `uk_fee_heads_inst_title` (`institution_id`, `title`)");
            }
        }

        // Ensure uk_fee_heads_inst_code exists
        $codeCheck = $conn->prepare("SELECT 1 FROM information_schema.statistics WHERE table_schema = ? AND table_name = 'fee_heads' AND index_name = 'uk_fee_heads_inst_code' LIMIT 1");
        if ($codeCheck) {
            $codeCheck->bind_param("s", $dbName);
            $codeCheck->execute();
            $cRes = $codeCheck->get_result();
            if ($cRes && $cRes->num_rows === 0) {
                $conn->query("ALTER TABLE `fee_heads` ADD UNIQUE KEY `uk_fee_heads_inst_code` (`institution_id`, `head_code`)");
            }
            $codeCheck->close();
        }

        // Safe Foreign Key: fee_invoice_items -> fee_invoices(id)
        $fkCheck = $conn->prepare("SELECT 1 FROM information_schema.table_constraints WHERE table_schema = ? AND table_name = 'fee_invoice_items' AND constraint_name = 'fee_invoice_items_ibfk_inv' LIMIT 1");
        if ($fkCheck) {
            $fkCheck->bind_param("s", $dbName);
            $fkCheck->execute();
            $fkRes = $fkCheck->get_result();
            if ($fkRes && $fkRes->num_rows === 0) {
                $conn->query("ALTER TABLE `fee_invoice_items` ADD CONSTRAINT `fee_invoice_items_ibfk_inv` FOREIGN KEY (`invoice_id`) REFERENCES `fee_invoices` (`id`) ON DELETE CASCADE");
            }
            $fkCheck->close();
        }
    }

    return true;
};
