<?php
return static function (mysqli $conn): bool {
    return (bool)$conn->query(<<<'SQL'
CREATE TABLE IF NOT EXISTS exam_roster_additions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    paper_id INT UNSIGNED NOT NULL,
    admission_id INT NOT NULL,
    snapshot_json LONGTEXT NOT NULL,
    digest CHAR(64) NOT NULL,
    requested_by INT NOT NULL,
    reason VARCHAR(500) NOT NULL,
    requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    state ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    decided_by INT NULL,
    decision_reason VARCHAR(500) NULL,
    decided_at DATETIME NULL,
    open_admission INT GENERATED ALWAYS AS (IF(state='rejected',NULL,admission_id)) STORED,
    UNIQUE KEY uq_exam_roster_addition (institution_id,paper_id,open_admission),
    KEY idx_exam_addition_cycle (institution_id,cycle_id,state),
    CONSTRAINT fk_exam_addition_paper FOREIGN KEY (institution_id,cycle_id,paper_id) REFERENCES exam_papers(institution_id,cycle_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
};
