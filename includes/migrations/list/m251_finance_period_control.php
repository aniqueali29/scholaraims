<?php

/** Tenant-scoped accounting close date used by every financial posting workflow. */
return function (mysqli $conn): bool {
    if (!$conn->query("CREATE TABLE IF NOT EXISTS finance_period_controls (
        institution_id INT NOT NULL,
        closed_through_date DATE DEFAULT NULL,
        close_reason VARCHAR(500) DEFAULT NULL,
        closed_by INT DEFAULT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (institution_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")) {
        throw new RuntimeException('m251 could not create finance period controls: ' . $conn->error);
    }
    return true;
};
