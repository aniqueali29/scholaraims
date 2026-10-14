<?php
/**
 * Migration m074: Enforce tenant-scoped uniqueness for printed voucher refs.
 */
return function(mysqli $conn): bool {
    $dupSql = "
        SELECT institution_id, consumer_number, COUNT(*) AS c
        FROM fee_invoices
        WHERE consumer_number IS NOT NULL AND consumer_number <> ''
        GROUP BY institution_id, consumer_number
        HAVING c > 1
        LIMIT 5
    ";
    $dups = $conn->query($dupSql);
    if ($dups && $dups->num_rows > 0) {
        $refs = [];
        while ($row = $dups->fetch_assoc()) {
            $refs[] = "institution {$row['institution_id']} / {$row['consumer_number']}";
        }
        throw new RuntimeException('m074 cannot add voucher uniqueness because duplicate consumer numbers exist: ' . implode(', ', $refs));
    }

    $idxChk = $conn->query("SHOW INDEX FROM `fee_invoices` WHERE Key_name = 'uniq_fee_invoice_consumer_number'");
    if ($idxChk && $idxChk->num_rows === 0) {
        if (!$conn->query("ALTER TABLE `fee_invoices` ADD UNIQUE KEY `uniq_fee_invoice_consumer_number` (`institution_id`, `consumer_number`)")) {
            throw new RuntimeException('m074 failed adding uniq_fee_invoice_consumer_number: ' . $conn->error);
        }
    }

    return true;
};
