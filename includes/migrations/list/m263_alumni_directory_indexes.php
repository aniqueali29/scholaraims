<?php

/** Speed up tenant-scoped alumni admission-history lookups. */
return function (mysqli $conn): bool {
    $indexes = [
        'idx_sa_inst_student_date_id' => '(institution_id, student_id, admission_date, id)',
        'idx_sa_inst_student_status_session_id' => '(institution_id, student_id, status, academic_session_id, id)',
    ];

    foreach ($indexes as $name => $columns) {
        $safeName = $conn->real_escape_string($name);
        $exists = $conn->query(
            "SELECT 1 FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'student_admissions'
               AND INDEX_NAME = '{$safeName}' LIMIT 1"
        );
        if ($exists && $exists->num_rows > 0) {
            continue;
        }
        if (!$conn->query("ALTER TABLE student_admissions ADD INDEX `{$name}` {$columns}")) {
            throw new RuntimeException("m263 could not add {$name}: " . $conn->error);
        }
    }

    return true;
};
