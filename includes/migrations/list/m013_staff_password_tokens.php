<?php
/**
 * m013_staff_password_tokens.php
 * Adds hashed, single-use staff password setup/reset tokens.
 */
return function($conn) {
    $sql = "CREATE TABLE IF NOT EXISTS staff_password_tokens (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        institution_id INT NOT NULL,
        user_id INT NOT NULL,
        token_hash CHAR(64) NOT NULL,
        purpose VARCHAR(20) NOT NULL DEFAULT 'reset',
        expires_at DATETIME NOT NULL,
        used_at DATETIME NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_staff_password_token_hash (token_hash),
        INDEX idx_staff_password_user_active (institution_id, user_id, used_at),
        INDEX idx_staff_password_expiry (expires_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sql)) {
        error_log('[MIGRATION_ERROR] Failed to create staff_password_tokens table: ' . $conn->error);
        return false;
    }

    $redactSql = "UPDATE email_queue
        SET status = 'canceled',
            body_html = '[redacted obsolete staff password email]',
            last_error = 'Canceled after migration to one-time staff password links'
        WHERE template_key IN ('staff_credentials', 'staff_password_reset')
          AND status IN ('pending', 'failed')";
    $conn->query($redactSql);

    return true;
};
