<?php
return static function (mysqli $conn): bool {
    return (bool)$conn->query(<<<'SQL'
CREATE TABLE IF NOT EXISTS academic_policy_pilots (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    version_id INT UNSIGNED NOT NULL,
    technology_id INT NOT NULL,
    session_id INT NOT NULL,
    subject_id INT NOT NULL,
    starts_on DATE NOT NULL,
    ends_before DATE NOT NULL,
    snapshot_json LONGTEXT NOT NULL,
    digest CHAR(64) NOT NULL,
    state ENUM('pending','approved','rejected','stopped') NOT NULL DEFAULT 'pending',
    requested_by INT NOT NULL,
    requested_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_by INT NULL,
    reviewed_at DATETIME NULL,
    reason VARCHAR(500) NULL,
    stopped_by INT NULL,
    stopped_at DATETIME NULL,
    stop_reason VARCHAR(500) NULL,
    KEY idx_pilot_scope (institution_id,session_id,technology_id,subject_id,state),
    CONSTRAINT fk_pilot_version FOREIGN KEY (institution_id,version_id)
        REFERENCES academic_policy_versions(institution_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
};
