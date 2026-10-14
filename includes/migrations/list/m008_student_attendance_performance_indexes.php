<?php
/**
 * m008_student_attendance_performance_indexes.php
 * Performance optimization composite indexes for students listing, global attendance, and module filtering.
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
        ['table' => 'students', 'name' => 'idx_inst_sess_status_cls_sec_roll', 'sql' => 'CREATE INDEX idx_inst_sess_status_cls_sec_roll ON students(institution_id, session_id, status, class_name, section, roll_no)'],
        ['table' => 'students', 'name' => 'idx_inst_sess_status_tech', 'sql' => 'CREATE INDEX idx_inst_sess_status_tech ON students(institution_id, session_id, status, technology_id)'],
        ['table' => 'global_attendance', 'name' => 'idx_ga_inst_sess_date_status', 'sql' => 'CREATE INDEX idx_ga_inst_sess_date_status ON global_attendance(institution_id, session_id, att_date, status)'],
        ['table' => 'global_attendance', 'name' => 'idx_ga_student_date', 'sql' => 'CREATE INDEX idx_ga_student_date ON global_attendance(student_id, att_date)'],
        ['table' => 'attendance', 'name' => 'idx_att_inst_sess_date', 'sql' => 'CREATE INDEX idx_att_inst_sess_date ON attendance(institution_id, session_id, date, status)']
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
                    // Non-fatal if index creation fails due to duplicate
                    if (stripos($conn->error, 'Duplicate key name') === false) {
                        return false;
                    }
                }
            }
        }
    }

    return true;
};
