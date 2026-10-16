<?php

return function(mysqli $conn): bool {
    $sql = "CREATE TABLE IF NOT EXISTS student_email_change_requests (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        student_id INT NOT NULL,
        user_id INT NOT NULL,
        new_email VARCHAR(255) NOT NULL,
        otp_hash VARCHAR(255) DEFAULT NULL,
        status ENUM('pending_delivery','pending','verified','expired','cancelled') NOT NULL DEFAULT 'pending_delivery',
        attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
        expires_at DATETIME NOT NULL,
        sent_at DATETIME DEFAULT NULL,
        verified_at DATETIME DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_student_email_change_pending (institution_id, student_id, user_id, status, expires_at),
        KEY idx_student_email_change_verified (institution_id, student_id, user_id, status, verified_at),
        KEY idx_student_email_change_email (institution_id, new_email),
        CONSTRAINT fk_student_email_change_institution FOREIGN KEY (institution_id) REFERENCES institutions (id) ON DELETE CASCADE,
        CONSTRAINT fk_student_email_change_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE,
        CONSTRAINT fk_student_email_change_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

    if (!$conn->query($sql)) {
        throw new RuntimeException('m219 could not create student email verification storage: ' . $conn->error);
    }

    return true;
};
