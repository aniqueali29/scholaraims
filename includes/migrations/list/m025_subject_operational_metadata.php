<?php

return function($conn) {
    $columns = [];
    $result = $conn->query("SHOW COLUMNS FROM subjects");
    while ($result && $row = $result->fetch_assoc()) {
        $columns[$row['Field']] = true;
    }

    if (!isset($columns['subject_type'])) {
        $afterCode = isset($columns['code']) ? " AFTER code" : "";
        if (!$conn->query("ALTER TABLE subjects ADD subject_type VARCHAR(20) NULL{$afterCode}")) {
            return false;
        }
    }

    if (!isset($columns['credit_hours'])) {
        $afterType = isset($columns['subject_type']) || !isset($columns['subject_type']) ? " AFTER subject_type" : "";
        if (!$conn->query("ALTER TABLE subjects ADD credit_hours TINYINT UNSIGNED NULL{$afterType}")) {
            return false;
        }
    }

    if (!isset($columns['weekly_periods'])) {
        $afterCredit = " AFTER credit_hours";
        if (!$conn->query("ALTER TABLE subjects ADD weekly_periods TINYINT UNSIGNED NULL{$afterCredit}")) {
            return false;
        }
    }

    return true;
};
