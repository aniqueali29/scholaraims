<?php

/** Preserve audited, non-cash movement of paid admission credit into a linked readmission. */
return function (mysqli $conn): bool {
    if (!$conn->query("CREATE TABLE IF NOT EXISTS student_admission_credit_transfers (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        student_id INT NOT NULL,
        source_admission_id INT NOT NULL,
        target_admission_id INT NOT NULL,
        source_invoice_id INT NOT NULL,
        target_invoice_id INT NOT NULL,
        amount DECIMAL(12,2) NOT NULL,
        transfer_date DATE NOT NULL,
        reason VARCHAR(500) NOT NULL,
        request_key VARCHAR(96) NOT NULL,
        created_by_user_id INT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_admission_credit_request (institution_id, request_key),
        KEY idx_admission_credit_student (institution_id, student_id, transfer_date),
        KEY idx_admission_credit_source (institution_id, source_admission_id),
        KEY idx_admission_credit_target (institution_id, target_admission_id),
        KEY idx_admission_credit_source_invoice (institution_id, source_invoice_id),
        KEY idx_admission_credit_target_invoice (institution_id, target_invoice_id),
        CONSTRAINT fk_admission_credit_source_admission FOREIGN KEY (source_admission_id) REFERENCES student_admissions(id) ON DELETE RESTRICT,
        CONSTRAINT fk_admission_credit_target_admission FOREIGN KEY (target_admission_id) REFERENCES student_admissions(id) ON DELETE RESTRICT,
        CONSTRAINT fk_admission_credit_source_invoice FOREIGN KEY (source_invoice_id) REFERENCES fee_invoices(id) ON DELETE RESTRICT,
        CONSTRAINT fk_admission_credit_target_invoice FOREIGN KEY (target_invoice_id) REFERENCES fee_invoices(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")) {
        throw new RuntimeException('m265 could not create admission credit transfers: ' . $conn->error);
    }
    return true;
};
