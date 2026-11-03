<?php

/** Allow one historical admission credit transfer to settle multiple readmission invoices. */
return function (mysqli $conn): bool {
    if (!$conn->query("CREATE TABLE IF NOT EXISTS student_admission_credit_transfer_allocations (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        transfer_id BIGINT UNSIGNED NOT NULL,
        target_invoice_id INT NOT NULL,
        amount DECIMAL(12,2) NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_admission_credit_allocation (institution_id, transfer_id, target_invoice_id),
        KEY idx_admission_credit_allocation_invoice (institution_id, target_invoice_id),
        CONSTRAINT fk_admission_credit_allocation_transfer FOREIGN KEY (transfer_id) REFERENCES student_admission_credit_transfers(id) ON DELETE RESTRICT,
        CONSTRAINT fk_admission_credit_allocation_invoice FOREIGN KEY (target_invoice_id) REFERENCES fee_invoices(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")) {
        throw new RuntimeException('m266 could not create admission credit transfer allocations: ' . $conn->error);
    }

    if (!$conn->query("INSERT IGNORE INTO student_admission_credit_transfer_allocations (institution_id,transfer_id,target_invoice_id,amount)
        SELECT institution_id,id,target_invoice_id,amount FROM student_admission_credit_transfers")) {
        throw new RuntimeException('m266 could not backfill admission credit transfer allocations: ' . $conn->error);
    }
    return true;
};
