<?php

/** Atomically protect normalized bank/provider references across invoice and admission-form payments. */
return static function (mysqli $conn): bool {
    if (!$conn->query("CREATE TABLE IF NOT EXISTS payment_reference_registry (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        reference_key VARCHAR(150) NOT NULL,
        reference_display VARCHAR(150) NOT NULL,
        source_type ENUM('fee_payment','admission_form_voucher') NOT NULL,
        source_id BIGINT UNSIGNED NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_payment_reference_registry (institution_id,reference_key),
        KEY idx_payment_reference_source (institution_id,source_type,source_id),
        CONSTRAINT fk_payment_reference_institution FOREIGN KEY (institution_id) REFERENCES institutions(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")) {
        throw new RuntimeException('m308 could not create the payment-reference registry: ' . $conn->error);
    }
    $constraintRow = $conn->query("SELECT CONSTRAINT_NAME,DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='payment_reference_registry'
          AND REFERENCED_TABLE_NAME='institutions' LIMIT 1")->fetch_assoc() ?: [];
    $deleteRule = $constraintRow['DELETE_RULE'] ?? false;
    if ($deleteRule !== 'CASCADE') {
        $constraintName = (string)($constraintRow['CONSTRAINT_NAME'] ?? '');
        if ($constraintName !== '' && !$conn->query('ALTER TABLE payment_reference_registry DROP FOREIGN KEY `' . $conn->real_escape_string($constraintName) . '`')) {
            throw new RuntimeException('m308 could not remove the old registry institution lifecycle: ' . $conn->error);
        }
        if (!$conn->query('ALTER TABLE payment_reference_registry
            ADD CONSTRAINT fk_payment_reference_registry_institution FOREIGN KEY (institution_id) REFERENCES institutions(id) ON DELETE CASCADE')) {
            throw new RuntimeException('m308 could not align the registry institution lifecycle: ' . $conn->error);
        }
    }

    $normalizedUnion = "SELECT institution_id,LOWER(REGEXP_REPLACE(TRIM(transaction_ref),'[^A-Za-z0-9]','')) reference_key,
            transaction_ref reference_display,'fee_payment' source_type,id source_id
        FROM fee_payments WHERE transaction_ref IS NOT NULL AND transaction_ref<>''
        UNION ALL
        SELECT institution_id,LOWER(REGEXP_REPLACE(TRIM(payment_reference),'[^A-Za-z0-9]','')) reference_key,
            payment_reference reference_display,'admission_form_voucher' source_type,id source_id
        FROM admission_form_vouchers WHERE payment_reference IS NOT NULL AND payment_reference<>''";
    $invalid = $conn->query("SELECT source_type,source_id FROM ({$normalizedUnion}) refs WHERE reference_key='' LIMIT 1");
    if (!$invalid) throw new RuntimeException('m308 could not inspect normalized references: ' . $conn->error);
    if ($row = $invalid->fetch_assoc()) {
        throw new RuntimeException("m308 found a payment reference without letters or numbers in {$row['source_type']} #{$row['source_id']}.");
    }
    (require __DIR__ . '/m344_payment_reference_conflicts.php')($conn);
    // One deterministic reservation blocks reuse. It does not adjudicate ownership.
    // Keep every conflicting source, including voids, for independent review.
    $ranked = "SELECT refs.*,
        ROW_NUMBER() OVER (PARTITION BY institution_id,reference_key ORDER BY source_type,source_id) AS position_in_group,
        COUNT(*) OVER (PARTITION BY institution_id,reference_key) AS group_size
        FROM ({$normalizedUnion}) refs";
    $fields = 'institution_id,reference_key,reference_display,source_type,source_id';
    if (!$conn->begin_transaction()) throw new RuntimeException('m308 cannot start backfill.');
    try {
        if (!$conn->query("INSERT INTO payment_reference_registry ($fields)
            SELECT $fields FROM ($ranked) ranked WHERE position_in_group=1
            ON DUPLICATE KEY UPDATE id=payment_reference_registry.id")) {
            throw new RuntimeException('m308 cannot reserve references: ' . $conn->error);
        }
        if (!$conn->query("INSERT INTO payment_reference_conflicts ($fields)
            SELECT $fields FROM ($ranked) ranked WHERE group_size>1
            ON DUPLICATE KEY UPDATE detected_at=payment_reference_conflicts.detected_at")) {
            throw new RuntimeException('m308 cannot record conflicts: ' . $conn->error);
        }
        if (!$conn->commit()) throw new RuntimeException('m308 cannot commit backfill.');
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
    return true;
};
