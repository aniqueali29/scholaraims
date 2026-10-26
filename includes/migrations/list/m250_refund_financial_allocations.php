<?php

/** Immutable links from a refund to the captured payments/invoices it reverses. */
return function (mysqli $conn): bool {
    if (!$conn->query("CREATE TABLE IF NOT EXISTS student_admission_refund_allocations (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        refund_id INT NOT NULL,
        payment_id INT NOT NULL,
        invoice_id INT NOT NULL,
        amount DECIMAL(12,2) NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_refund_payment_allocation (institution_id, refund_id, payment_id),
        KEY idx_refund_allocation_payment (institution_id, payment_id),
        KEY idx_refund_allocation_invoice (institution_id, invoice_id),
        CONSTRAINT fk_refund_allocation_refund FOREIGN KEY (refund_id) REFERENCES student_admission_refunds (id) ON DELETE RESTRICT,
        CONSTRAINT fk_refund_allocation_payment FOREIGN KEY (payment_id) REFERENCES fee_payments (id) ON DELETE RESTRICT,
        CONSTRAINT fk_refund_allocation_invoice FOREIGN KEY (invoice_id) REFERENCES fee_invoices (id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")) {
        throw new RuntimeException('m250 could not create refund allocations: ' . $conn->error);
    }
    return true;
};
