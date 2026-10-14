<?php
/**
 * Migration: m063_neutral_roll_number_default_labels
 * Neutralizes old system-seeded roll number labels/templates so customer portals
 * do not ship with a specific institute category baked into defaults.
 */

return function(mysqli $conn): bool {
    $updates = [
        ["UPDATE `roll_number_configurations` SET `name` = 'Program Code Pattern' WHERE `name` = 'Technical Institute Pattern'"],
        ["UPDATE `roll_number_configurations` SET `name` = 'Short Code Pattern' WHERE `name` = 'Legacy Abbreviated Pattern'"],
        ["UPDATE `roll_number_configurations` SET `old_roll_template` = '{YEAR_2}-{TECH_CODE2}-{SEQ}' WHERE `old_roll_template` = '{YEAR_2}-{TECH_CODE2}T-{SEQ}'"],
        ["UPDATE `roll_number_configurations` SET `old_roll_template_direct` = '{YEAR_2}-{TECH_CODE2}-D-{SEQ}' WHERE `old_roll_template_direct` = '{YEAR_2}-{TECH_CODE2}T-II-{SEQ}'"],
    ];

    foreach ($updates as [$sql]) {
        if (!$conn->query($sql)) {
            error_log('m063: Failed to neutralize roll number defaults: ' . $conn->error);
            return false;
        }
    }

    return true;
};
