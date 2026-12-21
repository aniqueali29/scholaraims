<?php
/** Preserve external payment references and normalize legacy bank-scroll duplicate checks. */
return static function (mysqli $conn): bool {
    $paymentColumn = $conn->query("SHOW COLUMNS FROM fee_payments LIKE 'external_reference'");
    if ($paymentColumn && $paymentColumn->num_rows === 0
        && !$conn->query("ALTER TABLE fee_payments ADD COLUMN external_reference VARCHAR(150) NULL AFTER transaction_ref")) {
        throw new RuntimeException('m287 could not add the external payment reference: ' . $conn->error);
    }

    $rowColumn = $conn->query("SHOW COLUMNS FROM fee_bank_scroll_rows LIKE 'reference_key'");
    if ($rowColumn && $rowColumn->num_rows === 0
        && !$conn->query("ALTER TABLE fee_bank_scroll_rows ADD COLUMN reference_key VARCHAR(100) NULL AFTER reference_no")) {
        throw new RuntimeException('m287 could not add the normalized bank reference: ' . $conn->error);
    }

    $indexes = [];
    $indexRows = $conn->query('SHOW INDEX FROM fee_bank_scroll_rows');
    while ($indexRows && ($row = $indexRows->fetch_assoc())) {
        $indexes[(string)$row['Key_name']] = true;
    }
    if (!isset($indexes['idx_inst_reference_key'])
        && !$conn->query('ALTER TABLE fee_bank_scroll_rows ADD KEY idx_inst_reference_key (institution_id, reference_key, paid_amount, paid_date)')) {
        throw new RuntimeException('m287 could not index normalized bank references: ' . $conn->error);
    }

    return true;
};
