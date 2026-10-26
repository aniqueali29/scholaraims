<?php

/** Emergency paper receipts and unapplied student credits. */
return function (mysqli $conn): bool {
    $sql = [
        "CREATE TABLE IF NOT EXISTS emergency_receipt_sequences (
            institution_id INT NOT NULL,
            sequence_year SMALLINT UNSIGNED NOT NULL,
            next_sequence INT UNSIGNED NOT NULL DEFAULT 1,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (institution_id, sequence_year)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS emergency_receipt_batches (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            institution_id INT NOT NULL,
            session_id INT DEFAULT NULL,
            batch_code VARCHAR(40) NOT NULL,
            serial_start INT UNSIGNED NOT NULL,
            serial_end INT UNSIGNED NOT NULL,
            quantity SMALLINT UNSIGNED NOT NULL,
            status ENUM('open','closed') NOT NULL DEFAULT 'open',
            assigned_to VARCHAR(120) DEFAULT NULL,
            notes VARCHAR(500) DEFAULT NULL,
            issued_by INT DEFAULT NULL,
            printed_at DATETIME DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_emergency_batch_code (institution_id, batch_code),
            KEY idx_emergency_batches_status (institution_id, status, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS emergency_receipts (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            institution_id INT NOT NULL,
            batch_id BIGINT UNSIGNED NOT NULL,
            receipt_code VARCHAR(40) NOT NULL,
            verification_code CHAR(12) NOT NULL,
            status ENUM('available','reconciled','void','lost') NOT NULL DEFAULT 'available',
            student_id INT DEFAULT NULL,
            handwritten_roll_no VARCHAR(64) DEFAULT NULL,
            amount DECIMAL(12,2) DEFAULT NULL,
            received_date DATE DEFAULT NULL,
            notes VARCHAR(500) DEFAULT NULL,
            reconciled_by INT DEFAULT NULL,
            reconciled_at DATETIME DEFAULT NULL,
            voided_by INT DEFAULT NULL,
            void_reason VARCHAR(500) DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_emergency_receipt_code (institution_id, receipt_code),
            KEY idx_emergency_receipts_batch (institution_id, batch_id, status),
            KEY idx_emergency_receipts_student (institution_id, student_id, received_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS student_fee_credits (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            institution_id INT NOT NULL,
            session_id INT DEFAULT NULL,
            student_id INT NOT NULL,
            emergency_receipt_id BIGINT UNSIGNED NOT NULL,
            original_amount DECIMAL(12,2) NOT NULL,
            available_amount DECIMAL(12,2) NOT NULL,
            status ENUM('open','partial','allocated','refunded') NOT NULL DEFAULT 'open',
            created_by INT DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_student_credit_receipt (institution_id, emergency_receipt_id),
            KEY idx_student_fee_credits_open (institution_id, student_id, status, available_amount)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];
    foreach ($sql as $statement) {
        if (!$conn->query($statement)) {
            throw new RuntimeException('m247 emergency receipt migration failed: ' . $conn->error);
        }
    }
    return true;
};
