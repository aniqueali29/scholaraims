<?php
/** Durable holding register for real bank credits that cannot be posted immediately. */
return static function (mysqli $conn): bool {
    $sql = "CREATE TABLE IF NOT EXISTS fee_payment_suspense (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        bank_scroll_row_id INT UNSIGNED NOT NULL,
        external_reference VARCHAR(150) NOT NULL,
        amount DECIMAL(12,2) NOT NULL,
        original_paid_date DATE NOT NULL,
        status ENUM('pending','applied','refunded','credited') NOT NULL DEFAULT 'pending',
        target_invoice_id INT NULL,
        posted_payment_id INT NULL,
        ledger_posting_date DATE NULL,
        resolution_reason VARCHAR(500) NULL,
        created_by INT NULL,
        resolved_by INT NULL,
        resolved_at DATETIME NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_fee_suspense_row (institution_id, bank_scroll_row_id),
        KEY idx_fee_suspense_queue (institution_id, status, created_at),
        KEY idx_fee_suspense_payment (institution_id, posted_payment_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    if (!$conn->query($sql)) {
        throw new RuntimeException('m288 could not create the bank payment suspense register: ' . $conn->error);
    }
    return true;
};
