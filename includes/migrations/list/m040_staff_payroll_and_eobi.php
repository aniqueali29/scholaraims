<?php
/**
 * Migration: m040_staff_payroll_and_eobi
 * Implements Staff Payroll, Allowance Allocation (63/17/10/5/5), and EOBI Dual-Contribution Tables.
 * Based on reverse-engineered specifications in logic_foxpro.md.
 * ScholarAIMS Modular Architecture.
 */

return function(mysqli $conn): bool {
    // 0. Table: payroll_settings
    $sqlSettings = "CREATE TABLE IF NOT EXISTS `payroll_settings` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `institution_id` INT UNSIGNED NOT NULL,
        `basic_rate_percent` DECIMAL(5,2) NOT NULL DEFAULT 63.00,
        `house_rate_percent` DECIMAL(5,2) NOT NULL DEFAULT 17.00,
        `medical_rate_percent` DECIMAL(5,2) NOT NULL DEFAULT 10.00,
        `conveyance_rate_percent` DECIMAL(5,2) NOT NULL DEFAULT 5.00,
        `default_bank_name` VARCHAR(100) NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY `uk_inst_payroll_settings` (`institution_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sqlSettings)) {
        return false;
    }

    // 1. Table: payroll_eobi_slabs
    $sqlEobi = "CREATE TABLE IF NOT EXISTS `payroll_eobi_slabs` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `institution_id` INT UNSIGNED NOT NULL,
        `slab_name` VARCHAR(100) NOT NULL,
        `minimum_wage` DECIMAL(10,2) NOT NULL,
        `employee_rate_percent` DECIMAL(5,2) DEFAULT 1.00,
        `employer_rate_percent` DECIMAL(5,2) DEFAULT 5.00,
        `contribution_basis` ENUM('fixed','minimum_wage','gross_salary') NOT NULL DEFAULT 'fixed',
        `employee_fixed_amount` DECIMAL(10,2) NOT NULL,
        `employer_fixed_amount` DECIMAL(10,2) NOT NULL,
        `effective_from` DATE NOT NULL DEFAULT '1970-01-01',
        `effective_to` DATE NULL,
        `is_active` TINYINT(1) DEFAULT 1,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX `idx_inst` (`institution_id`),
        INDEX `idx_inst_active_effective` (`institution_id`, `is_active`, `effective_from`, `effective_to`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    if (!$conn->query($sqlEobi)) {
        return false;
    }

    // 2. Table: staff_salary_structures
    $sqlStructures = "CREATE TABLE IF NOT EXISTS `staff_salary_structures` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `institution_id` INT UNSIGNED NOT NULL,
        `staff_id` INT UNSIGNED NOT NULL,
        `employee_code` VARCHAR(50) NULL,
        `gross_salary` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `basic_salary` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `house_rent` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `medical_allowance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `conveyance_allowance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `utility_allowance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `evening_allowance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `special_allowance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `eobi_slab_id` INT UNSIGNED NULL,
        `is_eobi_exempt` TINYINT(1) DEFAULT 0,
        `is_sessi_active` TINYINT(1) DEFAULT 0,
        `sessi_amount` DECIMAL(10,2) DEFAULT 0.00,
        `is_pf_active` TINYINT(1) DEFAULT 0,
        `pf_rate_percent` DECIMAL(5,2) DEFAULT 0.00,
        `disbursement_mode` ENUM('Bank', 'Cash', 'Cheque') DEFAULT 'Bank',
        `bank_name` VARCHAR(100) DEFAULT NULL,
        `bank_account_no` VARCHAR(50) NULL,
        `status` ENUM('active', 'inactive') DEFAULT 'active',
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY `uk_inst_staff` (`institution_id`, `staff_id`),
        INDEX `idx_inst` (`institution_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sqlStructures)) {
        return false;
    }

    // 3. Table: staff_payroll_runs
    $sqlRuns = "CREATE TABLE IF NOT EXISTS `staff_payroll_runs` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `institution_id` INT UNSIGNED NOT NULL,
        `payroll_month` VARCHAR(20) NOT NULL,
        `payroll_year` INT NOT NULL,
        `month_number` TINYINT NOT NULL,
        `run_date` DATE NOT NULL,
        `total_staff_count` INT NOT NULL DEFAULT 0,
        `total_gross_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        `total_deductions_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        `total_net_payable` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        `total_eobi_employee` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `total_eobi_employer` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `status` ENUM('draft', 'finalized', 'disbursed') DEFAULT 'draft',
        `created_by` INT UNSIGNED NOT NULL,
        `finalized_at` DATETIME NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY `uk_inst_month_year` (`institution_id`, `payroll_month`, `payroll_year`),
        INDEX `idx_inst` (`institution_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sqlRuns)) {
        return false;
    }

    // 4. Table: staff_payroll_items
    $sqlItems = "CREATE TABLE IF NOT EXISTS `staff_payroll_items` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `institution_id` INT UNSIGNED NOT NULL,
        `payroll_run_id` INT UNSIGNED NOT NULL,
        `staff_id` INT UNSIGNED NOT NULL,
        `employee_code` VARCHAR(50) NULL,
        `staff_name` VARCHAR(150) NOT NULL,
        `cnic_no` VARCHAR(20) NULL,
        `designation` VARCHAR(100) NULL,
        `department` VARCHAR(100) NULL,
        `disbursement_mode` ENUM('Bank', 'Cash', 'Cheque') DEFAULT 'Bank',
        `bank_account_no` VARCHAR(50) NULL,
        `morning_gross` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `basic_salary` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `house_rent` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `medical_allowance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `conveyance_allowance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `utility_allowance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `evening_allowance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `special_allowance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `arrears` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `bonus` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `period_load` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `total_gross` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `eobi_employee` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        `eobi_employer` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        `sessi_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        `income_tax` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        `provident_fund` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        `loan_deduction` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        `excess_leave_deduction` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        `other_deductions` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        `total_deductions` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `net_salary` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX `idx_inst` (`institution_id`),
        INDEX `idx_run` (`payroll_run_id`),
        INDEX `idx_staff` (`staff_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sqlItems)) {
        return false;
    }

    // Seed default EOBI slabs for existing institutions
    $institutions = [];
    $instRes = $conn->query("SELECT id FROM institutions");
    if ($instRes) {
        while ($row = $instRes->fetch_assoc()) {
            $institutions[] = (int)$row['id'];
        }
    }
    if (empty($institutions)) {
        $institutions = [1];
    }

    $standardSlabs = [
        ['Tier 1 - Historical Base', 13000.00, 1.00, 5.00, 130.00, 650.00, 0],
        ['Tier 2 - Revision 2021',   25000.00, 1.00, 5.00, 250.00, 1250.00, 0],
        ['Tier 3 - Revision 2022',   32000.00, 1.00, 5.00, 320.00, 1600.00, 0],
        ['Tier 4 - Revision 2023',   37000.00, 1.00, 5.00, 370.00, 1850.00, 0],
        ['Tier 5 - Statutory Ceiling', 40700.00, 1.00, 5.00, 407.00, 2035.00, 1],
    ];

    $seedStmt = $conn->prepare("INSERT INTO `payroll_eobi_slabs` 
        (`institution_id`, `slab_name`, `minimum_wage`, `employee_rate_percent`, `employer_rate_percent`, `contribution_basis`, `employee_fixed_amount`, `employer_fixed_amount`, `effective_from`, `is_active`)
        SELECT ?, ?, ?, ?, ?, 'fixed', ?, ?, '1970-01-01', ?
        FROM DUAL
        WHERE NOT EXISTS (
            SELECT 1 FROM `payroll_eobi_slabs` WHERE `institution_id` = ? AND `slab_name` = ?
        )");

    if ($seedStmt) {
        foreach ($institutions as $instId) {
            foreach ($standardSlabs as $slab) {
                $seedStmt->bind_param(
                    "isdddddiss",
                    $instId,
                    $slab[0],
                    $slab[1],
                    $slab[2],
                    $slab[3],
                    $slab[4],
                    $slab[5],
                    $slab[6],
                    $instId,
                    $slab[0]
                );
                $seedStmt->execute();
            }
        }
        $seedStmt->close();
    }

    return true;
};
