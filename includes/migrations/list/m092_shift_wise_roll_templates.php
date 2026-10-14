<?php
/**
 * Migration: m092_shift_wise_roll_templates
 * Adds optional shift-specific roll number templates.
 */

return function(mysqli $conn): bool {
    $exists = $conn->query("SHOW COLUMNS FROM `roll_number_configurations` LIKE 'shift_template_map'");
    if ($exists && $exists->num_rows === 0) {
        return (bool)$conn->query("ALTER TABLE `roll_number_configurations` ADD COLUMN `shift_template_map` TEXT NULL AFTER `format_template`");
    }

    return true;
};
