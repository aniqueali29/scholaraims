<?php
return static function (mysqli $conn): bool {
    return (bool)$conn->query(<<<'SQL'
CREATE TABLE IF NOT EXISTS exam_entry_exceptions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    paper_id INT UNSIGNED NOT NULL,
    candidate_id INT UNSIGNED NOT NULL,
    roster_revision INT UNSIGNED NOT NULL DEFAULT 1,
    rule_key VARCHAR(32) NOT NULL,
    evidence_digest CHAR(64) NOT NULL,
    source_decision_id BIGINT UNSIGNED NOT NULL,
    expires_on DATE NOT NULL,
    requested_by INT NOT NULL,
    justification VARCHAR(500) NOT NULL,
    evidence_reference VARCHAR(120) NOT NULL,
    requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    state ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    reviewed_by INT DEFAULT NULL,
    review_reason VARCHAR(500) DEFAULT NULL,
    reviewed_at TIMESTAMP NULL DEFAULT NULL,
    revoked_by INT DEFAULT NULL,
    revoked_at TIMESTAMP NULL DEFAULT NULL,
    revoke_reason VARCHAR(500) DEFAULT NULL,
    KEY idx_exception_scope (institution_id,paper_id,candidate_id,rule_key,id),
    CONSTRAINT fk_exception_member FOREIGN KEY (institution_id,paper_id,roster_revision,candidate_id)
        REFERENCES exam_paper_roster(institution_id,paper_id,revision,candidate_id),
    CONSTRAINT fk_exception_source FOREIGN KEY (institution_id,source_decision_id) REFERENCES academic_decisions(institution_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
};
