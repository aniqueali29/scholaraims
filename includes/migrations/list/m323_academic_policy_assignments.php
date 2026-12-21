<?php
return static function (mysqli $conn): bool {
    return (bool)$conn->query(<<<'SQL'
CREATE TABLE IF NOT EXISTS academic_policy_assignments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    institution_id INT NOT NULL,
    version_id INT UNSIGNED NOT NULL,
    technology_id INT NOT NULL DEFAULT 0,
    session_id INT NOT NULL DEFAULT 0,
    subject_id INT NOT NULL DEFAULT 0,
    starts_on DATE NOT NULL,
    ends_before DATE NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    withdrawn_at DATETIME NULL,
    withdrawn_by INT NULL,
    PRIMARY KEY (id),
    KEY idx_apa_scope (institution_id,withdrawn_at,technology_id,session_id,subject_id,starts_on),
    KEY idx_apa_version (institution_id,version_id),
    CONSTRAINT fk_apa_version FOREIGN KEY (institution_id,version_id)
        REFERENCES academic_policy_versions(institution_id,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
};
