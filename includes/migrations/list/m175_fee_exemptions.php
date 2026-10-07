<?php

return function(mysqli $conn): bool {
    $sql = "CREATE TABLE IF NOT EXISTS fee_exemptions (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        session_id INT NOT NULL,
        student_id INT NOT NULL,
        admission_id INT NOT NULL,
        status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
        reason VARCHAR(500) NOT NULL,
        authority_reference VARCHAR(150) NOT NULL,
        requested_by_user_id INT NULL,
        approved_by_user_id INT NULL,
        rejected_by_user_id INT NULL,
        rejection_reason VARCHAR(500) NULL,
        requested_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        approved_at DATETIME NULL,
        rejected_at DATETIME NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_fee_exemption_student_session (institution_id, student_id, session_id),
        KEY idx_fee_exemption_queue (institution_id, status, requested_at),
        KEY idx_fee_exemption_admission (institution_id, admission_id),
        CONSTRAINT fk_fee_exemption_institution FOREIGN KEY (institution_id) REFERENCES institutions(id) ON DELETE RESTRICT,
        CONSTRAINT fk_fee_exemption_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT,
        CONSTRAINT fk_fee_exemption_admission FOREIGN KEY (admission_id) REFERENCES student_admissions(id) ON DELETE RESTRICT,
        CONSTRAINT fk_fee_exemption_session FOREIGN KEY (session_id) REFERENCES academic_sessions(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    if (!$conn->query($sql)) {
        throw new RuntimeException('m175 could not create fee_exemptions: ' . $conn->error);
    }

    $status = $conn->query("SHOW COLUMNS FROM fee_invoices LIKE 'status'");
    $statusRow = $status ? $status->fetch_assoc() : null;
    if ($statusRow && !str_contains((string)$statusRow['Type'], "'exempted'")) {
        if (!$conn->query("ALTER TABLE fee_invoices MODIFY status ENUM('paid','partial','unpaid','overdue','cancelled','exempted') DEFAULT 'unpaid'")) {
            throw new RuntimeException('m175 could not add exempted invoice status: ' . $conn->error);
        }
    }

    return true;
};
