<?php

/** Permit one bank credit to have multiple audited financial dispositions. */
return static function (mysqli $conn): bool {
    $resolution=$conn->query("SHOW COLUMNS FROM fee_payment_suspense LIKE 'resolution_type'")->fetch_assoc();
    if ($resolution && !str_contains((string)$resolution['Type'], "'split'")) {
        if (!$conn->query("ALTER TABLE fee_payment_suspense MODIFY resolution_type ENUM('invoice','existing_payment','student_credit','split','refund','rejected') NULL")) throw new RuntimeException('m297 could not add split resolution: '.$conn->error);
    }
    $sql="CREATE TABLE IF NOT EXISTS fee_bank_scroll_allocations (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        bank_scroll_row_id INT UNSIGNED NOT NULL,
        allocation_type ENUM('payment','student_credit','refund','rejected') NOT NULL,
        amount DECIMAL(12,2) NOT NULL,
        payment_id INT NULL,
        student_credit_id BIGINT UNSIGNED NULL,
        notes VARCHAR(500) NULL,
        created_by INT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_bank_row_payment_allocation (institution_id,bank_scroll_row_id,payment_id),
        UNIQUE KEY uq_bank_row_credit_allocation (institution_id,bank_scroll_row_id,student_credit_id),
        KEY idx_bank_row_allocations (institution_id,bank_scroll_row_id,allocation_type)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    if(!$conn->query($sql)) throw new RuntimeException('m297 could not create bank allocations: '.$conn->error);
    return true;
};
