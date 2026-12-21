<?php

/** Keep operator-presented deposit slips outside the ledger until bank verification. */
return static function (mysqli $conn): bool {
    $sql = "CREATE TABLE IF NOT EXISTS fee_bank_deposit_claims (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        session_id INT NULL,
        invoice_id INT NOT NULL,
        student_id INT NOT NULL,
        claimed_amount DECIMAL(12,2) NOT NULL,
        verified_amount DECIMAL(12,2) NULL,
        difference_amount DECIMAL(12,2) NULL,
        payment_method VARCHAR(50) NOT NULL,
        deposit_reference VARCHAR(100) NOT NULL,
        reference_key VARCHAR(100) NOT NULL,
        claim_date DATE NOT NULL,
        status ENUM('pending','verified','short','excess','rejected') NOT NULL DEFAULT 'pending',
        bank_scroll_row_id INT UNSIGNED NULL,
        posted_payment_id INT NULL,
        request_key VARCHAR(96) NULL,
        notes VARCHAR(500) NULL,
        resolution_reason VARCHAR(500) NULL,
        created_by INT NULL,
        resolved_by INT NULL,
        resolved_at DATETIME NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_bank_claim_request (institution_id,request_key),
        UNIQUE KEY uq_bank_claim_row (institution_id,bank_scroll_row_id),
        KEY idx_bank_claim_queue (institution_id,status,claim_date),
        KEY idx_bank_claim_invoice (institution_id,invoice_id,status),
        KEY idx_bank_claim_reference (institution_id,reference_key,claim_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    if (!$conn->query($sql)) {
        throw new RuntimeException('m296 could not create bank deposit claims: ' . $conn->error);
    }
    return true;
};
