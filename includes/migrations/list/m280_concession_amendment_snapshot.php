<?php

return function (mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM fee_exemptions LIKE 'amendment_snapshot'");
    if (!$column || $column->num_rows === 0) {
        if (!$conn->query("ALTER TABLE fee_exemptions ADD amendment_snapshot JSON NULL AFTER previous_concession_type")) {
            throw new RuntimeException('m280 could not add concession amendment results: ' . $conn->error);
        }
    }
    return true;
};
