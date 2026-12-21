<?php

// Also install the review register on sites that already completed m308.
return static function (mysqli $conn): bool {
    if (!$conn->query("CREATE TABLE IF NOT EXISTS payment_reference_conflicts (
    institution_id INT NOT NULL,
    reference_key VARCHAR(150) NOT NULL,
    source_type ENUM('fee_payment','admission_form_voucher') NOT NULL,
    source_id BIGINT UNSIGNED NOT NULL,
    reference_display VARCHAR(150) NOT NULL,
    detected_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    review_status ENUM('pending','reviewed') NOT NULL DEFAULT 'pending',
    PRIMARY KEY (institution_id,reference_key,source_type,source_id),
    CONSTRAINT fk_reference_conflict_institution FOREIGN KEY (institution_id) REFERENCES institutions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")) {
        throw new RuntimeException('Cannot create payment reference conflict register: ' . $conn->error);
    }
    return true;
};
