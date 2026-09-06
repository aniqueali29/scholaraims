<?php
/**
 * Migration: m044_roll_number_code_maps
 * Adds institution-configurable roll-number code maps and old-roll templates.
 */

return function(mysqli $conn): bool {
    $columns = [
        'default_program_code' => "ALTER TABLE `roll_number_configurations` ADD COLUMN `default_program_code` VARCHAR(20) NOT NULL DEFAULT 'GEN' AFTER `format_template`",
        'shift_code_map' => "ALTER TABLE `roll_number_configurations` ADD COLUMN `shift_code_map` TEXT NULL AFTER `default_program_code`",
        'admission_type_code_map' => "ALTER TABLE `roll_number_configurations` ADD COLUMN `admission_type_code_map` TEXT NULL AFTER `shift_code_map`",
        'class_code_map' => "ALTER TABLE `roll_number_configurations` ADD COLUMN `class_code_map` TEXT NULL AFTER `admission_type_code_map`",
        'old_roll_template' => "ALTER TABLE `roll_number_configurations` ADD COLUMN `old_roll_template` VARCHAR(255) NOT NULL DEFAULT '{YEAR_2}-{TECH_CODE2}T-{SEQ}' AFTER `class_code_map`",
        'old_roll_template_direct' => "ALTER TABLE `roll_number_configurations` ADD COLUMN `old_roll_template_direct` VARCHAR(255) NOT NULL DEFAULT '{YEAR_2}-{TECH_CODE2}T-II-{SEQ}' AFTER `old_roll_template`",
    ];

    foreach ($columns as $column => $sql) {
        $exists = $conn->query("SHOW COLUMNS FROM `roll_number_configurations` LIKE '$column'");
        if ($exists && $exists->num_rows === 0 && !$conn->query($sql)) {
            return false;
        }
    }

    return true;
};
