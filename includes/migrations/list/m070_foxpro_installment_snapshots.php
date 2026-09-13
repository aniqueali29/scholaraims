<?php
/**
 * Preserve FoxPro installment flags and annual balance inputs without altering live invoice totals.
 */
return function(mysqli $conn): bool {
    $yearSql = "CREATE TABLE IF NOT EXISTS fee_legacy_year_balances (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        student_id INT NOT NULL,
        source_hash CHAR(64) NOT NULL,
        source_record_index INT UNSIGNED NOT NULL,
        legacy_roll_no VARCHAR(64) NOT NULL,
        academic_year_no TINYINT UNSIGNED NOT NULL,
        annual_ceiling DECIMAL(12,2) NOT NULL DEFAULT 0,
        recorded_paid DECIMAL(12,2) NOT NULL DEFAULT 0,
        retained_credit DECIMAL(12,2) NOT NULL DEFAULT 0,
        balance_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
        imported_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uk_legacy_year_source (institution_id, source_hash, source_record_index, academic_year_no),
        KEY idx_legacy_year_student (institution_id, student_id, academic_year_no),
        CONSTRAINT fk_legacy_year_institution FOREIGN KEY (institution_id) REFERENCES institutions(id) ON DELETE CASCADE,
        CONSTRAINT fk_legacy_year_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    if (!$conn->query($yearSql)) throw new RuntimeException('m070 legacy year balances failed: ' . $conn->error);

    $installmentSql = "CREATE TABLE IF NOT EXISTS fee_legacy_installments (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        student_id INT NOT NULL,
        source_hash CHAR(64) NOT NULL,
        source_record_index INT UNSIGNED NOT NULL,
        legacy_roll_no VARCHAR(64) NOT NULL,
        installment_no TINYINT UNSIGNED NOT NULL,
        academic_year_no TINYINT UNSIGNED NOT NULL,
        legacy_date DATE NULL,
        challan_number VARCHAR(50) NULL,
        paid_flag TINYINT(1) NOT NULL DEFAULT 0,
        paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
        payment_date DATE NULL,
        payment_time VARCHAR(10) NULL,
        cashier_code VARCHAR(50) NULL,
        imported_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uk_legacy_installment_source (institution_id, source_hash, source_record_index, installment_no),
        KEY idx_legacy_installment_student (institution_id, student_id, academic_year_no, installment_no),
        CONSTRAINT fk_legacy_installment_institution FOREIGN KEY (institution_id) REFERENCES institutions(id) ON DELETE CASCADE,
        CONSTRAINT fk_legacy_installment_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    if (!$conn->query($installmentSql)) throw new RuntimeException('m070 legacy installments failed: ' . $conn->error);
    return true;
};
