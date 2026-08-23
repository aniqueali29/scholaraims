<?php
/**
 * m012_email_logs.php
 * Adds institution-scoped email delivery logging.
 */
return function($conn) {
    $logsSql = "CREATE TABLE IF NOT EXISTS email_logs (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        institution_id INT NULL,
        recipient VARCHAR(255) NOT NULL,
        subject VARCHAR(255) NOT NULL,
        template_key VARCHAR(100) NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'failed',
        error_message TEXT NULL,
        sent_at DATETIME NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_email_logs_institution_created (institution_id, created_at),
        INDEX idx_email_logs_status_created (status, created_at),
        INDEX idx_email_logs_recipient_created (recipient, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($logsSql)) {
        error_log('[MIGRATION_ERROR] Failed to create email_logs table: ' . $conn->error);
        return false;
    }

    $queueSql = "CREATE TABLE IF NOT EXISTS email_queue (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        institution_id INT NULL,
        recipient VARCHAR(255) NOT NULL,
        subject VARCHAR(255) NOT NULL,
        template_key VARCHAR(100) NOT NULL,
        body_html MEDIUMTEXT NOT NULL,
        priority VARCHAR(20) NOT NULL DEFAULT 'normal',
        status VARCHAR(20) NOT NULL DEFAULT 'pending',
        attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
        last_error TEXT NULL,
        scheduled_at DATETIME NOT NULL,
        sent_at DATETIME NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_email_queue_status_schedule (status, scheduled_at),
        INDEX idx_email_queue_institution_created (institution_id, created_at),
        INDEX idx_email_queue_priority (priority)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($queueSql)) {
        error_log('[MIGRATION_ERROR] Failed to create email_queue table: ' . $conn->error);
        return false;
    }

    return true;
};
