<?php

/** Allow audited legacy-voucher evidence to attach directly to captured fee payments. */
return function (mysqli $conn): bool {
    $columns = $conn->query("SELECT COLUMN_NAME,IS_NULLABLE FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fee_collection_reconciliations'
          AND COLUMN_NAME IN ('student_credit_id','emergency_receipt_id')");
    $nullable = [];
    while ($columns && ($row = $columns->fetch_assoc())) $nullable[$row['COLUMN_NAME']] = $row['IS_NULLABLE'];
    if (($nullable['student_credit_id'] ?? '') !== 'YES' || ($nullable['emergency_receipt_id'] ?? '') !== 'YES') {
        if (!$conn->query("ALTER TABLE fee_collection_reconciliations
            MODIFY student_credit_id BIGINT UNSIGNED NULL,
            MODIFY emergency_receipt_id BIGINT UNSIGNED NULL")) {
            throw new RuntimeException('m269 could not generalize collection-source ownership: ' . $conn->error);
        }
    }

    if (!$conn->query("CREATE TABLE IF NOT EXISTS fee_collection_reconciliation_payments (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        reconciliation_id BIGINT UNSIGNED NOT NULL,
        fee_payment_id INT NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_collection_reconciliation_payment (institution_id,fee_payment_id),
        KEY idx_collection_reconciliation_payment_parent (institution_id,reconciliation_id),
        CONSTRAINT fk_collection_reconciliation_payment_parent FOREIGN KEY (reconciliation_id) REFERENCES fee_collection_reconciliations(id) ON DELETE RESTRICT,
        CONSTRAINT fk_collection_reconciliation_payment_record FOREIGN KEY (fee_payment_id) REFERENCES fee_payments(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")) {
        throw new RuntimeException('m269 could not create collection-source payment links: ' . $conn->error);
    }
    return true;
};
