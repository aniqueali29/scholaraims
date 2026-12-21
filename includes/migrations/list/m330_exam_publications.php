<?php
return static function (mysqli $conn): bool {
    foreach ([
<<<'SQL'
CREATE TABLE IF NOT EXISTS exam_cycle_authority (
    institution_id INT NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    mode ENUM('pending','managed','paused','cancelled') NOT NULL,
    effective_at DATETIME NOT NULL,
    scope_digest CHAR(64) NOT NULL,
    requested_by INT NOT NULL,
    reason VARCHAR(500) NOT NULL,
    approved_by INT NULL,
    review_reason VARCHAR(500) NULL,
    recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (institution_id,cycle_id,revision),
    CONSTRAINT fk_authority_cycle FOREIGN KEY (institution_id,cycle_id) REFERENCES exam_cycles(institution_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL,
<<<'SQL'
CREATE TABLE IF NOT EXISTS exam_publications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    previous_id BIGINT UNSIGNED NULL,
    state ENUM('pending','published','rejected') NOT NULL DEFAULT 'pending',
    manifest_digest CHAR(64) NOT NULL,
    requested_by INT NOT NULL,
    reason VARCHAR(500) NOT NULL,
    requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    decided_by INT NULL,
    decision_reason VARCHAR(500) NULL,
    decided_at DATETIME NULL,
    UNIQUE KEY uq_publication_scope (institution_id,cycle_id,id),
    UNIQUE KEY uq_publication_revision (institution_id,cycle_id,revision),
    CONSTRAINT fk_publication_cycle FOREIGN KEY (institution_id,cycle_id) REFERENCES exam_cycles(institution_id,id),
    CONSTRAINT fk_publication_prev FOREIGN KEY (institution_id,cycle_id,previous_id) REFERENCES exam_publications(institution_id,cycle_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL,
<<<'SQL'
CREATE TABLE IF NOT EXISTS exam_publication_items (
    institution_id INT NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    publication_id BIGINT UNSIGNED NOT NULL,
    paper_id INT UNSIGNED NOT NULL,
    candidate_id INT UNSIGNED NOT NULL,
    result_revision_id BIGINT UNSIGNED NOT NULL,
    held TINYINT(1) NOT NULL,
    snapshot_json LONGTEXT NOT NULL,
    digest CHAR(64) NOT NULL,
    PRIMARY KEY (institution_id,publication_id,paper_id,candidate_id),
    CONSTRAINT fk_manifest_publication FOREIGN KEY (institution_id,cycle_id,publication_id) REFERENCES exam_publications(institution_id,cycle_id,id),
    CONSTRAINT fk_manifest_candidate FOREIGN KEY (institution_id,cycle_id,candidate_id) REFERENCES exam_candidates(institution_id,cycle_id,id),
    CONSTRAINT fk_manifest_paper FOREIGN KEY (institution_id,cycle_id,paper_id) REFERENCES exam_papers(institution_id,cycle_id,id),
    CONSTRAINT fk_manifest_result FOREIGN KEY (institution_id,result_revision_id) REFERENCES exam_result_revisions(institution_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL,
<<<'SQL'
CREATE TABLE IF NOT EXISTS exam_current_publications (
    institution_id INT NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    publication_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (institution_id,cycle_id),
    CONSTRAINT fk_current_publication FOREIGN KEY (institution_id,cycle_id,publication_id) REFERENCES exam_publications(institution_id,cycle_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL,
    ] as $sql) {
        if (!$conn->query($sql)) return false;
    }
    return true;
};
