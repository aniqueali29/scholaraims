<?php
/**
 * Migration: m085_all_data_migration_support
 *
 * Establishes support tables for full FoxPro legacy data ingestion:
 * 1. fee_orphan_counter_receipts:
 *    Preserves paid counter/auxiliary transactions lacking enrolled student roll numbers
 *    (e.g., blank roll walk-in payments and pre-2017 alumni collections from other_fee*.dbf)
 *    so zero financial collections are discarded or skipped.
 * 2. legacy_exam_roster:
 *    Preserves historical examination registrations, SBTE receipt numbers, admit card rolls,
 *    and result marks from exam rosters (annual.DBF, 2019_Mor.dbf, 2020_Mor.dbf, etc.).
 *
 * ScholarAIMS Modular Architecture
 */

return function(mysqli $conn): bool {
    // 1. Table: fee_orphan_counter_receipts
    $createOrphanSql = "
        CREATE TABLE IF NOT EXISTS `fee_orphan_counter_receipts` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `institution_id` INT NOT NULL,
            `source_file` VARCHAR(60) NOT NULL,
            `dbf_sno` INT DEFAULT NULL,
            `voucher_no` VARCHAR(60) DEFAULT NULL,
            `roll_no` VARCHAR(60) DEFAULT NULL,
            `payer_name` VARCHAR(150) NOT NULL,
            `father_name` VARCHAR(150) DEFAULT NULL,
            `technology` VARCHAR(50) DEFAULT NULL,
            `shift` VARCHAR(20) DEFAULT NULL,
            `class` VARCHAR(50) DEFAULT NULL,
            `term` VARCHAR(50) DEFAULT NULL,
            `fee_category` VARCHAR(150) NOT NULL,
            `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `payment_date` DATE DEFAULT NULL,
            `payment_method` VARCHAR(30) NOT NULL DEFAULT 'Cash',
            `daybook_voucher_id` INT UNSIGNED DEFAULT NULL,
            `legacy_import_key` VARCHAR(120) NOT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uniq_orphan_key` (`institution_id`, `legacy_import_key`),
            KEY `idx_orphan_inst_file` (`institution_id`, `source_file`),
            KEY `idx_orphan_roll` (`institution_id`, `roll_no`),
            KEY `idx_orphan_date` (`institution_id`, `payment_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
    ";

    if (!$conn->query($createOrphanSql)) {
        error_log("Migration m085 Error creating fee_orphan_counter_receipts: " . $conn->error);
        return false;
    }

    // 2. Table: legacy_exam_roster
    $createExamSql = "
        CREATE TABLE IF NOT EXISTS `legacy_exam_roster` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `institution_id` INT NOT NULL,
            `source_file` VARCHAR(60) NOT NULL,
            `student_id` INT DEFAULT NULL,
            `roll_no` VARCHAR(60) NOT NULL,
            `candidate_name` VARCHAR(150) NOT NULL,
            `receipt_no` VARCHAR(60) DEFAULT NULL,
            `sbte_roll_no` VARCHAR(60) DEFAULT NULL,
            `registration_no` VARCHAR(60) DEFAULT NULL,
            `reg_date` DATE DEFAULT NULL,
            `exam_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `exam_date` DATE DEFAULT NULL,
            `result_date` DATE DEFAULT NULL,
            `marks_obtained` DECIMAL(8,2) DEFAULT NULL,
            `status` VARCHAR(30) DEFAULT 'enrolled',
            `legacy_import_key` VARCHAR(120) NOT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uniq_exam_roster_key` (`institution_id`, `legacy_import_key`),
            KEY `idx_exam_student` (`institution_id`, `student_id`),
            KEY `idx_exam_roll` (`institution_id`, `roll_no`),
            KEY `idx_exam_file` (`institution_id`, `source_file`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
    ";

    if (!$conn->query($createExamSql)) {
        error_log("Migration m085 Error creating legacy_exam_roster: " . $conn->error);
        return false;
    }

    // 3. Table: legacy_vouchers_v102 (Durable archive for VOUCHER102.dbf)
    $createV102Sql = "
        CREATE TABLE IF NOT EXISTS `legacy_vouchers_v102` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `institution_id` INT NOT NULL,
            `source_file` VARCHAR(60) NOT NULL DEFAULT 'VOUCHER102.dbf',
            `sno` INT DEFAULT NULL,
            `vno` VARCHAR(60) DEFAULT NULL,
            `voucher_year` INT DEFAULT NULL,
            `challan_no` VARCHAR(60) DEFAULT NULL,
            `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `amount1` DECIMAL(12,2) DEFAULT NULL,
            `amount2` DECIMAL(12,2) DEFAULT NULL,
            `amount3` DECIMAL(12,2) DEFAULT NULL,
            `amount4` DECIMAL(12,2) DEFAULT NULL,
            `amount5` DECIMAL(12,2) DEFAULT NULL,
            `amount6` DECIMAL(12,2) DEFAULT NULL,
            `description` VARCHAR(255) DEFAULT NULL,
            `description1` VARCHAR(255) DEFAULT NULL,
            `print_status` VARCHAR(50) DEFAULT NULL,
            `legacy_import_key` VARCHAR(120) NOT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uniq_v102_key` (`institution_id`, `legacy_import_key`),
            KEY `idx_v102_inst_vno` (`institution_id`, `vno`),
            KEY `idx_v102_inst_cno` (`institution_id`, `challan_no`),
            KEY `idx_v102_inst_year` (`institution_id`, `voucher_year`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
    ";

    if (!$conn->query($createV102Sql)) {
        error_log("Migration m085 Error creating legacy_vouchers_v102: " . $conn->error);
        return false;
    }

    // 4. Table: legacy_staff_tax_leaves (Durable archive for tax_leaves.DBF)
    $createTaxLeavesSql = "
        CREATE TABLE IF NOT EXISTS `legacy_staff_tax_leaves` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `institution_id` INT NOT NULL,
            `source_file` VARCHAR(60) NOT NULL DEFAULT 'tax_leaves.DBF',
            `staff_id` INT UNSIGNED DEFAULT NULL,
            `supcode` VARCHAR(30) DEFAULT NULL,
            `employee_code` VARCHAR(50) DEFAULT NULL,
            `staff_name` VARCHAR(150) NOT NULL,
            `payroll_month` VARCHAR(30) NOT NULL,
            `payroll_year` INT NOT NULL,
            `department` VARCHAR(100) DEFAULT NULL,
            `designation` VARCHAR(100) DEFAULT NULL,
            `total_salary` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            `net_salary` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            `loan_advance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `total_loan` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `loan_balance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `casual_leaves` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            `medical_leaves` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            `earned_leaves` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            `legacy_import_key` VARCHAR(120) NOT NULL,
            `raw_data` TEXT DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uniq_tax_leaves_key` (`institution_id`, `legacy_import_key`),
            KEY `idx_tax_leaves_staff` (`institution_id`, `staff_id`),
            KEY `idx_tax_leaves_ym` (`institution_id`, `payroll_year`, `payroll_month`),
            KEY `idx_tax_leaves_supcode` (`institution_id`, `supcode`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
    ";

    if (!$conn->query($createTaxLeavesSql)) {
        error_log("Migration m085 Error creating legacy_staff_tax_leaves: " . $conn->error);
        return false;
    }

    return true;
};
