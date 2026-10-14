<?php
/**
 * Migration: m094_lifecycle_transfer_fee_settings
 * Adds configurable shift and technology transfer fee columns to institutions table.
 * ScholarAIMS Modular Architecture
 */

return function(mysqli $conn): bool {
    // 1. Check & add lifecycle_shift_transfer_fee
    $colShift = $conn->query("SHOW COLUMNS FROM institutions LIKE 'lifecycle_shift_transfer_fee'");
    if (!$colShift) {
        return false;
    }
    if ($colShift->num_rows === 0) {
        if (!$conn->query("ALTER TABLE institutions ADD COLUMN lifecycle_shift_transfer_fee DECIMAL(10,2) NOT NULL DEFAULT 3000.00 AFTER registration_fee")) {
            return false;
        }
    }

    // 2. Check & add lifecycle_technology_transfer_fee
    $colTech = $conn->query("SHOW COLUMNS FROM institutions LIKE 'lifecycle_technology_transfer_fee'");
    if (!$colTech) {
        return false;
    }
    if ($colTech->num_rows === 0) {
        if (!$conn->query("ALTER TABLE institutions ADD COLUMN lifecycle_technology_transfer_fee DECIMAL(10,2) NOT NULL DEFAULT 3000.00 AFTER lifecycle_shift_transfer_fee")) {
            return false;
        }
    }

    return true;
};
