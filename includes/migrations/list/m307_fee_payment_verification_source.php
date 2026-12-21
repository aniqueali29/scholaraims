<?php

/** Distinguish intentional direct confirmations from legacy unverified bank captures. */
return static function (mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM fee_payments LIKE 'verification_source'");
    if ($column && $column->num_rows === 0
        && !$conn->query("ALTER TABLE fee_payments ADD verification_source VARCHAR(40) NOT NULL DEFAULT 'manual_collection' AFTER external_reference")) {
        throw new RuntimeException('m307 could not add the fee-payment verification source: ' . $conn->error);
    }

    if (!$conn->query("UPDATE fee_payments SET verification_source='provider_confirmation' WHERE payment_method='online_gateway' AND verification_source='manual_collection'")) {
        throw new RuntimeException('m307 could not classify existing provider payments: ' . $conn->error);
    }
    if (!$conn->query("UPDATE fee_payments p JOIN fee_bank_scroll_rows br ON br.institution_id=p.institution_id AND br.posted_payment_id=p.id SET p.verification_source='bank_reconciliation' WHERE p.verification_source='manual_collection'")) {
        throw new RuntimeException('m307 could not classify existing reconciled payments: ' . $conn->error);
    }
    if (!$conn->query("UPDATE fee_payments SET verification_source='student_credit' WHERE payment_method='student_credit' AND verification_source='manual_collection'")) {
        throw new RuntimeException('m307 could not classify existing student-credit payments: ' . $conn->error);
    }

    $index = $conn->query("SHOW INDEX FROM fee_payments WHERE Key_name='idx_fee_payment_verification_source'");
    if ($index && $index->num_rows === 0
        && !$conn->query('ALTER TABLE fee_payments ADD KEY idx_fee_payment_verification_source (institution_id,verification_source,status)')) {
        throw new RuntimeException('m307 could not index the fee-payment verification source: ' . $conn->error);
    }
    return true;
};
