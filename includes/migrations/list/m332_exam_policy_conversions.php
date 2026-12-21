<?php
return static function (mysqli $conn): bool {
    return (bool)$conn->query(<<<'SQL'
CREATE TABLE IF NOT EXISTS exam_policy_conversions (
    institution_id INT NOT NULL,
    source_id INT UNSIGNED NOT NULL,
    source_digest CHAR(64) NOT NULL,
    version_id INT UNSIGNED NOT NULL,
    mapping_json LONGTEXT NOT NULL,
    mapping_digest CHAR(64) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (institution_id,source_id,source_digest),
    UNIQUE KEY uq_exam_conversion_version (institution_id,version_id),
    CONSTRAINT fk_exam_conversion_version FOREIGN KEY (institution_id,version_id) REFERENCES academic_policy_versions(institution_id,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
};
