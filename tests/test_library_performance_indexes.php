<?php

require_once __DIR__ . '/../connection/db_config.php';

$expected = [
    'idx_lib_tx_inst_status_due' => ['institution_id', 'status', 'due_date'],
    'idx_lib_tx_inst_book_status' => ['institution_id', 'book_id', 'status'],
    'idx_lib_tx_inst_student_status' => ['institution_id', 'student_id', 'status', 'id'],
    'idx_lib_tx_inst_staff_status' => ['institution_id', 'staff_id', 'status', 'id'],
];

$actual = [];
$result = $conn->query('SHOW INDEX FROM library_transactions');
while ($row = $result->fetch_assoc()) {
    $actual[$row['Key_name']][(int)$row['Seq_in_index']] = $row['Column_name'];
}

foreach ($expected as $name => $columns) {
    if (!isset($actual[$name])) {
        throw new RuntimeException("Missing library transaction index {$name}.");
    }
    ksort($actual[$name]);
    if (array_values($actual[$name]) !== $columns) {
        throw new RuntimeException("Incorrect column order for library transaction index {$name}.");
    }
}

echo "Library transaction performance indexes verified.\n";
