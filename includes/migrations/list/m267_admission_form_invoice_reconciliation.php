<?php

/** Explicitly link an authoritative admission-form voucher to a superseded legacy invoice. */
return function (mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM admission_form_vouchers LIKE 'superseded_fee_invoice_id'");
    if (!$column || $column->num_rows === 0) {
        if (!$conn->query("ALTER TABLE admission_form_vouchers
            ADD COLUMN superseded_fee_invoice_id INT NULL AFTER fee_verified,
            ADD UNIQUE KEY uq_afv_superseded_invoice (institution_id, superseded_fee_invoice_id),
            ADD CONSTRAINT fk_afv_superseded_invoice FOREIGN KEY (superseded_fee_invoice_id) REFERENCES fee_invoices(id) ON DELETE RESTRICT")) {
            throw new RuntimeException('m267 could not add the admission-form invoice reconciliation link: ' . $conn->error);
        }
    }
    return true;
};
