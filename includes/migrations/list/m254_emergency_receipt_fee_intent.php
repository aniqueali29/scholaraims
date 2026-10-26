<?php

/** Preserve the handwritten fee purpose and operator-confirmed official target. */
return function (mysqli $conn): bool {
    $column = $conn->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='emergency_receipts' AND COLUMN_NAME='fee_purpose' LIMIT 1");
    if (!$column || $column->num_rows === 0) {
        if (!$conn->query("ALTER TABLE emergency_receipts
            ADD COLUMN fee_purpose VARCHAR(40) NULL AFTER notes,
            ADD COLUMN handwritten_fee_description VARCHAR(255) NULL AFTER fee_purpose,
            ADD COLUMN target_kind ENUM('invoice','assignment','unapplied') NULL AFTER handwritten_fee_description,
            ADD COLUMN target_id INT NULL AFTER target_kind,
            ADD KEY idx_emergency_receipt_target (institution_id,target_kind,target_id)")) {
            throw new RuntimeException('m254 could not add emergency receipt fee intent: ' . $conn->error);
        }
    }
    return true;
};
