<?php
/**
 * Add institution-level challan print settings.
 */
return function(mysqli $conn): bool {
    $columns = [
        "ALTER TABLE `institutions` ADD COLUMN IF NOT EXISTS `challan_copy_labels` TEXT NULL AFTER `challan_instructions`",
        "ALTER TABLE `institutions` ADD COLUMN IF NOT EXISTS `challan_line_padding` TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER `challan_copy_labels`",
    ];

    foreach ($columns as $sql) {
        if (!$conn->query($sql)) {
            throw new Exception('Failed to update challan print settings: ' . $conn->error);
        }
    }

    return true;
};
