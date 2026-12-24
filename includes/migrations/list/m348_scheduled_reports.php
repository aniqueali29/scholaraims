<?php
return static function (mysqli $conn): bool {
    return $conn->query("CREATE TABLE IF NOT EXISTS staff_report_schedules (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    user_id INT NOT NULL,
    session_id INT NOT NULL,
    report_type VARCHAR(32) NOT NULL,
    frequency VARCHAR(10) NOT NULL,
    day_number TINYINT UNSIGNED NOT NULL,
    local_time CHAR(5) NOT NULL,
    timezone VARCHAR(64) NOT NULL,
    notify_email TINYINT NOT NULL DEFAULT 0,
    enabled TINYINT NOT NULL DEFAULT 1,
    next_utc DATETIME NOT NULL,
    INDEX ix_report_due (institution_id,enabled,next_utc),
    INDEX ix_report_owner (institution_id,user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4") && $conn->query("CREATE TABLE IF NOT EXISTS staff_report_runs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    user_id INT NOT NULL,
    schedule_id BIGINT UNSIGNED NOT NULL,
    report_type VARCHAR(32) NOT NULL,
    created_utc DATETIME NOT NULL,
    state VARCHAR(16) NOT NULL,
    details VARCHAR(180) NOT NULL,
    snapshot MEDIUMTEXT,
    mail_state VARCHAR(48) DEFAULT NULL,
    mail_id VARCHAR(80) DEFAULT NULL,
    INDEX ix_report_history (institution_id,user_id,id),
    INDEX ix_report_cleanup (institution_id,created_utc)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
