<?php

return function(mysqli $conn): bool {
    $sql = "CREATE TABLE IF NOT EXISTS security_alert_deliveries (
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

    if (!$conn->query($sql)) {
        throw new RuntimeException('m221 could not create security alert delivery storage: ' . $conn->error);
    }

    return true;
};
