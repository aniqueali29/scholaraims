<?php

return function(mysqli $conn): bool {
    $legacyIndex = $conn->query("SHOW INDEX FROM attendance WHERE Key_name = 'unique_attendance'");
    if ($legacyIndex && $legacyIndex->num_rows > 0
        && !$conn->query('ALTER TABLE attendance DROP INDEX unique_attendance')) {
        throw new RuntimeException('m164 could not remove the legacy attendance identity: ' . $conn->error);
    }

    $sessionIndex = $conn->query("SHOW INDEX FROM attendance WHERE Key_name = 'uq_attendance_session_student_subject_date'");
    if ((!$sessionIndex || $sessionIndex->num_rows === 0)
        && !$conn->query('ALTER TABLE attendance ADD UNIQUE KEY uq_attendance_session_student_subject_date (institution_id, session_id, student_id, subject_id, date)')) {
        throw new RuntimeException('m164 could not add the session-scoped attendance identity: ' . $conn->error);
    }

    return true;
};
