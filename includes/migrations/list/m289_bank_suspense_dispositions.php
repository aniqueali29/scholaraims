<?php

/** Complete the provider-independent bank-suspense disposition lifecycle. */
return static function (mysqli $conn): bool {
    $columnExists = static function (string $table, string $column) use ($conn): bool {
        $stmt = $conn->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=? LIMIT 1');
        $stmt->bind_param('ss', $table, $column);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_column();
        $stmt->close();
        return $exists;
    };
    $indexExists = static function (string $table, string $index) use ($conn): bool {
        $stmt = $conn->prepare('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=? LIMIT 1');
        $stmt->bind_param('ss', $table, $index);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_column();
        $stmt->close();
        return $exists;
    };

    if (!$columnExists('student_fee_credits', 'source_type')) {
        if (!$conn->query("ALTER TABLE student_fee_credits
            MODIFY emergency_receipt_id BIGINT UNSIGNED NULL,
            ADD source_type ENUM('emergency_receipt','bank_suspense') NOT NULL DEFAULT 'emergency_receipt' AFTER emergency_receipt_id")) {
            throw new RuntimeException('m289 could not add student-credit source type: ' . $conn->error);
        }
    }
    if (!$columnExists('student_fee_credits', 'source_id') && !$conn->query("ALTER TABLE student_fee_credits ADD source_id BIGINT UNSIGNED NULL AFTER source_type")) {
        throw new RuntimeException('m289 could not add student-credit source ID: ' . $conn->error);
    }
    if (!$columnExists('student_fee_credits', 'source_reference') && !$conn->query("ALTER TABLE student_fee_credits ADD source_reference VARCHAR(150) NULL AFTER source_id")) {
        throw new RuntimeException('m289 could not add student-credit source reference: ' . $conn->error);
    }
    if (!$indexExists('student_fee_credits', 'uq_student_credit_source') && !$conn->query("ALTER TABLE student_fee_credits ADD UNIQUE KEY uq_student_credit_source (institution_id,source_type,source_id)")) {
        throw new RuntimeException('m289 could not add student-credit source uniqueness: ' . $conn->error);
    }
    if (!$conn->query("UPDATE student_fee_credits c
        LEFT JOIN emergency_receipts r ON r.id=c.emergency_receipt_id AND r.institution_id=c.institution_id
        SET c.source_id=c.emergency_receipt_id, c.source_reference=COALESCE(c.source_reference,r.receipt_code)
        WHERE c.source_type='emergency_receipt' AND c.source_id IS NULL")) {
        throw new RuntimeException('m289 could not backfill student-credit sources: ' . $conn->error);
    }

    $suspenseStatus = $conn->query("SHOW COLUMNS FROM fee_payment_suspense LIKE 'status'")->fetch_assoc();
    if ($suspenseStatus && !str_contains((string)$suspenseStatus['Type'], "'credited'") && !$conn->query("ALTER TABLE fee_payment_suspense MODIFY status ENUM('pending','applied','refunded','credited','rejected') NOT NULL DEFAULT 'pending'")) {
        throw new RuntimeException('m289 could not extend suspense statuses: ' . $conn->error);
    }
    $suspenseColumns = [
        'resolution_type' => "ENUM('invoice','student_credit','refund','rejected') NULL AFTER status",
        'target_student_id' => 'INT NULL AFTER target_invoice_id',
        'student_credit_id' => 'BIGINT UNSIGNED NULL AFTER target_student_id',
        'resolution_date' => 'DATE NULL AFTER ledger_posting_date',
        'resolution_method' => 'VARCHAR(40) NULL AFTER resolution_date',
        'resolution_reference' => 'VARCHAR(150) NULL AFTER resolution_method',
    ];
    foreach ($suspenseColumns as $column => $definition) {
        if (!$columnExists('fee_payment_suspense', $column) && !$conn->query("ALTER TABLE fee_payment_suspense ADD `{$column}` {$definition}")) {
            throw new RuntimeException("m289 could not add fee_payment_suspense.{$column}: " . $conn->error);
        }
    }
    if (!$indexExists('fee_payment_suspense', 'idx_fee_suspense_student_credit') && !$conn->query("ALTER TABLE fee_payment_suspense ADD KEY idx_fee_suspense_student_credit (institution_id,student_credit_id)")) {
        throw new RuntimeException('m289 could not index suspense student credits: ' . $conn->error);
    }

    $statusColumn = $conn->query("SHOW COLUMNS FROM fee_bank_scroll_rows LIKE 'match_status'")->fetch_assoc();
    if ($statusColumn && !str_contains((string)$statusColumn['Type'], "'resolved'")) {
        if (!$conn->query("ALTER TABLE fee_bank_scroll_rows MODIFY match_status ENUM('matched','partial','duplicate','unmatched','invalid','posted','resolved') NOT NULL DEFAULT 'unmatched'")) {
            throw new RuntimeException('m289 could not add the resolved bank-row state: ' . $conn->error);
        }
    }
    return true;
};
