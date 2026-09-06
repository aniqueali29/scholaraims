<?php
/**
 * Migration: m041_customizable_roll_numbering_and_lateral_entry
 * Implements Customizable Roll Numbering Patterns, Atomic Sequences,
 * Configurable program/discipline codes and Direct 2nd Year Lateral Admission fields.
 * ScholarAIMS Modular Architecture.
 */

return function(mysqli $conn): bool {
    // 1. Table: roll_number_configurations
    $sqlConfig = "CREATE TABLE IF NOT EXISTS `roll_number_configurations` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `institution_id` INT UNSIGNED NOT NULL,
        `name` VARCHAR(100) NOT NULL DEFAULT 'Default Pattern',
        `is_default` TINYINT(1) DEFAULT 1,
        `format_template` VARCHAR(255) NOT NULL DEFAULT '{YEAR_2}-{PROGRAM_CODE}-{TECH_CODE}-{SHIFT_CODE}-{TYPE_CODE}-{SEQ}',
        `default_program_code` VARCHAR(20) NOT NULL DEFAULT 'GEN',
        `shift_code_map` TEXT NULL,
        `admission_type_code_map` TEXT NULL,
        `class_code_map` TEXT NULL,
        `old_roll_template` VARCHAR(255) NOT NULL DEFAULT '{YEAR_2}-{TECH_CODE2}T-{SEQ}',
        `old_roll_template_direct` VARCHAR(255) NOT NULL DEFAULT '{YEAR_2}-{TECH_CODE2}T-II-{SEQ}',
        `reset_scope` ENUM('institution', 'session', 'program_session', 'tech_shift_session') DEFAULT 'tech_shift_session',
        `seq_padding` INT UNSIGNED DEFAULT 1,
        `starting_seq` INT UNSIGNED DEFAULT 1,
        `allow_manual_override` TINYINT(1) DEFAULT 1,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX `idx_inst` (`institution_id`),
        INDEX `idx_inst_def` (`institution_id`, `is_default`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sqlConfig)) {
        error_log("m041: Failed to create roll_number_configurations: " . $conn->error);
        return false;
    }

    // 2. Table: roll_number_sequences
    $sqlSeq = "CREATE TABLE IF NOT EXISTS `roll_number_sequences` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `institution_id` INT UNSIGNED NOT NULL,
        `config_id` INT UNSIGNED NOT NULL,
        `scope_key` VARCHAR(100) NOT NULL,
        `current_seq` INT UNSIGNED NOT NULL DEFAULT 0,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY `uk_inst_config_scope` (`institution_id`, `config_id`, `scope_key`),
        INDEX `idx_inst` (`institution_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sqlSeq)) {
        error_log("m041: Failed to create roll_number_sequences: " . $conn->error);
        return false;
    }

    // 3. Update technologies table: add `code` column if missing
    $colCheckTech = $conn->query("SHOW COLUMNS FROM `technologies` LIKE 'code'");
    if ($colCheckTech && $colCheckTech->num_rows === 0) {
        $sqlAlterTech = "ALTER TABLE `technologies` ADD COLUMN `code` VARCHAR(20) NULL AFTER `name`";
        if (!$conn->query($sqlAlterTech)) {
            error_log("m041: Failed to add code to technologies: " . $conn->error);
            return false;
        }
    }

    // Seed standard technology codes if they are empty
    $techMappings = [
        'Mechanical' => 'MEC',
        'Electrical' => 'ELT',
        'Civil'      => 'CVL',
        'Computer'   => 'CIT',
        'C I T'      => 'CIT',
        'CIT'        => 'CIT',
        'Software'   => 'SOF',
        'R A C T'    => 'RAC',
        'RAC'        => 'RAC',
        'Refrigeration' => 'RAC',
        'Electronics'=> 'ET',
        'Chemical'   => 'CH',
        'Automobile' => 'AU',
        'Auto'       => 'AU'
    ];

    foreach ($techMappings as $nameKeyword => $code) {
        $stmt = $conn->prepare("UPDATE `technologies` SET `code` = ? WHERE (`code` IS NULL OR `code` = '') AND `name` LIKE ?");
        if ($stmt) {
            $pattern = '%' . $nameKeyword . '%';
            $stmt->bind_param("ss", $code, $pattern);
            $stmt->execute();
            $stmt->close();
        }
    }

    // 4. Update students table
    // A. Expand roll_no to VARCHAR(64)
    $conn->query("ALTER TABLE `students` MODIFY COLUMN `roll_no` VARCHAR(64) NOT NULL");

    // B. Add old_roll_no if missing
    $colCheckOldRoll = $conn->query("SHOW COLUMNS FROM `students` LIKE 'old_roll_no'");
    if ($colCheckOldRoll && $colCheckOldRoll->num_rows === 0) {
        $conn->query("ALTER TABLE `students` ADD COLUMN `old_roll_no` VARCHAR(64) NULL AFTER `roll_no`");
    }

    // C. Add admission_type if missing
    $colCheckAdmType = $conn->query("SHOW COLUMNS FROM `students` LIKE 'admission_type'");
    if ($colCheckAdmType && $colCheckAdmType->num_rows === 0) {
        $conn->query("ALTER TABLE `students` ADD COLUMN `admission_type` ENUM('regular', 'direct_2nd_year', 'transfer', 'readmission') DEFAULT 'regular' AFTER `enrollment_date`");
    }

    // D. Add shift if missing
    $colCheckShift = $conn->query("SHOW COLUMNS FROM `students` LIKE 'shift'");
    if ($colCheckShift && $colCheckShift->num_rows === 0) {
        $conn->query("ALTER TABLE `students` ADD COLUMN `shift` ENUM('Morning', 'Evening', 'Weekend') DEFAULT 'Morning' AFTER `admission_type`");
    }

    // 5. Seed default configuration for each institution if none exists
    $instRes = $conn->query("SELECT id FROM `institutions`");
    if ($instRes) {
        while ($instRow = $instRes->fetch_assoc()) {
            $iId = (int)$instRow['id'];
            $chkConfig = $conn->query("SELECT id FROM `roll_number_configurations` WHERE `institution_id` = $iId LIMIT 1");
            if ($chkConfig && $chkConfig->num_rows === 0) {
                $seedStmt = $conn->prepare("INSERT INTO `roll_number_configurations` 
                    (`institution_id`, `name`, `is_default`, `format_template`, `default_program_code`, `shift_code_map`, `admission_type_code_map`, `class_code_map`, `old_roll_template`, `old_roll_template_direct`, `reset_scope`, `seq_padding`, `starting_seq`, `allow_manual_override`)
                    VALUES (?, 'Technical Institute Pattern', 1, '{YEAR_2}-{PROGRAM_CODE}-{TECH_CODE}-{SHIFT_CODE}-{TYPE_CODE}-{SEQ}', 'GEN', '{\"morning\":\"M\",\"evening\":\"E\",\"weekend\":\"W\"}', '{\"regular\":\"R\",\"direct_2nd_year\":\"D\",\"transfer\":\"T\",\"readmission\":\"A\"}', '{\"1st Year\":\"1\",\"2nd Year\":\"2\",\"3rd Year\":\"3\"}', '{YEAR_2}-{TECH_CODE2}T-{SEQ}', '{YEAR_2}-{TECH_CODE2}T-II-{SEQ}', 'tech_shift_session', 1, 1, 1)");
                if ($seedStmt) {
                    $seedStmt->bind_param("i", $iId);
                    $seedStmt->execute();
                    $seedStmt->close();
                }
            }
        }
    }

    return true;
};
