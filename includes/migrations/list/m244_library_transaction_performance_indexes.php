<?php

/** Add composite indexes used by circulation, borrower portals, reminders, and analytics. */
return function (mysqli $conn): bool {
    $exists = $conn->query("SHOW TABLES LIKE 'library_transactions'");
    if (!$exists || $exists->num_rows === 0) {
        throw new RuntimeException('m244 requires missing table library_transactions.');
    }

    $indexes = [
        'idx_lib_tx_inst_status_due' => '(institution_id, status, due_date)',
        'idx_lib_tx_inst_book_status' => '(institution_id, book_id, status)',
        'idx_lib_tx_inst_student_status' => '(institution_id, student_id, status, id)',
        'idx_lib_tx_inst_staff_status' => '(institution_id, staff_id, status, id)',
    ];

    foreach ($indexes as $name => $columns) {
        $stmt = $conn->prepare('SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? LIMIT 1');
        $table = 'library_transactions';
        $stmt->bind_param('ss', $table, $name);
        $stmt->execute();
        $present = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        if (!$present && !$conn->query("ALTER TABLE library_transactions ADD INDEX {$name} {$columns}")) {
            throw new RuntimeException("m244 could not add {$name}: " . $conn->error);
        }
    }

    return true;
};
