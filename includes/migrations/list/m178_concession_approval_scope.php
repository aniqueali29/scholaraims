<?php

return function(mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM fee_exemptions LIKE 'requested_concession_type'");
    if (!$column || $column->num_rows === 0) {
        if (!$conn->query("ALTER TABLE fee_exemptions ADD COLUMN requested_concession_type ENUM('Quarter','Half','Full','Exempted') NOT NULL DEFAULT 'Exempted' AFTER status")) {
            throw new RuntimeException('m178 could not add the requested concession type: ' . $conn->error);
        }
    }

    return true;
};
