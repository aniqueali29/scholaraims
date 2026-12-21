<?php
return static function (mysqli $conn): bool {
    foreach ([
<<<'SQL'
CREATE TABLE IF NOT EXISTS exam_permit_controls (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    paper_id INT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    state ENUM('pending','active','stopped') NOT NULL,
    actor_id INT NOT NULL,
    reason VARCHAR(500) NOT NULL,
    paper_digest CHAR(64) NOT NULL,
    recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_permit_control (institution_id,paper_id,revision),
    CONSTRAINT fk_permit_paper FOREIGN KEY (institution_id,cycle_id,paper_id) REFERENCES exam_papers(institution_id,cycle_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL,
<<<'SQL'
CREATE TABLE IF NOT EXISTS exam_permits (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    paper_id INT UNSIGNED NOT NULL,
    candidate_id INT UNSIGNED NOT NULL,
    roster_revision INT UNSIGNED NOT NULL DEFAULT 1,
    control_revision INT UNSIGNED NOT NULL,
    entry_decision_id BIGINT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    serial VARCHAR(64) NOT NULL,
    action ENUM('issue','reprint','revoke','replace') NOT NULL,
    actor_id INT NOT NULL,
    reason VARCHAR(500) NOT NULL,
    request_key CHAR(36) NOT NULL,
    request_hash CHAR(64) NOT NULL,
    recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_permit_change (institution_id,paper_id,candidate_id,revision),
    UNIQUE KEY uq_permit_retry (institution_id,request_key,candidate_id),
    CONSTRAINT fk_permit_control FOREIGN KEY (institution_id,paper_id,control_revision)
        REFERENCES exam_permit_controls(institution_id,paper_id,revision),
    CONSTRAINT fk_permit_member FOREIGN KEY (institution_id,paper_id,roster_revision,candidate_id)
        REFERENCES exam_paper_roster(institution_id,paper_id,revision,candidate_id),
    CONSTRAINT fk_permit_entry FOREIGN KEY (institution_id,entry_decision_id) REFERENCES academic_decisions(institution_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL,
    ] as $sql) {
        if (!$conn->query($sql)) return false;
    }
    return true;
};
