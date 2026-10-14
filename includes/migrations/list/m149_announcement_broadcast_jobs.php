<?php

return function(mysqli $conn): bool {
    $sql = "CREATE TABLE IF NOT EXISTS announcement_broadcast_jobs (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        announcement_id INT NOT NULL,
        messaging_mode ENUM('sms','whatsapp') NOT NULL,
        status ENUM('pending','processing','completed','failed','canceled') NOT NULL DEFAULT 'pending',
        student_cursor INT NOT NULL DEFAULT 0,
        user_cursor INT NOT NULL DEFAULT 0,
        student_done TINYINT(1) NOT NULL DEFAULT 0,
        queued_count INT UNSIGNED NOT NULL DEFAULT 0,
        duplicate_count INT UNSIGNED NOT NULL DEFAULT 0,
        skipped_count INT UNSIGNED NOT NULL DEFAULT 0,
        last_error_code VARCHAR(64) NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        completed_at DATETIME NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_announcement_broadcast (institution_id, announcement_id, messaging_mode),
        KEY idx_announcement_broadcast_due (institution_id, status, updated_at, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    if (!$conn->query($sql)) throw new RuntimeException('m149 failed creating announcement broadcast jobs: ' . $conn->error);
    return true;
};
