<?php
/**
 * Add institution-level challan serial pattern.
 */
return function(mysqli $conn): bool {
    if (!$conn->query("ALTER TABLE `institutions` ADD COLUMN IF NOT EXISTS `challan_serial_pattern` VARCHAR(120) NULL AFTER `challan_line_padding`")) {
        throw new Exception('Failed to add challan serial pattern: ' . $conn->error);
    }

    return true;
};
