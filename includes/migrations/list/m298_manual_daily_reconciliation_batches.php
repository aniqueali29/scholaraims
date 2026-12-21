<?php

/** Group manual bank entries into one open bank/day batch and support audited day closure. */
return static function (mysqli $conn): bool {
    $columns = [
        'batch_kind' => "ALTER TABLE fee_bank_scroll_batches ADD COLUMN batch_kind ENUM('statement','manual_daily') NOT NULL DEFAULT 'statement' AFTER statement_date",
        'open_group_key' => "ALTER TABLE fee_bank_scroll_batches ADD COLUMN open_group_key CHAR(64) NULL AFTER batch_kind",
        'closed_at' => "ALTER TABLE fee_bank_scroll_batches ADD COLUMN closed_at DATETIME NULL AFTER resolved_rows",
        'closed_by' => "ALTER TABLE fee_bank_scroll_batches ADD COLUMN closed_by INT NULL AFTER closed_at",
    ];
    foreach ($columns as $column => $sql) {
        $escaped = $conn->real_escape_string($column);
        $exists = $conn->query("SHOW COLUMNS FROM fee_bank_scroll_batches LIKE '{$escaped}'");
        if (!$exists || !$exists->fetch_assoc()) {
            if (!$conn->query($sql)) {
                throw new RuntimeException("m298 could not add {$column}: " . $conn->error);
            }
        }
    }

    $index = $conn->query("SHOW INDEX FROM fee_bank_scroll_batches WHERE Key_name='uq_bank_manual_open_group'");
    if (!$index || !$index->fetch_assoc()) {
        if (!$conn->query('ALTER TABLE fee_bank_scroll_batches ADD UNIQUE KEY uq_bank_manual_open_group (institution_id, open_group_key)')) {
            throw new RuntimeException('m298 could not add the open daily batch constraint: ' . $conn->error);
        }
    }
    return true;
};
