<?php
/**
 * m001_add_performance_indexes.php
 * Safe, portable performance indexes for ScholarAIMS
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
        ['table' => 'backup_jobs', 'name' => 'idx_jobs_status_created', 'sql' => 'CREATE INDEX idx_jobs_status_created ON backup_jobs(status, created_at)'],
        ['table' => 'backup_jobs', 'name' => 'idx_jobs_file_path', 'sql' => 'CREATE INDEX idx_jobs_file_path ON backup_jobs(file_path)'],
        ['table' => 'attendance_records', 'name' => 'idx_attendance_student_date', 'sql' => 'CREATE INDEX idx_attendance_student_date ON attendance_records(student_id, date, status)'],
        ['table' => 'attendance_records', 'name' => 'idx_attendance_class_date', 'sql' => 'CREATE INDEX idx_attendance_class_date ON attendance_records(class_id, date)'],
        ['table' => 'students', 'name' => 'idx_students_inst_class', 'sql' => 'CREATE INDEX idx_students_inst_class ON students(institution_id, class_id, status)']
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
