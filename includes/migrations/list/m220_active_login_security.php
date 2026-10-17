<?php

return function(mysqli $conn): bool {
    $sessionsSql = "CREATE TABLE IF NOT EXISTS active_login_sessions (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        owner_user_id INT NOT NULL,
        owner_student_id INT NULL,
        effective_user_id INT NULL,
        effective_student_id INT NULL,
        session_key_hash CHAR(64) NOT NULL,
        device_key_hash CHAR(64) NOT NULL,
        role_snapshot VARCHAR(50) NOT NULL,
        ip_address VARCHAR(45) NOT NULL DEFAULT '0.0.0.0',
        user_agent VARCHAR(512) NOT NULL DEFAULT 'Unknown',
        device_label VARCHAR(150) NOT NULL DEFAULT 'Unknown device',
        location_country_code CHAR(2) NULL,
        location_country VARCHAR(100) NULL,
        location_region VARCHAR(150) NULL,
        location_city VARCHAR(150) NULL,
        location_latitude DECIMAL(10,7) NULL,
        location_longitude DECIMAL(10,7) NULL,
        location_source VARCHAR(40) NULL,
        authenticated_at DATETIME NOT NULL,
        last_seen_at DATETIME NOT NULL,
        ended_at DATETIME NULL,
        end_reason VARCHAR(40) NULL,
        revoked_at DATETIME NULL,
        revoked_by_user_id INT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_active_login_session_key (session_key_hash),
        KEY idx_active_login_owner (institution_id, owner_user_id, ended_at, last_seen_at),
        KEY idx_active_login_activity (institution_id, ended_at, last_seen_at),
        KEY idx_active_login_device (institution_id, owner_user_id, device_key_hash),
        CONSTRAINT fk_active_login_institution FOREIGN KEY (institution_id) REFERENCES institutions (id) ON DELETE CASCADE,
        CONSTRAINT fk_active_login_owner FOREIGN KEY (owner_user_id) REFERENCES users (id) ON DELETE CASCADE,
        CONSTRAINT fk_active_login_effective_user FOREIGN KEY (effective_user_id) REFERENCES users (id) ON DELETE SET NULL,
        CONSTRAINT fk_active_login_revoker FOREIGN KEY (revoked_by_user_id) REFERENCES users (id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sessionsSql)) {
        throw new RuntimeException('m220 could not create active login session storage: ' . $conn->error);
    }

    $alertsSql = "CREATE TABLE IF NOT EXISTS security_alerts (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        alert_type VARCHAR(50) NOT NULL,
        severity ENUM('notice','warning','critical') NOT NULL DEFAULT 'warning',
        subject_user_id INT NULL,
        subject_student_id INT NULL,
        identifier_masked VARCHAR(255) NOT NULL DEFAULT 'unknown',
        ip_address VARCHAR(45) NOT NULL DEFAULT '0.0.0.0',
        device_label VARCHAR(150) NULL,
        location_country_code CHAR(2) NULL,
        location_country VARCHAR(100) NULL,
        location_region VARCHAR(150) NULL,
        location_city VARCHAR(150) NULL,
        location_latitude DECIMAL(10,7) NULL,
        location_longitude DECIMAL(10,7) NULL,
        occurrence_count INT UNSIGNED NOT NULL DEFAULT 1,
        first_detected_at DATETIME NOT NULL,
        last_detected_at DATETIME NOT NULL,
        dedupe_key CHAR(64) NOT NULL,
        status ENUM('open','acknowledged','resolved') NOT NULL DEFAULT 'open',
        acknowledged_at DATETIME NULL,
        acknowledged_by_user_id INT NULL,
        resolved_at DATETIME NULL,
        resolved_by_user_id INT NULL,
        email_state VARCHAR(30) NOT NULL DEFAULT 'pending',
        email_message_id VARCHAR(64) NULL,
        email_queued_at DATETIME NULL,
        evidence_type VARCHAR(40) NULL,
        evidence_id BIGINT UNSIGNED NULL,
        metadata_json LONGTEXT NULL,
        legal_hold TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_security_alert_dedupe (institution_id, dedupe_key),
        KEY idx_security_alert_status (institution_id, status, last_detected_at, id),
        KEY idx_security_alert_subject (institution_id, subject_user_id, last_detected_at),
        KEY idx_security_alert_email (email_state, last_detected_at, id),
        KEY idx_security_alert_retention (institution_id, legal_hold, last_detected_at, id),
        CONSTRAINT fk_security_alert_institution FOREIGN KEY (institution_id) REFERENCES institutions (id) ON DELETE CASCADE,
        CONSTRAINT fk_security_alert_subject FOREIGN KEY (subject_user_id) REFERENCES users (id) ON DELETE SET NULL,
        CONSTRAINT fk_security_alert_ack_user FOREIGN KEY (acknowledged_by_user_id) REFERENCES users (id) ON DELETE SET NULL,
        CONSTRAINT fk_security_alert_resolve_user FOREIGN KEY (resolved_by_user_id) REFERENCES users (id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($alertsSql)) {
        throw new RuntimeException('m220 could not create security alert storage: ' . $conn->error);
    }

    $deliveriesSql = "CREATE TABLE IF NOT EXISTS security_alert_deliveries (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        security_alert_id BIGINT UNSIGNED NOT NULL,
        recipient_hash CHAR(64) NOT NULL,
        email_message_id VARCHAR(64) NULL,
        delivery_state VARCHAR(30) NOT NULL DEFAULT 'pending',
        queued_at DATETIME NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_security_alert_recipient (security_alert_id, recipient_hash),
        KEY idx_security_alert_delivery_message (institution_id, email_message_id),
        KEY idx_security_alert_delivery_state (delivery_state, id),
        CONSTRAINT fk_security_alert_delivery_institution FOREIGN KEY (institution_id) REFERENCES institutions (id) ON DELETE CASCADE,
        CONSTRAINT fk_security_alert_delivery_alert FOREIGN KEY (security_alert_id) REFERENCES security_alerts (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($deliveriesSql)) {
        throw new RuntimeException('m220 could not create security alert delivery storage: ' . $conn->error);
    }

    return true;
};

