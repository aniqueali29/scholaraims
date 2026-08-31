<?php

return function($conn) {
    $columns = [];
    $result = $conn->query("SHOW COLUMNS FROM reg_submissions");
    while ($result && $row = $result->fetch_assoc()) $columns[$row['Field']] = true;

    if (!isset($columns['assigned_to_user_id']) && !$conn->query("ALTER TABLE reg_submissions ADD assigned_to_user_id INT NULL AFTER document_status")) return false;
    if (!isset($columns['assigned_at']) && !$conn->query("ALTER TABLE reg_submissions ADD assigned_at TIMESTAMP NULL DEFAULT NULL AFTER assigned_to_user_id")) return false;

    $indexes = [];
    $result = $conn->query("SHOW INDEX FROM reg_submissions");
    while ($result && $row = $result->fetch_assoc()) $indexes[$row['Key_name']] = true;
    if (!isset($indexes['idx_reg_submission_assignee']) && !$conn->query("ALTER TABLE reg_submissions ADD KEY idx_reg_submission_assignee (session_id, assigned_to_user_id, status)")) return false;

    $constraints = [];
    $result = $conn->query("SELECT CONSTRAINT_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'reg_submissions'");
    while ($result && $row = $result->fetch_assoc()) $constraints[$row['CONSTRAINT_NAME']] = true;
    if (!isset($constraints['fk_reg_submission_assignee']) && !$conn->query("ALTER TABLE reg_submissions ADD CONSTRAINT fk_reg_submission_assignee FOREIGN KEY (assigned_to_user_id) REFERENCES users(id) ON DELETE SET NULL")) return false;

    return true;
};
