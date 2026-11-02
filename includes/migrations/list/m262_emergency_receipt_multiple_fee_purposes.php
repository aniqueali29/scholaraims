<?php

/** Allow one emergency voucher to preserve several handwritten fee purposes. */
return function (mysqli $conn): bool {
    $column = $conn->query("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='emergency_receipts' AND COLUMN_NAME='fee_purpose' LIMIT 1");
    $length = $column && $column->num_rows ? (int)$column->fetch_column() : 0;
    if ($length === 0) {
        if (!$conn->query("ALTER TABLE emergency_receipts ADD COLUMN fee_purpose VARCHAR(120) NULL AFTER notes")) {
            throw new RuntimeException('m262 could not add the emergency receipt fee-purpose field: ' . $conn->error);
        }
    } elseif ($length < 120 && !$conn->query("ALTER TABLE emergency_receipts MODIFY COLUMN fee_purpose VARCHAR(120) NULL")) {
        throw new RuntimeException('m262 could not widen the emergency receipt fee-purpose field: ' . $conn->error);
    }
    return true;
};
