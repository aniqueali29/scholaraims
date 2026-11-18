<?php

return function (mysqli $conn): bool {
    if (!$conn->query("CREATE TABLE IF NOT EXISTS student_id_card_status (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        institution_id INT NOT NULL,
        student_id INT NOT NULL,
        session_id INT NOT NULL,
        status ENUM('printed','delivered') NOT NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_by VARCHAR(255) NOT NULL,
        UNIQUE KEY uq_id_card_student_session (institution_id, student_id, session_id),
        KEY idx_id_card_status (institution_id, session_id, status),
        CONSTRAINT fk_id_card_status_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")) {
        throw new RuntimeException('m285 could not create ID card tracking: ' . $conn->error);
    }
    return true;
};
