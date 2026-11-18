<?php
return function (mysqli $conn): bool {
    if (!$conn->query("CREATE TABLE IF NOT EXISTS student_credential_slip_status (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        institution_id INT NOT NULL,
        student_id INT NOT NULL,
        session_id INT NOT NULL,
        status ENUM('printed','delivered') NOT NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_by VARCHAR(255) NOT NULL,
        UNIQUE KEY uq_credential_slip_student_session (institution_id, student_id, session_id),
        KEY idx_credential_slip_status (institution_id, session_id, status),
        CONSTRAINT fk_credential_slip_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")) {
        throw new RuntimeException('m286 could not create credential slip tracking: ' . $conn->error);
    }
    return true;
};
