<?php

return function (mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM fee_exemptions LIKE 'adjustment_mode'");
    $definition = $column ? $column->fetch_assoc() : null;
    if (!$definition) throw new RuntimeException('m278 requires the existing concession adjustment mode.');
    if (strpos((string)$definition['Type'], "'paid_mixed_three_months'") === false) {
        if (!$conn->query("ALTER TABLE fee_exemptions MODIFY COLUMN adjustment_mode ENUM('standard','paid_advance_two_months','paid_mixed_three_months') NOT NULL DEFAULT 'standard'")) {
            throw new RuntimeException('m278 could not extend the concession adjustment mode: ' . $conn->error);
        }
    }
    return true;
};
