<?php
return static function (mysqli $conn): bool {
    foreach ([
<<<'SQL'
CREATE TABLE IF NOT EXISTS exam_cycles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    session_id INT NOT NULL,
    code VARCHAR(40) NOT NULL,
    exam_type VARCHAR(24) NOT NULL,
    term VARCHAR(60) NOT NULL,
    timezone VARCHAR(64) NOT NULL,
    registration_from DATE NOT NULL,
    registration_until DATE NOT NULL,
    evidence_cutoff DATE NOT NULL,
    reference_day DATE NOT NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_cycle_code (institution_id,session_id,code),
    UNIQUE KEY uq_cycle_id (institution_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL,
<<<'SQL'
CREATE TABLE IF NOT EXISTS exam_papers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    subject_id INT NOT NULL,
    technology_id INT NOT NULL,
    sitting VARCHAR(40) NOT NULL,
    version_id INT UNSIGNED NOT NULL,
    state ENUM('pending','frozen','rejected') NOT NULL DEFAULT 'pending',
    binding_json LONGTEXT NOT NULL,
    digest CHAR(64) NOT NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    reviewer_id INT NULL,
    reviewed_at DATETIME NULL,
    reason VARCHAR(500) NULL,
    current_sitting VARCHAR(40) GENERATED ALWAYS AS (IF(state='rejected',NULL,sitting)) STORED,
    UNIQUE KEY uq_paper_scope (institution_id,cycle_id,subject_id,technology_id,current_sitting),
    UNIQUE KEY uq_paper_id (institution_id,cycle_id,id),
    CONSTRAINT fk_paper_cycle FOREIGN KEY (institution_id,cycle_id) REFERENCES exam_cycles(institution_id,id),
    CONSTRAINT fk_paper_version FOREIGN KEY (institution_id,version_id) REFERENCES academic_policy_versions(institution_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL,
<<<'SQL'
CREATE TABLE IF NOT EXISTS exam_candidates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    student_id INT NOT NULL,
    admission_id INT NOT NULL,
    UNIQUE KEY uq_candidate_student (institution_id,cycle_id,student_id),
    UNIQUE KEY uq_candidate_admission (institution_id,cycle_id,admission_id),
    UNIQUE KEY uq_candidate_id (institution_id,cycle_id,id),
    CONSTRAINT fk_candidate_cycle FOREIGN KEY (institution_id,cycle_id) REFERENCES exam_cycles(institution_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL,
<<<'SQL'
CREATE TABLE IF NOT EXISTS exam_paper_roster (
    institution_id INT NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    paper_id INT UNSIGNED NOT NULL,
    candidate_id INT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    enrollment_json LONGTEXT NOT NULL,
    PRIMARY KEY (institution_id,paper_id,revision,candidate_id),
    CONSTRAINT fk_roster_candidate FOREIGN KEY (institution_id,cycle_id,candidate_id) REFERENCES exam_candidates(institution_id,cycle_id,id),
    CONSTRAINT fk_roster_paper FOREIGN KEY (institution_id,cycle_id,paper_id) REFERENCES exam_papers(institution_id,cycle_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL,
    ] as $sql) {
        if (!$conn->query($sql)) return false;
    }
    return true;
};
