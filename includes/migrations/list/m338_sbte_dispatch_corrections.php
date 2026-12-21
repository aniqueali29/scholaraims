<?php
return static function(mysqli $conn): bool {
    return $conn->query(<<<'SQL'
CREATE TABLE IF NOT EXISTS sbte_dispatch_corrections (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    institution_id INT NOT NULL,
    registration_id BIGINT UNSIGNED NOT NULL,
    revision CHAR(64) NOT NULL,
    before_json LONGTEXT NOT NULL,
    proposed_json LONGTEXT NOT NULL,
    reason VARCHAR(500) NOT NULL,
    requested_by INT NOT NULL,
    requested_at DATETIME NOT NULL,
    state ENUM('pending','approved','rejected','withdrawn') NOT NULL DEFAULT 'pending',
    decided_by INT NULL,
    decided_at DATETIME NULL,
    decision_note VARCHAR(500) NULL,
    pending_registration BIGINT UNSIGNED GENERATED ALWAYS AS (IF(state='pending',registration_id,NULL)) STORED,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sbte_pending (institution_id,pending_registration),
    KEY ix_sbte_queue (institution_id,state,id),
    KEY ix_sbte_requester (institution_id,requested_by,id),
    CHECK (state NOT IN ('approved','rejected') OR decided_by<>requested_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
};
