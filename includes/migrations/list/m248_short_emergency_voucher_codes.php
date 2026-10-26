<?php

/** Convert the initial ER-year serials to short, globally increasing F serials. */
return function (mysqli $conn): bool {
    foreach (['emergency_receipt_sequences', 'emergency_receipt_batches', 'emergency_receipts'] as $table) {
        $exists = $conn->query("SHOW TABLES LIKE '{$table}'");
        if (!$exists || $exists->num_rows === 0) {
            throw new RuntimeException("m248 requires {$table}.");
        }
    }

    if (!$conn->query("UPDATE emergency_receipts
        SET receipt_code = CONCAT('F-', LPAD(CAST(SUBSTRING_INDEX(receipt_code, '-', -1) AS UNSIGNED), 5, '0'))
        WHERE receipt_code LIKE 'ER-%'")) {
        throw new RuntimeException('m248 could not shorten emergency receipt codes: ' . $conn->error);
    }
    if (!$conn->query("UPDATE emergency_receipt_batches
        SET batch_code = CONCAT('FB-', LPAD(serial_start, 5, '0'), '-', LPAD(serial_end, 5, '0'))
        WHERE batch_code LIKE 'ERB-%'")) {
        throw new RuntimeException('m248 could not shorten emergency batch codes: ' . $conn->error);
    }
    if (!$conn->query("INSERT INTO emergency_receipt_sequences (institution_id, sequence_year, next_sequence)
        SELECT institution_id, 0, MAX(serial_end) + 1
        FROM emergency_receipt_batches
        GROUP BY institution_id
        ON DUPLICATE KEY UPDATE next_sequence = GREATEST(next_sequence, VALUES(next_sequence))")) {
        throw new RuntimeException('m248 could not initialize the global emergency sequence: ' . $conn->error);
    }
    return true;
};
