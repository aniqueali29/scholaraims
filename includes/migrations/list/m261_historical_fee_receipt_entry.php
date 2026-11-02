<?php

/** Allow an institution to import historical fee receipts with a safely backdated invoice issue date. */
return function (mysqli $conn): bool {
    $column = $conn->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='global_attendance_settings' AND COLUMN_NAME='allow_historical_fee_receipts' LIMIT 1");
    if (!$column || $column->num_rows === 0) {
        if (!$conn->query("ALTER TABLE global_attendance_settings ADD COLUMN allow_historical_fee_receipts TINYINT(1) NOT NULL DEFAULT 0 AFTER invoice_due_days")) {
            throw new RuntimeException('m261 could not add the historical fee receipt setting: ' . $conn->error);
        }
    }
    return true;
};
