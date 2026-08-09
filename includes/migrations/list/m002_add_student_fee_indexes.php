<?php
/**
 * m002_add_student_fee_indexes.php
 * Safe, portable composite performance indexes for fee invoices, payments, students, and attendance.
 */
return function($conn) {
    $dbName = '';
    $res = $conn->query("SELECT DATABASE()");
    if ($res && $row = $res->fetch_row()) {
        $dbName = $row[0];
    }

    $indexExists = function($conn, $dbName, $tableName, $indexName) {
        $stmt = $conn->prepare("SELECT 1 FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ? LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param("sss", $dbName, $tableName, $indexName);
        $stmt->execute();
        $res = $stmt->get_result();
        $exists = ($res && $res->num_rows > 0);
        $stmt->close();
        return $exists;
    };

    $tableExists = function($conn, $dbName, $tableName) {
        $stmt = $conn->prepare("SELECT 1 FROM information_schema.tables WHERE table_schema = ? AND table_name = ? LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param("ss", $dbName, $tableName);
        $stmt->execute();
        $res = $stmt->get_result();
        $exists = ($res && $res->num_rows > 0);
        $stmt->close();
        return $exists;
    };

    $indexesToCreate = [
        ['table' => 'fee_invoices', 'name' => 'idx_fee_invoices_student_status_due', 'sql' => 'CREATE INDEX idx_fee_invoices_student_status_due ON fee_invoices(student_id, status, due_date)'],
        ['table' => 'fee_invoices', 'name' => 'idx_fee_invoices_consumer', 'sql' => 'CREATE INDEX idx_fee_invoices_consumer ON fee_invoices(consumer_number)'],
        ['table' => 'fee_payments', 'name' => 'idx_fee_payments_student_date', 'sql' => 'CREATE INDEX idx_fee_payments_student_date ON fee_payments(student_id, payment_date, status)'],
        ['table' => 'fee_payments', 'name' => 'idx_fee_payments_trans_ref', 'sql' => 'CREATE INDEX idx_fee_payments_trans_ref ON fee_payments(transaction_ref)'],
        ['table' => 'students', 'name' => 'idx_students_inst_class_status', 'sql' => 'CREATE INDEX idx_students_inst_class_status ON students(institution_id, class_name, status)'],
        ['table' => 'attendance', 'name' => 'idx_attendance_class_section_date', 'sql' => 'CREATE INDEX idx_attendance_class_section_date ON attendance(class_name, section, date)'],
        ['table' => 'global_attendance', 'name' => 'idx_global_att_inst_date', 'sql' => 'CREATE INDEX idx_global_att_inst_date ON global_attendance(institution_id, att_date, status)']
    ];

    foreach ($indexesToCreate as $idx) {
        $table = $idx['table'];
        $name = $idx['name'];
        $sql = $idx['sql'];

        if ($tableExists($conn, $dbName, $table)) {
            if (!$indexExists($conn, $dbName, $table, $name)) {
                $queryRes = $conn->query($sql);
                if (!$queryRes) {
                    error_log("[MIGRATION_ERROR] Failed to create index '{$name}' on table '{$table}': " . $conn->error);
                    return false; // Fail migration without inserting schema_version row
                }
            }
        }
    }

    return true;
};
