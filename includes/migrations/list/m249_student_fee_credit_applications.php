<?php

/** Immutable links between emergency credits and official fee payments. */
return function (mysqli $conn): bool {
    if (!$conn->query("CREATE TABLE IF NOT EXISTS student_fee_credit_applications (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        credit_id BIGINT UNSIGNED NOT NULL,
        fee_payment_id INT NOT NULL,
        amount DECIMAL(12,2) NOT NULL,
        applied_by INT DEFAULT NULL,
        applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        reversed_by INT DEFAULT NULL,
        reversed_at DATETIME DEFAULT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_credit_application_payment (institution_id, fee_payment_id),
        KEY idx_credit_applications_credit (institution_id, credit_id, reversed_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")) {
        throw new RuntimeException('m249 could not create student fee credit applications: ' . $conn->error);
    }
    return true;
};
