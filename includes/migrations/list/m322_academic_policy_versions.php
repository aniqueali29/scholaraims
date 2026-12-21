<?php
return static function (mysqli $conn): bool {
    $schema = <<<'SQL'
CREATE TABLE IF NOT EXISTS academic_policies (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    institution_id INT NOT NULL,
    code VARCHAR(40) NOT NULL,
    family VARCHAR(32) NOT NULL DEFAULT 'examination',
    PRIMARY KEY (id),
    UNIQUE KEY uq_policy_tenant (institution_id,id),
    UNIQUE KEY uq_policy_code (institution_id,family,code),
    CONSTRAINT fk_academic_policy_owner FOREIGN KEY (institution_id) REFERENCES institutions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academic_policy_versions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    institution_id INT NOT NULL,
    policy_id INT UNSIGNED NOT NULL,
    version_no INT UNSIGNED NOT NULL,
    author_id INT NOT NULL,
    evaluator VARCHAR(40) NOT NULL,
    definition_json LONGTEXT NOT NULL,
    digest CHAR(64) NOT NULL,
    state ENUM('draft','submitted','approved','rejected','superseded') NOT NULL DEFAULT 'draft',
    simulation_json LONGTEXT NULL,
    review_digest CHAR(64) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    submitted_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_policy_version_tenant (institution_id,id),
    UNIQUE KEY uq_policy_version_number (institution_id,policy_id,version_no),
    KEY idx_policy_review_queue (institution_id,state,id),
    CONSTRAINT fk_policy_version_owner FOREIGN KEY (institution_id,policy_id) REFERENCES academic_policies(institution_id,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academic_policy_reviews (
    institution_id INT NOT NULL,
    version_id INT UNSIGNED NOT NULL,
    reviewer_id INT NOT NULL,
    decision ENUM('approved','rejected') NOT NULL,
    reason VARCHAR(500) NOT NULL,
    review_digest CHAR(64) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (institution_id,version_id),
    CONSTRAINT fk_policy_review_owner FOREIGN KEY (institution_id,version_id) REFERENCES academic_policy_versions(institution_id,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL;
    foreach (explode(';', $schema) as $statement) {
        if (trim($statement) !== '' && !$conn->query($statement)) return false;
    }
    return true;
};
