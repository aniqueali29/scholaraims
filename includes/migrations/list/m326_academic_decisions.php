<?php
return static function (mysqli $conn): bool {
    return (bool)$conn->query(<<<'SQL'
CREATE TABLE IF NOT EXISTS academic_decisions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    paper_id INT UNSIGNED NOT NULL,
    roster_revision INT UNSIGNED NOT NULL DEFAULT 1,
    candidate_id INT UNSIGNED NOT NULL,
    stage VARCHAR(32) NOT NULL,
    revision INT UNSIGNED NOT NULL,
    status VARCHAR(32) NOT NULL,
    actor_id INT NOT NULL,
    snapshot_json LONGTEXT NOT NULL,
    digest CHAR(64) NOT NULL,
    recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_decision (institution_id,paper_id,roster_revision,candidate_id,stage,revision),
    UNIQUE KEY uq_decision_id (institution_id,id),
    CONSTRAINT fk_decision_roster FOREIGN KEY (institution_id,paper_id,roster_revision,candidate_id)
        REFERENCES exam_paper_roster(institution_id,paper_id,revision,candidate_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
};
