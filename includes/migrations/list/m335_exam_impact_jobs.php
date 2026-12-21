<?php
return static function (mysqli $conn): bool {
    return (bool)$conn->query(<<<'SQL'
CREATE TABLE IF NOT EXISTS exam_impact_jobs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    actor_id INT NOT NULL,
    version_id INT UNSIGNED NOT NULL,
    scope_json TEXT NOT NULL,
    state ENUM('queued','running','checking','complete','stale','cancelled') NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 0,
    processed INT UNSIGNED NOT NULL DEFAULT 0,
    checkpoint_json MEDIUMTEXT NULL,
    summary_json TEXT NULL,
    created_utc DATETIME NOT NULL,
    updated_utc DATETIME NOT NULL,
    active_actor INT GENERATED ALWAYS AS (IF(state IN ('queued','running','checking'),actor_id,NULL)) STORED,
    UNIQUE KEY uq_exam_impact_active (institution_id,active_actor),
    KEY ix_exam_impact_owner (institution_id,actor_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL);
};
