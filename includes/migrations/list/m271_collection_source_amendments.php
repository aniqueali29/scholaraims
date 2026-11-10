<?php

/** Preserve superseded evidence while allowing one active audited correction per collection. */
return function (mysqli $conn): bool {
    $hasColumn = static function (mysqli $db, string $table, string $column): bool {
        $stmt = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=? LIMIT 1');
        $stmt->bind_param('ss', $table, $column);
        $stmt->execute();
        $found = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $found;
    };
    $hasIndex = static function (mysqli $db, string $table, string $index): bool {
        $stmt = $db->prepare('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=? LIMIT 1');
        $stmt->bind_param('ss', $table, $index);
        $stmt->execute();
        $found = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $found;
    };
    $runDdl = static function (mysqli $db, string $sql, string $failure): void {
        if (!$db->query($sql)) {
            throw new RuntimeException($failure . ': ' . $db->error);
        }
    };

    $reconciliationColumns = [
        'status' => "ADD COLUMN status ENUM('active','reversed') NOT NULL DEFAULT 'active' AFTER reason",
        'reversed_at' => 'ADD COLUMN reversed_at DATETIME NULL AFTER created_at',
        'reversed_by' => 'ADD COLUMN reversed_by INT NULL AFTER reversed_at',
        'reversal_reason' => 'ADD COLUMN reversal_reason VARCHAR(500) NULL AFTER reversed_by',
        'supersedes_id' => 'ADD COLUMN supersedes_id BIGINT UNSIGNED NULL AFTER reversal_reason',
        'superseded_by_id' => 'ADD COLUMN superseded_by_id BIGINT UNSIGNED NULL AFTER supersedes_id',
    ];
    foreach ($reconciliationColumns as $column => $sql) {
        if (!$hasColumn($conn, 'fee_collection_reconciliations', $column)
            && !$conn->query("ALTER TABLE fee_collection_reconciliations {$sql}")) {
            throw new RuntimeException("m271 could not add fee_collection_reconciliations.{$column}: " . $conn->error);
        }
    }
    if ($hasIndex($conn, 'fee_collection_reconciliations', 'uq_collection_reconciliation_credit')) {
        $runDdl($conn, 'ALTER TABLE fee_collection_reconciliations DROP INDEX uq_collection_reconciliation_credit', 'm271 could not release the legacy credit constraint');
    }
    if ($hasIndex($conn, 'fee_collection_reconciliations', 'uq_collection_reconciliation_receipt')) {
        $runDdl($conn, 'ALTER TABLE fee_collection_reconciliations DROP INDEX uq_collection_reconciliation_receipt', 'm271 could not release the legacy receipt constraint');
    }
    if (!$hasIndex($conn, 'fee_collection_reconciliations', 'idx_collection_active_credit')) {
        $runDdl($conn, 'ALTER TABLE fee_collection_reconciliations ADD KEY idx_collection_active_credit (institution_id,student_credit_id,status)', 'm271 could not add the active-credit lookup');
    }
    if (!$hasIndex($conn, 'fee_collection_reconciliations', 'idx_collection_active_receipt')) {
        $runDdl($conn, 'ALTER TABLE fee_collection_reconciliations ADD KEY idx_collection_active_receipt (institution_id,emergency_receipt_id,status)', 'm271 could not add the active-receipt lookup');
    }

    foreach (['released_at'=>'ADD COLUMN released_at DATETIME NULL AFTER created_at','released_by'=>'ADD COLUMN released_by INT NULL AFTER released_at'] as $column => $sql) {
        if (!$hasColumn($conn, 'fee_collection_reconciliation_payments', $column)
            && !$conn->query("ALTER TABLE fee_collection_reconciliation_payments {$sql}")) {
            throw new RuntimeException("m271 could not add payment-link {$column}: " . $conn->error);
        }
    }
    if ($hasIndex($conn, 'fee_collection_reconciliation_payments', 'uq_collection_reconciliation_payment')) {
        $runDdl($conn, 'ALTER TABLE fee_collection_reconciliation_payments DROP INDEX uq_collection_reconciliation_payment', 'm271 could not release the legacy payment-link constraint');
    }
    if (!$hasIndex($conn, 'fee_collection_reconciliation_payments', 'idx_collection_active_payment')) {
        $runDdl($conn, 'ALTER TABLE fee_collection_reconciliation_payments ADD KEY idx_collection_active_payment (institution_id,fee_payment_id,released_at)', 'm271 could not add the active-payment lookup');
    }

    if ($hasIndex($conn, 'fee_collection_reconciliation_lines', 'uq_collection_physical_voucher')) {
        $runDdl($conn, 'ALTER TABLE fee_collection_reconciliation_lines DROP INDEX uq_collection_physical_voucher', 'm271 could not move physical-voucher uniqueness to active claims');
    }
    if (!$conn->query("CREATE TABLE IF NOT EXISTS fee_collection_source_claims (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        reconciliation_line_id BIGINT UNSIGNED NOT NULL,
        source_kind ENUM('emergency_voucher','local_voucher') NOT NULL,
        reference_no VARCHAR(100) NOT NULL,
        received_date DATE NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_collection_source_claim_line (institution_id,reconciliation_line_id),
        UNIQUE KEY uq_collection_source_claim_identity (institution_id,source_kind,reference_no,received_date),
        CONSTRAINT fk_collection_source_claim_line FOREIGN KEY (reconciliation_line_id) REFERENCES fee_collection_reconciliation_lines(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")) {
        throw new RuntimeException('m271 could not create active source claims: ' . $conn->error);
    }
    if (!$conn->query("INSERT INTO fee_collection_source_claims
        (institution_id,reconciliation_line_id,source_kind,reference_no,received_date)
        SELECT l.institution_id,l.id,l.source_kind,l.reference_no,l.received_date
        FROM fee_collection_reconciliation_lines l
        JOIN fee_collection_reconciliations r ON r.id=l.reconciliation_id AND r.institution_id=l.institution_id
        LEFT JOIN fee_collection_source_claims c ON c.institution_id=l.institution_id AND c.reconciliation_line_id=l.id
        WHERE r.status='active' AND c.id IS NULL")) {
        throw new RuntimeException('m271 could not backfill active source claims: ' . $conn->error);
    }
    return true;
};
