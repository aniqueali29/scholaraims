<?php

return function($conn) {
    $columns = [];
    $result = $conn->query("SHOW COLUMNS FROM subjects");
    while ($result && $row = $result->fetch_assoc()) {
        $columns[$row['Field']] = true;
    }

    if (!isset($columns['teacher_id'])) {
        $afterCol = isset($columns['weekly_periods']) ? " AFTER weekly_periods" : "";
        if (!$conn->query("ALTER TABLE subjects ADD teacher_id INT NULL{$afterCol}")) {
            return false;
        }
    }

    // Sanitize any invalid, blocked, or cross-tenant teacher references (matching runtime isTeacherPermittedForUser policy)
    $sanitizeSql = "UPDATE subjects s
        LEFT JOIN users u ON s.teacher_id = u.id AND s.institution_id = u.institution_id
        SET s.teacher_id = NULL
        WHERE s.teacher_id IS NOT NULL AND (u.id IS NULL OR COALESCE(u.blocked, 1) <> 0 OR u.role NOT IN ('teacher', 'staff', 'hod', 'coordinator'))";
    if (!$conn->query($sanitizeSql)) {
        return false;
    }

    $indexes = [];
    $result = $conn->query("SHOW INDEX FROM subjects");
    while ($result && $row = $result->fetch_assoc()) {
        $indexes[$row['Key_name']] = true;
    }

    if (!isset($indexes['idx_subject_teacher'])) {
        if (!$conn->query("ALTER TABLE subjects ADD KEY idx_subject_teacher (institution_id, teacher_id)")) {
            return false;
        }
    }

    return true;
};
