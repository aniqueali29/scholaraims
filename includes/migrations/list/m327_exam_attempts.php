<?php
return static function (mysqli $conn): bool {
    foreach ([
<<<'SQL'
CREATE TABLE IF NOT EXISTS exam_attempts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    paper_id INT UNSIGNED NOT NULL,
    candidate_id INT UNSIGNED NOT NULL,
    roster_revision INT UNSIGNED NOT NULL DEFAULT 1,
    attempt_no INT UNSIGNED NOT NULL DEFAULT 1,
    current_revision INT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uq_exam_attempt (institution_id,paper_id,roster_revision,candidate_id,attempt_no),
    UNIQUE KEY uq_attempt_id (institution_id,id),
    CONSTRAINT fk_attempt_roster FOREIGN KEY (institution_id,paper_id,roster_revision,candidate_id)
        REFERENCES exam_paper_roster(institution_id,paper_id,revision,candidate_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL,
<<<'SQL'
CREATE TABLE IF NOT EXISTS exam_result_revisions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    attempt_id BIGINT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    entry_decision_id BIGINT UNSIGNED NOT NULL,
    previous_digest CHAR(64) NOT NULL,
    state ENUM('draft','submitted','verified','returned') NOT NULL,
    actor_id INT NOT NULL,
    marker_id INT NOT NULL,
    recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    result_json LONGTEXT NOT NULL,
    digest CHAR(64) NOT NULL,
    UNIQUE KEY uq_attempt_revision (institution_id,attempt_id,revision),
    UNIQUE KEY uq_exam_revision_id (institution_id,id),
    CONSTRAINT fk_revision_attempt FOREIGN KEY (institution_id,attempt_id) REFERENCES exam_attempts(institution_id,id),
    CONSTRAINT fk_revision_decision FOREIGN KEY (institution_id,entry_decision_id) REFERENCES academic_decisions(institution_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL,
    ] as $sql) {
        if (!$conn->query($sql)) return false;
    }
    return true;
};
