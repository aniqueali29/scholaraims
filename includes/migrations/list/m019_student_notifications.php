<?php

return function($conn) {
    return (bool)$conn->query("CREATE TABLE IF NOT EXISTS student_notifications (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        student_id INT NOT NULL,
        source_type VARCHAR(32) NOT NULL,
        source_id INT NOT NULL,
        title VARCHAR(255) NOT NULL,
        message VARCHAR(500) NOT NULL DEFAULT '',
        route VARCHAR(100) NOT NULL,
        is_read TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        read_at TIMESTAMP NULL DEFAULT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_student_source (student_id, source_type, source_id),
        KEY idx_student_notifications_unread (institution_id, student_id, is_read, created_at),
        KEY idx_student_notifications_source (institution_id, source_type, source_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
};
