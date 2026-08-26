<?php
/**
 * m015_email_template_overrides.php
 * Adds institution-scoped editable email template overrides.
 */
return function($conn) {
    $sql = "CREATE TABLE IF NOT EXISTS email_template_overrides (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        institution_id INT NOT NULL,
        template_key VARCHAR(100) NOT NULL,
        subject VARCHAR(255) NOT NULL,
        intro TEXT NOT NULL,
        note TEXT NULL,
        button_text VARCHAR(100) NULL,
        button_url TEXT NULL,
        updated_by VARCHAR(255) NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_email_template_institution_key (institution_id, template_key),
        INDEX idx_email_template_institution (institution_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sql)) {
        error_log('[MIGRATION_ERROR] Failed to create email_template_overrides table: ' . $conn->error);
        return false;
    }

    return true;
};
