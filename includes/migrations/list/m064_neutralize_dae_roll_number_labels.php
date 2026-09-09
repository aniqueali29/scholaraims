<?php
/**
 * Migration: m064_neutralize_dae_roll_number_labels
 * Removes old institute-specific labels from saved roll number configurations.
 */

return function(mysqli $conn): bool {
    $sql = "UPDATE `roll_number_configurations`
            SET `name` = 'Program Code Pattern'
            WHERE `name` = 'DAE Polytechnic Pattern'";

    if (!$conn->query($sql)) {
        error_log('m064: Failed to neutralize DAE roll number label: ' . $conn->error);
        return false;
    }

    return true;
};
