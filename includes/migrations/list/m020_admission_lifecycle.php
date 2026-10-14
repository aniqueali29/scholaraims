<?php

return function($conn) {
    if (!$conn->query("ALTER TABLE reg_submissions MODIFY status ENUM('pending','under_review','approved','enrolled','rejected','withdrawn','duplicate') NOT NULL DEFAULT 'pending'")) {
        return false;
    }

    $columns = [];
    $result = $conn->query("SHOW COLUMNS FROM reg_submissions");
    while ($result && $row = $result->fetch_assoc()) {
        $columns[$row['Field']] = true;
    }

    if (!isset($columns['student_id']) && !$conn->query("ALTER TABLE reg_submissions ADD student_id INT NULL AFTER evaluation_score")) {
        return false;
    }
    if (!isset($columns['enrolled_at']) && !$conn->query("ALTER TABLE reg_submissions ADD enrolled_at TIMESTAMP NULL DEFAULT NULL AFTER student_id")) {
        return false;
    }

    $indexes = [];
    $result = $conn->query("SHOW INDEX FROM reg_submissions");
    while ($result && $row = $result->fetch_assoc()) {
        $indexes[$row['Key_name']] = true;
    }
    if (!isset($indexes['idx_reg_submission_student']) && !$conn->query("ALTER TABLE reg_submissions ADD KEY idx_reg_submission_student (student_id)")) {
        return false;
    }

    $constraints = [];
    $result = $conn->query("SELECT CONSTRAINT_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'reg_submissions'");
    while ($result && $row = $result->fetch_assoc()) {
        $constraints[$row['CONSTRAINT_NAME']] = true;
    }
    if (!isset($constraints['fk_reg_submission_student']) && !$conn->query("ALTER TABLE reg_submissions ADD CONSTRAINT fk_reg_submission_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE SET NULL")) {
        return false;
    }

    return true;
};
