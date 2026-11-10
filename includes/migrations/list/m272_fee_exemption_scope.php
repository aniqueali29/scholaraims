<?php

/** Persist the exact fee package scope selected for an approval-based exemption. */
return function (mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM fee_exemptions LIKE 'requested_fee_scope'");
    if (!$column || $column->num_rows === 0) {
        if (!$conn->query("ALTER TABLE fee_exemptions
            ADD COLUMN requested_fee_scope ENUM('admission','tuition','both') NULL AFTER requested_concession_type")) {
            throw new RuntimeException('m272 could not add the fee exemption scope: ' . $conn->error);
        }
    }
    return true;
};
