<?php
// Empty start time retains the historical daily register. Never guess its lecture.
return static function (mysqli $conn): bool {
    foreach (['attendance', 'attendance_sessions'] as $table) {
        $columns = $conn->query("SHOW COLUMNS FROM `$table` LIKE 'lecture_start'");
        if (!$columns || (!$columns->num_rows && !$conn->query(
            "ALTER TABLE `$table` ADD COLUMN lecture_start CHAR(5) NOT NULL DEFAULT ''"
        ))) return false;
    }
    $pending = $conn->query("SHOW COLUMNS FROM attendance LIKE 'late_requested_at'");
    if (!$pending || (!$pending->num_rows && !$conn->query(
        'ALTER TABLE attendance ADD COLUMN late_requested_at DATETIME NULL'
    ))) return false;
    $index = $conn->query("SHOW INDEX FROM attendance WHERE Key_name = 'uq_attendance_session_student_subject_date'");
    if (!$index) return false;
    if (in_array('lecture_start', array_column($index->fetch_all(MYSQLI_ASSOC), 'Column_name'), true)) return true;
    $drop = $index->num_rows ? 'DROP INDEX uq_attendance_session_student_subject_date, ' : '';
    return (bool)$conn->query("ALTER TABLE attendance $drop ADD UNIQUE KEY uq_attendance_session_student_subject_date
        (institution_id, session_id, student_id, subject_id, date, lecture_start)");
};
