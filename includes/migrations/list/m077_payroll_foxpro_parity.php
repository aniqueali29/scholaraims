<?php
/**
 * Migration: FoxPro Payroll Parity — Bank Letter Register, Provident Fund Policies,
 * Historical Salary Archive, Operational Advances, and Detailed Leave Adjustments
 *
 * Parity with legacy FoxPro:
 * - bank_letter.dbf & bank_letter.scx (Bank Advice Letter register)
 * - pf_rate.dbf, pf_rate.scx, pf.frx (Provident Fund rates & ledger)
 * - salary3.DBF, salary.DBF (Historical 10+ year payroll archive)
 * - ADVANCE.DBF, advance.scx (Operational expense advances)
 * - tax_leaves.DBF (Itemized leave quotas, excess leaves, late joining)
 */
return function(mysqli $conn): bool {
    $queries = [
        // 1. Bank Advice Letters Register (bank_letter.dbf)
        "CREATE TABLE IF NOT EXISTS `payroll_bank_letters` (
            `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
            `institution_id` INT(10) UNSIGNED NOT NULL,
            `letter_no` VARCHAR(50) NOT NULL,
            `payroll_run_id` INT(10) UNSIGNED NOT NULL,
            `payroll_month` VARCHAR(20) NOT NULL,
            `payroll_year` INT(11) NOT NULL,
            `bank_name` VARCHAR(100) NOT NULL,
            `branch_name` VARCHAR(100) DEFAULT NULL,
            `account_no` VARCHAR(50) DEFAULT NULL,
            `cheque_no` VARCHAR(50) DEFAULT NULL,
            `cheque_date` DATE DEFAULT NULL,
            `letter_date` DATE NOT NULL,
            `staff_count` INT(10) UNSIGNED NOT NULL DEFAULT 0,
            `total_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            `scope` ENUM('all','special','regular') NOT NULL DEFAULT 'all',
            `signatory_title` VARCHAR(100) DEFAULT 'Principal / Authorized Officer',
            `signatory_1` VARCHAR(100) DEFAULT NULL,
            `signatory_2` VARCHAR(100) DEFAULT NULL,
            `status` ENUM('draft','issued','cancelled') NOT NULL DEFAULT 'issued',
            `notes` VARCHAR(255) DEFAULT NULL,
            `created_by` INT(10) UNSIGNED DEFAULT NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_inst_bank_letter` (`institution_id`, `letter_no`),
            KEY `idx_inst_run_letter` (`institution_id`, `payroll_run_id`),
            KEY `idx_inst_letter_date` (`institution_id`, `letter_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        // 2. Provident Fund Policies & Rates (pf_rate.dbf)
        "CREATE TABLE IF NOT EXISTS `payroll_pf_policies` (
            `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
            `institution_id` INT(10) UNSIGNED NOT NULL,
            `policy_name` VARCHAR(100) NOT NULL,
            `employee_rate_percent` DECIMAL(5,2) NOT NULL DEFAULT 10.00,
            `employer_matching_rate_percent` DECIMAL(5,2) NOT NULL DEFAULT 10.00,
            `calculation_basis` ENUM('basic_salary','gross_salary') NOT NULL DEFAULT 'basic_salary',
            `effective_from` DATE NOT NULL DEFAULT '1970-01-01',
            `effective_to` DATE DEFAULT NULL,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `notes` VARCHAR(255) DEFAULT NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_inst_pf_active` (`institution_id`, `is_active`, `effective_from`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        // 3. Historical Legacy Payroll Archive (salary3.DBF & salary.DBF)
        "CREATE TABLE IF NOT EXISTS `legacy_payroll_archive` (
            `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
            `institution_id` INT(10) UNSIGNED NOT NULL,
            `source_table` VARCHAR(40) NOT NULL DEFAULT 'salary3',
            `supcode` VARCHAR(30) DEFAULT NULL,
            `employee_code` VARCHAR(50) DEFAULT NULL,
            `staff_name` VARCHAR(150) NOT NULL,
            `department` VARCHAR(100) DEFAULT NULL,
            `designation` VARCHAR(100) DEFAULT NULL,
            `cnic_no` VARCHAR(25) DEFAULT NULL,
            `payroll_month` VARCHAR(25) NOT NULL,
            `payroll_year` INT(11) NOT NULL,
            `month_number` TINYINT(4) DEFAULT 0,
            `disbursement_mode` VARCHAR(30) DEFAULT 'Bank',
            `bank_account_no` VARCHAR(50) DEFAULT NULL,
            `basic_salary` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `house_rent` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `medical_allowance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `conveyance_allowance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `utility_allowance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `morning_gross` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `evening_allowance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `special_allowance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `arrears` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `bonus` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `period_load` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `total_gross` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            `eobi_employee` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `eobi_employer` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `sessi_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `income_tax` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `provident_fund` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `loan_deduction` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `excess_leave_deduction` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `late_joining_deduction` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `other_deductions` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `total_deductions` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            `net_salary` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            `loan_balance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `casual_leaves` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            `earned_leaves` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            `medical_leaves` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            `absent_days` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            `is_special` TINYINT(1) NOT NULL DEFAULT 0,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_legacy_inst_year_month` (`institution_id`, `payroll_year`, `month_number`),
            KEY `idx_legacy_inst_staff` (`institution_id`, `staff_name`),
            KEY `idx_legacy_inst_code` (`institution_id`, `employee_code`),
            KEY `idx_legacy_inst_supcode` (`institution_id`, `supcode`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        // 4. Staff & Outsider Operational Expense Advances (ADVANCE.DBF)
        "CREATE TABLE IF NOT EXISTS `staff_expense_advances` (
            `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
            `institution_id` INT(10) UNSIGNED NOT NULL,
            `staff_id` INT(10) UNSIGNED DEFAULT NULL,
            `recipient_name` VARCHAR(150) NOT NULL,
            `recipient_type` ENUM('staff','outsider') NOT NULL DEFAULT 'staff',
            `department` VARCHAR(100) DEFAULT NULL,
            `purpose` VARCHAR(255) NOT NULL,
            `advance_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `advance_date` DATE NOT NULL,
            `advance_voucher_no` VARCHAR(50) DEFAULT NULL,
            `expense_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `expense_date` DATE DEFAULT NULL,
            `expense_voucher_no` VARCHAR(50) DEFAULT NULL,
            `refund_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `refund_date` DATE DEFAULT NULL,
            `refund_voucher_no` VARCHAR(50) DEFAULT NULL,
            `balance_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `status` ENUM('open','adjusted','settled') NOT NULL DEFAULT 'open',
            `notes` VARCHAR(255) DEFAULT NULL,
            `created_by` INT(10) UNSIGNED DEFAULT NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_inst_advance_staff` (`institution_id`, `staff_id`),
            KEY `idx_inst_advance_status` (`institution_id`, `status`),
            KEY `idx_inst_advance_date` (`institution_id`, `advance_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        // 5. Expand staff_payroll_month_adjustments with detailed leave breakdown (tax_leaves.DBF)
        "ALTER TABLE `staff_payroll_month_adjustments`
            ADD COLUMN IF NOT EXISTS `casual_leave_days` DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER `excess_leave_days`,
            ADD COLUMN IF NOT EXISTS `medical_leave_days` DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER `casual_leave_days`,
            ADD COLUMN IF NOT EXISTS `earned_leave_days` DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER `medical_leave_days`,
            ADD COLUMN IF NOT EXISTS `absent_days` DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER `earned_leave_days`,
            ADD COLUMN IF NOT EXISTS `morning_excess_days` DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER `absent_days`,
            ADD COLUMN IF NOT EXISTS `evening_excess_days` DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER `morning_excess_days`,
            ADD COLUMN IF NOT EXISTS `late_joining_days` DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER `evening_excess_days`,
            ADD COLUMN IF NOT EXISTS `late_joining_deduction` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `late_joining_days`",

        // 6. Expand staff_payroll_items with employer PF and late joining deduction
        "ALTER TABLE `staff_payroll_items`
            ADD COLUMN IF NOT EXISTS `provident_fund_employer` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `provident_fund`,
            ADD COLUMN IF NOT EXISTS `late_joining_deduction` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `excess_leave_deduction`",

        // 7. Expand staff_payroll_runs with total employer PF
        "ALTER TABLE `staff_payroll_runs`
            ADD COLUMN IF NOT EXISTS `total_pf_employee` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `total_sessi_employer`,
            ADD COLUMN IF NOT EXISTS `total_pf_employer` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `total_pf_employee`",

        // 8. Expand payroll_bank_letters with account_no, cheque_date, and dual signatories
        "ALTER TABLE `payroll_bank_letters`
            ADD COLUMN IF NOT EXISTS `account_no` VARCHAR(50) DEFAULT NULL AFTER `branch_name`,
            ADD COLUMN IF NOT EXISTS `cheque_date` DATE DEFAULT NULL AFTER `cheque_no`,
            ADD COLUMN IF NOT EXISTS `signatory_1` VARCHAR(100) DEFAULT NULL AFTER `signatory_title`,
            ADD COLUMN IF NOT EXISTS `signatory_2` VARCHAR(100) DEFAULT NULL AFTER `signatory_1`"
    ];

    foreach ($queries as $sql) {
        if (!$conn->query($sql)) {
            error_log("Migration m077 Error: " . $conn->error . " in SQL: " . substr($sql, 0, 100));
            return false;
        }
    }

    return true;
};
