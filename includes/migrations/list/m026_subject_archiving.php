<?php

return function($conn) {
    $columns = [];
    $result = $conn->query("SHOW COLUMNS FROM subjects");
    while ($result && $row = $result->fetch_assoc()) {
        $columns[$row['Field']] = true;
    }

    if (!isset($columns['is_archived'])) {
        $afterCol = isset($columns['weekly_periods']) ? " AFTER weekly_periods" : "";
        if (!$conn->query("ALTER TABLE subjects ADD is_archived TINYINT(1) NOT NULL DEFAULT 0{$afterCol}")) {
            return false;
        }
    }

    if (!isset($columns['archived_at'])) {
        $afterArch = " AFTER is_archived";
        if (!$conn->query("ALTER TABLE subjects ADD archived_at TIMESTAMP NULL DEFAULT NULL{$afterArch}")) {
            return false;
        }
    }

    $indexes = [];
    $result = $conn->query("SHOW INDEX FROM subjects");
    while ($result && $row = $result->fetch_assoc()) {
        $indexes[$row['Key_name']] = true;
    }

    if (!isset($indexes['idx_subject_archive'])) {
        if (!$conn->query("ALTER TABLE subjects ADD KEY idx_subject_archive (institution_id, is_archived)")) {
            return false;
        }
    }

    return true;
};
