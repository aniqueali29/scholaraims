<?php

/** Prevent one physical voucher from being documented by multiple corrections. */
return function (mysqli $conn): bool {
    $index = $conn->query("SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fee_collection_reconciliation_lines'
          AND INDEX_NAME='uq_collection_physical_voucher' LIMIT 1");
    if ($index && $index->num_rows > 0) return true;

    $duplicates = $conn->query("SELECT source_kind,reference_no,received_date,COUNT(*) duplicate_count
        FROM fee_collection_reconciliation_lines
        GROUP BY institution_id,source_kind,reference_no,received_date
        HAVING COUNT(*) > 1 LIMIT 1");
    if ($duplicates && $duplicates->num_rows > 0) {
        throw new RuntimeException('m270 found duplicate physical collection vouchers; reconcile them before applying the uniqueness guard.');
    }
    if (!$conn->query("ALTER TABLE fee_collection_reconciliation_lines
        ADD UNIQUE KEY uq_collection_physical_voucher (institution_id,source_kind,reference_no,received_date)")) {
        throw new RuntimeException('m270 could not protect physical voucher identity: ' . $conn->error);
    }
    return true;
};
