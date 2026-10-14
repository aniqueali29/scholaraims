<?php

return function(mysqli $conn): bool {
    $popupColumn = $conn->query("SHOW COLUMNS FROM announcements LIKE 'show_login_popup'");
    if (!$popupColumn) throw new RuntimeException('m151 failed checking popup support: ' . $conn->error);
    if ($popupColumn->num_rows === 0 && !$conn->query("ALTER TABLE announcements ADD COLUMN show_login_popup TINYINT(1) NOT NULL DEFAULT 0 AFTER attachment_path")) {
        throw new RuntimeException('m151 failed adding popup support: ' . $conn->error);
    }

    $delayColumn = $conn->query("SHOW COLUMNS FROM announcements LIKE 'popup_delay_seconds'");
    if (!$delayColumn) throw new RuntimeException('m151 failed checking popup delay support: ' . $conn->error);
    if ($delayColumn->num_rows === 0 && !$conn->query("ALTER TABLE announcements ADD COLUMN popup_delay_seconds TINYINT UNSIGNED NOT NULL DEFAULT 5 AFTER show_login_popup")) {
        throw new RuntimeException('m151 failed adding popup delay support: ' . $conn->error);
    }

    if (!$conn->query("CREATE TABLE IF NOT EXISTS announcement_popup_acknowledgements (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        announcement_id INT NOT NULL,
        user_id INT NOT NULL,
        student_id INT DEFAULT NULL,
        first_presented_at DATETIME NOT NULL,
        acknowledged_at DATETIME DEFAULT NULL,
        viewed_seconds SMALLINT UNSIGNED DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_announcement_popup_account (institution_id, announcement_id, user_id),
        KEY idx_announcement_popup_pending (institution_id, user_id, acknowledged_at, announcement_id),
        KEY idx_announcement_popup_announcement (institution_id, announcement_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")) {
        throw new RuntimeException('m151 failed creating popup acknowledgements: ' . $conn->error);
    }

    return true;
};
