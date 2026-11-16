<?php

return function (mysqli $conn): bool {
    $mode = $conn->query("SHOW COLUMNS FROM fee_exemptions LIKE 'adjustment_mode'")->fetch_assoc();
    if ($mode && !str_contains((string)$mode['Type'], "'settled_reversal'")) {
        if (!$conn->query("ALTER TABLE fee_exemptions MODIFY adjustment_mode ENUM('standard','paid_advance_two_months','paid_mixed_three_months','future_amendment','settled_reversal') NOT NULL DEFAULT 'standard'")) {
            throw new RuntimeException('m281 could not add settled concession reversal: ' . $conn->error);
        }
    }
    return true;
};
