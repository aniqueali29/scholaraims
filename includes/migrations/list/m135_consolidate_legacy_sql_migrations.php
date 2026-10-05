<?php

return function(mysqli $conn): bool {
    $tableExists = static function(mysqli $conn, string $table): bool {
        $stmt = $conn->prepare(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1'
        );
        if (!$stmt) throw new RuntimeException('m135 could not prepare table check: ' . $conn->error);
        $stmt->bind_param('s', $table);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $exists;
    };

    $indexExists = static function(mysqli $conn, string $table, string $index): bool {
        $stmt = $conn->prepare(
            'SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? LIMIT 1'
        );
        if (!$stmt) throw new RuntimeException('m135 could not prepare index check: ' . $conn->error);
        $stmt->bind_param('ss', $table, $index);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $exists;
    };

    $indexes = [
        ['students', 'idx_inst_class_status', '(`institution_id`, `class_name`, `status`)'],
        ['fee_invoices', 'idx_inst_student_status', '(`institution_id`, `student_id`, `status`)'],
        ['reg_submissions', 'idx_sub_session_status', '(`session_id`, `status`)'],
        ['quizzes', 'idx_quiz_inst_class', '(`institution_id`, `class_name`, `session_id`)'],
    ];

    foreach ($indexes as [$table, $name, $columns]) {
        if ($tableExists($conn, $table) && !$indexExists($conn, $table, $name)) {
            if (!$conn->query("ALTER TABLE `{$table}` ADD INDEX `{$name}` {$columns}")) {
                throw new RuntimeException("m135 failed creating {$name}: " . $conn->error);
            }
        }
    }

    if ($tableExists($conn, 'fee_payments') && !$indexExists($conn, 'fee_payments', 'uq_inst_txref')) {
        if (!$conn->query("UPDATE `fee_payments` SET `transaction_ref` = NULL WHERE `transaction_ref` = ''")) {
            throw new RuntimeException('m135 failed normalizing empty transaction references: ' . $conn->error);
        }
        if (!$conn->query('ALTER TABLE `fee_payments` ADD UNIQUE INDEX `uq_inst_txref` (`institution_id`, `transaction_ref`)')) {
            throw new RuntimeException('m135 failed creating uq_inst_txref: ' . $conn->error);
        }
    }

    return true;
};
