<?php
/**
 * Migration: m043_eobi_policy_effective_dates
 * Adds dated EOBI policy selection and basis mode.
 */

return function(mysqli $conn): bool {
    $columns = [
        'contribution_basis' => "ALTER TABLE `payroll_eobi_slabs` ADD COLUMN `contribution_basis` ENUM('fixed','minimum_wage','gross_salary') NOT NULL DEFAULT 'fixed' AFTER `employer_rate_percent`",
        'effective_from' => "ALTER TABLE `payroll_eobi_slabs` ADD COLUMN `effective_from` DATE NOT NULL DEFAULT '1970-01-01' AFTER `employer_fixed_amount`",
        'effective_to' => "ALTER TABLE `payroll_eobi_slabs` ADD COLUMN `effective_to` DATE NULL AFTER `effective_from`",
    ];

    foreach ($columns as $column => $sql) {
        $exists = $conn->query("SHOW COLUMNS FROM `payroll_eobi_slabs` LIKE '$column'");
        if ($exists && $exists->num_rows === 0 && !$conn->query($sql)) {
            return false;
        }
    }

    $index = $conn->query("SHOW INDEX FROM `payroll_eobi_slabs` WHERE Key_name = 'idx_inst_active_effective'");
    if ($index && $index->num_rows === 0) {
        return (bool)$conn->query("ALTER TABLE `payroll_eobi_slabs` ADD INDEX `idx_inst_active_effective` (`institution_id`, `is_active`, `effective_from`, `effective_to`)");
    }

    return true;
};
