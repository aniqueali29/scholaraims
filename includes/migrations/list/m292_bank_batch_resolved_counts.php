<?php

/** Keep bank batch lifecycle counters exhaustive after suspense dispositions. */
return static function (mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM fee_bank_scroll_batches LIKE 'resolved_rows'");
    if (!$column || $column->num_rows === 0) {
        if (!$conn->query("ALTER TABLE fee_bank_scroll_batches ADD resolved_rows INT UNSIGNED NOT NULL DEFAULT 0 AFTER posted_rows")) {
            throw new RuntimeException('m292 could not add resolved bank-row counts: ' . $conn->error);
        }
    }
    if (!$conn->query("UPDATE fee_bank_scroll_batches b SET resolved_rows=(
        SELECT COUNT(*) FROM fee_bank_scroll_rows r
        WHERE r.institution_id=b.institution_id AND r.batch_id=b.id AND r.match_status='resolved'
    )")) {
        throw new RuntimeException('m292 could not backfill resolved bank-row counts: ' . $conn->error);
    }
    return true;
};
