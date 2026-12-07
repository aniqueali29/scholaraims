<?php

return function (mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM fee_exemptions LIKE 'adjustment_mode'");
    $definition = $column ? $column->fetch_assoc() : null;
    if (!$definition) throw new RuntimeException('m310 could not inspect fee_exemptions.adjustment_mode.');
    if (strpos((string)$definition['Type'], "'paid_mixed_first_month'") === false
        && !$conn->query("ALTER TABLE fee_exemptions MODIFY adjustment_mode ENUM('standard','paid_advance_two_months','paid_mixed_three_months','paid_mixed_first_month','future_amendment','settled_reversal','paid_lump_sum_10') NOT NULL DEFAULT 'standard'")) {
        throw new RuntimeException('m310 could not add the paid mixed first-month correction mode: ' . $conn->error);
    }
    return true;
};
