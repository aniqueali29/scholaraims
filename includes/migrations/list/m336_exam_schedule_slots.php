<?php
return static function (mysqli $conn): bool {
    return (bool)$conn->query(<<<'SQL'
CREATE TABLE IF NOT EXISTS exam_schedule_slots (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    paper_id INT UNSIGNED NOT NULL,
    starts_utc DATETIME NOT NULL,
    ends_utc DATETIME NOT NULL,
    room VARCHAR(50) NOT NULL,
    capacity INT UNSIGNED NOT NULL,
    invigilator_id INT NOT NULL,
    created_by INT NOT NULL,
    created_utc DATETIME NOT NULL,
    revoked_by INT NULL,
    revoked_utc DATETIME NULL,
    active_paper INT UNSIGNED GENERATED ALWAYS AS (IF(revoked_utc IS NULL,paper_id,NULL)) STORED,
    UNIQUE KEY uq_schedule_paper (institution_id,active_paper),
    KEY ix_exam_overlap (institution_id,revoked_utc,starts_utc,ends_utc),
    CONSTRAINT fk_schedule_paper FOREIGN KEY (institution_id,cycle_id,paper_id) REFERENCES exam_papers(institution_id,cycle_id,id),
    CONSTRAINT chk_exam_time CHECK (ends_utc>starts_utc AND capacity>0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
};
