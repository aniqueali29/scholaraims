<?php

/** Verify admission-form bank slips without unlocking admission before real bank evidence. */
return static function (mysqli $conn): bool {
    if (!$conn->query("CREATE TABLE IF NOT EXISTS admission_form_bank_claims (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        session_id INT NULL,
        voucher_id INT UNSIGNED NOT NULL,
        claimed_amount DECIMAL(12,2) NOT NULL,
        payment_method VARCHAR(50) NOT NULL,
        deposit_reference VARCHAR(100) NOT NULL,
        reference_key VARCHAR(100) NOT NULL,
        claim_date DATE NOT NULL,
        status ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
        bank_scroll_row_id INT UNSIGNED NULL,
        request_key VARCHAR(96) NULL,
        notes VARCHAR(500) NULL,
        resolution_reason VARCHAR(500) NULL,
        created_by INT NULL,
        resolved_by INT NULL,
        resolved_at DATETIME NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_form_bank_claim_request (institution_id,request_key),
        UNIQUE KEY uq_form_bank_claim_row (institution_id,bank_scroll_row_id),
        KEY idx_form_bank_claim_queue (institution_id,status,claim_date),
        KEY idx_form_bank_claim_voucher (institution_id,voucher_id,status),
        KEY idx_form_bank_claim_reference (institution_id,reference_key,claim_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")) {
        throw new RuntimeException('m301 could not create admission form bank claims: ' . $conn->error);
    }
    $column = $conn->query("SHOW COLUMNS FROM fee_bank_scroll_rows LIKE 'matched_admission_form_voucher_id'");
    if ($column && $column->num_rows === 0
        && !$conn->query('ALTER TABLE fee_bank_scroll_rows ADD matched_admission_form_voucher_id INT UNSIGNED NULL AFTER matched_invoice_id, ADD KEY idx_bank_row_form_voucher (institution_id,matched_admission_form_voucher_id)')) {
        throw new RuntimeException('m301 could not link bank rows to admission form vouchers: ' . $conn->error);
    }
    return true;
};
