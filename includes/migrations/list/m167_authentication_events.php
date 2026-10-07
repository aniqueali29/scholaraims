<?php

return function(mysqli $conn): bool {
    $sql = "CREATE TABLE IF NOT EXISTS authentication_events (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NULL,
        scope VARCHAR(30) NOT NULL DEFAULT 'platform_unresolved',
        actor_category VARCHAR(30) NOT NULL DEFAULT 'unknown',
        user_id INT NULL,
        student_id INT NULL,
        role_snapshot VARCHAR(50) NULL,
        identifier_masked VARCHAR(255) NOT NULL,
        identifier_hash CHAR(64) NOT NULL,
        event_type VARCHAR(50) NOT NULL,
        authentication_stage VARCHAR(30) NOT NULL DEFAULT 'password',
        outcome VARCHAR(20) NOT NULL,
        reason_code VARCHAR(64) NOT NULL,
        ip_address VARCHAR(45) NOT NULL DEFAULT '0.0.0.0',
        user_agent VARCHAR(512) NOT NULL DEFAULT 'Unknown',
        session_hash CHAR(64) NULL,
        request_id VARCHAR(64) NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        expires_at DATETIME NULL,
        PRIMARY KEY (id),
        KEY idx_auth_inst_created (institution_id, created_at, id),
        KEY idx_auth_identifier_recent (identifier_hash, outcome, created_at),
        KEY idx_auth_ip_recent (ip_address, outcome, created_at),
        KEY idx_auth_category_created (institution_id, actor_category, created_at),
        KEY idx_auth_event_created (institution_id, event_type, outcome, created_at),
        KEY idx_auth_request (request_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sql)) {
        throw new RuntimeException('m167 could not create authentication_events: ' . $conn->error);
    }
    return true;
};

