<?php

/** Preserve approved concessions while allowing separately approved future-only amendments. */
return function (mysqli $conn): bool {
    $type = $conn->query("SHOW COLUMNS FROM fee_exemptions LIKE 'requested_concession_type'")->fetch_assoc();
    if ($type && !str_contains((string)$type['Type'], "'None'")) {
        if (!$conn->query("ALTER TABLE fee_exemptions MODIFY requested_concession_type ENUM('Quarter','Half','Full','Exempted','None') NOT NULL DEFAULT 'Exempted'")) {
            throw new RuntimeException('m279 could not add concession removal target: ' . $conn->error);
        }
    }
    $mode = $conn->query("SHOW COLUMNS FROM fee_exemptions LIKE 'adjustment_mode'")->fetch_assoc();
    if ($mode && !str_contains((string)$mode['Type'], "'future_amendment'")) {
        if (!$conn->query("ALTER TABLE fee_exemptions MODIFY adjustment_mode ENUM('standard','paid_advance_two_months','paid_mixed_three_months','future_amendment') NOT NULL DEFAULT 'standard'")) {
            throw new RuntimeException('m279 could not add future amendment mode: ' . $conn->error);
        }
    }
    $previous = $conn->query("SHOW COLUMNS FROM fee_exemptions LIKE 'previous_concession_type'");
    if (!$previous || $previous->num_rows === 0) {
        if (!$conn->query("ALTER TABLE fee_exemptions ADD previous_concession_type VARCHAR(50) NULL AFTER requested_concession_type")) {
            throw new RuntimeException('m279 could not snapshot the previous concession: ' . $conn->error);
        }
    }
    return true;
};
