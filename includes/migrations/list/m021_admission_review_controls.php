<?php

return function($conn) {
    $columns = [];
    $result = $conn->query("SHOW COLUMNS FROM reg_submissions");
    while ($result && $row = $result->fetch_assoc()) {
        $columns[$row['Field']] = true;
    }

    if (!isset($columns['document_status']) && !$conn->query("ALTER TABLE reg_submissions ADD document_status ENUM('pending','complete','verified','failed') NOT NULL DEFAULT 'pending' AFTER status")) {
        return false;
    }
    if (!isset($columns['archived_at']) && !$conn->query("ALTER TABLE reg_submissions ADD archived_at TIMESTAMP NULL DEFAULT NULL AFTER enrolled_at")) {
        return false;
    }

    $indexes = [];
    $result = $conn->query("SHOW INDEX FROM reg_submissions");
    while ($result && $row = $result->fetch_assoc()) {
        $indexes[$row['Key_name']] = true;
    }
    if (!isset($indexes['idx_reg_submission_archive']) && !$conn->query("ALTER TABLE reg_submissions ADD KEY idx_reg_submission_archive (session_id, archived_at, status)")) {
        return false;
    }

    return true;
};
