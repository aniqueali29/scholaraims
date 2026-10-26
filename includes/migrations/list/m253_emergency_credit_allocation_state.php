<?php

/** Persist the second stage of emergency cash reconciliation for safe operational retry. */
return function (mysqli $conn): bool {
    $column = $conn->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='student_fee_credits' AND COLUMN_NAME='allocation_state' LIMIT 1");
    if (!$column || $column->num_rows === 0) {
        if (!$conn->query("ALTER TABLE student_fee_credits
            ADD COLUMN allocation_state ENUM('pending','applied','attention') NOT NULL DEFAULT 'pending' AFTER status,
            ADD COLUMN allocation_message VARCHAR(500) NULL AFTER allocation_state,
            ADD COLUMN allocation_attempted_at DATETIME NULL AFTER allocation_message,
            ADD KEY idx_credit_allocation_state (institution_id,allocation_state,status)")) {
            throw new RuntimeException('m253 could not add emergency credit allocation state: ' . $conn->error);
        }
    }
    return true;
};
