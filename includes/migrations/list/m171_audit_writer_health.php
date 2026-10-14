<?php

return function(mysqli $conn): bool {
    $sql = "CREATE TABLE IF NOT EXISTS audit_writer_health (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        failure_source VARCHAR(50) NOT NULL,
        error_code INT NOT NULL DEFAULT 0,
        failure_count BIGINT UNSIGNED NOT NULL DEFAULT 1,
        first_failed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        last_failed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        recovered_at TIMESTAMP NULL DEFAULT NULL,
        last_request_id VARCHAR(64) NULL,
        last_error_summary VARCHAR(255) NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_audit_writer_failure (institution_id, failure_source, error_code),
        KEY idx_audit_writer_open (institution_id, recovered_at, last_failed_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    if (!$conn->query($sql)) {
        throw new RuntimeException('m171 could not create audit_writer_health: ' . $conn->error);
    }
    return true;
};
