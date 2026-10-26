<?php

/** Allow an official refund to reverse an unapplied emergency student advance. */
return function (mysqli $conn): bool {
    $column = $conn->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='student_admission_refunds' AND COLUMN_NAME='student_credit_id' LIMIT 1");
    if (!$column || $column->num_rows === 0) {
        if (!$conn->query("ALTER TABLE student_admission_refunds ADD COLUMN student_credit_id BIGINT UNSIGNED NULL AFTER invoice_id, ADD KEY idx_refund_student_credit (institution_id,student_credit_id)")) {
            throw new RuntimeException('m252 could not add student credit refund linkage: ' . $conn->error);
        }
    }
    $fk = $conn->query("SELECT 1 FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='student_admission_refunds' AND CONSTRAINT_NAME='fk_sar_student_credit' LIMIT 1");
    if (!$fk || $fk->num_rows === 0) {
        if (!$conn->query("ALTER TABLE student_admission_refunds ADD CONSTRAINT fk_sar_student_credit FOREIGN KEY (student_credit_id) REFERENCES student_fee_credits(id) ON DELETE RESTRICT")) {
            throw new RuntimeException('m252 could not add student credit refund constraint: ' . $conn->error);
        }
    }
    return true;
};
