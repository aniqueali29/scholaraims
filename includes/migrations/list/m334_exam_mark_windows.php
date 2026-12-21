<?php
return static function (mysqli $conn): bool {
    return (bool)$conn->query(<<<'SQL'
CREATE TABLE IF NOT EXISTS exam_mark_windows (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    paper_id INT UNSIGNED NOT NULL,
    marker_id INT NOT NULL,
    opened_by INT NOT NULL,
    starts_utc DATETIME NOT NULL,
    ends_utc DATETIME NOT NULL,
    revoked_by INT NULL,
    revoked_utc DATETIME NULL,
    active_paper INT UNSIGNED GENERATED ALWAYS AS (IF(revoked_utc IS NULL,paper_id,NULL)) STORED,
    UNIQUE KEY uq_exam_active_window (institution_id,active_paper),
    KEY ix_exam_marker (institution_id,marker_id,revoked_utc,ends_utc),
    CHECK (starts_utc < ends_utc)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL);
};
