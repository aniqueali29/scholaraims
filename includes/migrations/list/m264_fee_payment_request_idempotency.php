<?php

/** Prevent retried browser submissions from recording the same fee payment twice. */
return function (mysqli $conn): bool {
    $column = $conn->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fee_payments' AND COLUMN_NAME='request_key' LIMIT 1");
    if (!$column || $column->num_rows === 0) {
        if (!$conn->query("ALTER TABLE fee_payments ADD COLUMN request_key VARCHAR(96) NULL AFTER transaction_ref")) {
            throw new RuntimeException('m264 could not add the fee-payment request key: ' . $conn->error);
        }
    }

    $index = $conn->query("SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fee_payments' AND INDEX_NAME='uq_fee_payment_request_key' LIMIT 1");
    if (!$index || $index->num_rows === 0) {
        if (!$conn->query('ALTER TABLE fee_payments ADD UNIQUE INDEX uq_fee_payment_request_key (institution_id, request_key)')) {
            throw new RuntimeException('m264 could not add the fee-payment request-key constraint: ' . $conn->error);
        }
    }
    return true;
};
