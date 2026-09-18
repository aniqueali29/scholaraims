<?php
/**
 * Migration: FoxPro Payroll Staff Legacy Linkage & Aliases
 *
 * Adds:
 * 1. `payroll_staff_legacy_aliases` table to track multi-SUPCODE contract renewal
 *    aliases and employee codes per tenant staff user.
 * 2. `staff_id` foreign reference column on `legacy_payroll_archive` to link
 *    historical salary archives to ScholarAIMS staff profiles.
 */
return function(mysqli $conn): bool {
    // 1. Create payroll_staff_legacy_aliases table
    $createAliasTableSql = "CREATE TABLE IF NOT EXISTS `payroll_staff_legacy_aliases` (
        `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
        `institution_id` INT(10) UNSIGNED NOT NULL,
        `staff_id` INT(10) UNSIGNED NOT NULL,
        `legacy_source` VARCHAR(50) NOT NULL DEFAULT 'foxpro',
        `legacy_code_type` ENUM('SUPCODE', 'EMP_ID') NOT NULL,
        `legacy_code` VARCHAR(50) NOT NULL,
        `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
        `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_inst_source_codetype_code` (`institution_id`, `legacy_source`, `legacy_code_type`, `legacy_code`),
        KEY `idx_inst_staff` (`institution_id`, `staff_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($createAliasTableSql)) {
        error_log("Migration m078 Error creating payroll_staff_legacy_aliases: " . $conn->error);
        return false;
    }

    // 2. Add staff_id column to legacy_payroll_archive if missing
    $colCheck = $conn->query("SHOW COLUMNS FROM `legacy_payroll_archive` LIKE 'staff_id'");
    if ($colCheck && $colCheck->num_rows === 0) {
        $alterColSql = "ALTER TABLE `legacy_payroll_archive`
            ADD COLUMN `staff_id` INT(10) UNSIGNED DEFAULT NULL AFTER `institution_id`";
        if (!$conn->query($alterColSql)) {
            error_log("Migration m078 Error adding staff_id to legacy_payroll_archive: " . $conn->error);
            return false;
        }
    }

    // 3. Add idx_legacy_inst_staff_id index if missing
    $idxCheck = $conn->query("SHOW INDEX FROM `legacy_payroll_archive` WHERE Key_name = 'idx_legacy_inst_staff_id'");
    if ($idxCheck && $idxCheck->num_rows === 0) {
        $alterIdxSql = "ALTER TABLE `legacy_payroll_archive`
            ADD KEY `idx_legacy_inst_staff_id` (`institution_id`, `staff_id`)";
        if (!$conn->query($alterIdxSql)) {
            error_log("Migration m078 Error adding idx_legacy_inst_staff_id index: " . $conn->error);
            return false;
        }
    }

    return true;
};
