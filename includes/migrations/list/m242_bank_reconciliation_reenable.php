<?php
/**
 * Restore the staged bank-statement reconciliation workspace.
 *
 * Uploading only stages rows. Payments are created later through FeePaymentService.
 */
return static function (mysqli $conn): bool {
    $queries = [
        "CREATE TABLE IF NOT EXISTS fee_bank_scroll_batches (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            institution_id INT NOT NULL,
            uploaded_by INT NOT NULL,
            original_filename VARCHAR(255) NOT NULL,
            source_sha256 CHAR(64) NULL,
            bank_name VARCHAR(100) NULL,
            statement_date DATE NULL,
            status ENUM('uploaded','reviewed','posted','failed') NOT NULL DEFAULT 'uploaded',
            total_rows INT UNSIGNED NOT NULL DEFAULT 0,
            matched_rows INT UNSIGNED NOT NULL DEFAULT 0,
            exception_rows INT UNSIGNED NOT NULL DEFAULT 0,
            posted_rows INT UNSIGNED NOT NULL DEFAULT 0,
            created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_bank_scroll_source (institution_id, source_sha256),
            KEY idx_inst_scroll_batch (institution_id, created_at),
            KEY idx_batch_status (institution_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS fee_bank_scroll_rows (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            institution_id INT NOT NULL,
            batch_id INT UNSIGNED NOT NULL,
            row_number INT UNSIGNED NOT NULL,
            reference_no VARCHAR(100) NOT NULL,
            paid_amount DECIMAL(12,2) NOT NULL,
            paid_date DATE NULL,
            raw_payload TEXT NULL,
            matched_invoice_id INT NULL,
            match_status ENUM('matched','partial','duplicate','unmatched','invalid','posted') NOT NULL DEFAULT 'unmatched',
            exception_reason VARCHAR(255) NULL,
            posted_payment_id INT NULL,
            created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_bank_scroll_row (institution_id, batch_id, row_number),
            UNIQUE KEY uq_bank_scroll_payment (institution_id, posted_payment_id),
            KEY idx_inst_batch (institution_id, batch_id),
            KEY idx_batch_match_status (batch_id, match_status),
            KEY idx_inst_matched_inv (institution_id, matched_invoice_id),
            KEY idx_inst_dup_lookup (institution_id, reference_no, paid_amount, paid_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];

    foreach ($queries as $sql) {
        if (!$conn->query($sql)) {
            error_log('[m242] Bank reconciliation table creation failed: ' . $conn->error);
            return false;
        }
    }

    $columns = [];
    $result = $conn->query('SHOW COLUMNS FROM fee_bank_scroll_batches');
    while ($result && ($row = $result->fetch_assoc())) {
        $columns[(string)$row['Field']] = true;
    }
    if (!isset($columns['source_sha256'])
        && !$conn->query('ALTER TABLE fee_bank_scroll_batches ADD COLUMN source_sha256 CHAR(64) NULL AFTER original_filename')) {
        error_log('[m242] Could not add bank scroll source fingerprint: ' . $conn->error);
        return false;
    }

    $indexes = [];
    $result = $conn->query('SHOW INDEX FROM fee_bank_scroll_batches');
    while ($result && ($row = $result->fetch_assoc())) {
        $indexes[(string)$row['Key_name']] = true;
    }
    if (!isset($indexes['uq_bank_scroll_source'])
        && !$conn->query('ALTER TABLE fee_bank_scroll_batches ADD UNIQUE KEY uq_bank_scroll_source (institution_id, source_sha256)')) {
        error_log('[m242] Could not add bank scroll upload idempotency key: ' . $conn->error);
        return false;
    }

    $rowIndexes = [];
    $result = $conn->query('SHOW INDEX FROM fee_bank_scroll_rows');
    while ($result && ($row = $result->fetch_assoc())) {
        $rowIndexes[(string)$row['Key_name']] = true;
    }
    foreach ([
        'uq_bank_scroll_row' => 'ALTER TABLE fee_bank_scroll_rows ADD UNIQUE KEY uq_bank_scroll_row (institution_id, batch_id, row_number)',
        'uq_bank_scroll_payment' => 'ALTER TABLE fee_bank_scroll_rows ADD UNIQUE KEY uq_bank_scroll_payment (institution_id, posted_payment_id)',
    ] as $name => $sql) {
        if (!isset($rowIndexes[$name]) && !$conn->query($sql)) {
            error_log("[m242] Could not add {$name}: " . $conn->error);
            return false;
        }
    }

    return true;
};
