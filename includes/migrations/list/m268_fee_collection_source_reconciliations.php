<?php

/** Preserve immutable fee allocations while recording the real paper vouchers behind them. */
return function (mysqli $conn): bool {
    if (!$conn->query("CREATE TABLE IF NOT EXISTS fee_collection_reconciliations (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        student_credit_id BIGINT UNSIGNED NOT NULL,
        emergency_receipt_id BIGINT UNSIGNED NOT NULL,
        student_id INT NOT NULL,
        session_id INT NULL,
        original_amount DECIMAL(12,2) NOT NULL,
        reason VARCHAR(500) NOT NULL,
        created_by INT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_collection_reconciliation_credit (institution_id, student_credit_id),
        UNIQUE KEY uq_collection_reconciliation_receipt (institution_id, emergency_receipt_id),
        KEY idx_collection_reconciliation_student (institution_id, student_id, session_id),
        CONSTRAINT fk_collection_reconciliation_credit FOREIGN KEY (student_credit_id) REFERENCES student_fee_credits(id) ON DELETE RESTRICT,
        CONSTRAINT fk_collection_reconciliation_receipt FOREIGN KEY (emergency_receipt_id) REFERENCES emergency_receipts(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")) {
        throw new RuntimeException('m268 could not create fee collection reconciliations: ' . $conn->error);
    }

    if (!$conn->query("CREATE TABLE IF NOT EXISTS fee_collection_reconciliation_lines (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        reconciliation_id BIGINT UNSIGNED NOT NULL,
        source_kind ENUM('emergency_voucher','local_voucher') NOT NULL,
        reference_no VARCHAR(100) NOT NULL,
        amount DECIMAL(12,2) NOT NULL,
        received_date DATE NOT NULL,
        sort_order TINYINT UNSIGNED NOT NULL DEFAULT 1,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_collection_reconciliation_reference (institution_id, reconciliation_id, reference_no),
        KEY idx_collection_reconciliation_line_date (institution_id, received_date),
        CONSTRAINT fk_collection_reconciliation_line_parent FOREIGN KEY (reconciliation_id) REFERENCES fee_collection_reconciliations(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")) {
        throw new RuntimeException('m268 could not create fee collection reconciliation lines: ' . $conn->error);
    }
    return true;
};
