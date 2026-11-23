<?php

/** Add the approval-controlled 10% correction for a missed lump-sum tuition discount. */
return static function (mysqli $conn): bool {
    $type = $conn->query("SHOW COLUMNS FROM fee_exemptions LIKE 'requested_concession_type'")->fetch_assoc();
    if ($type && !str_contains((string)$type['Type'], "'LumpSum10'")) {
        if (!$conn->query("ALTER TABLE fee_exemptions MODIFY requested_concession_type ENUM('Quarter','Half','Full','Exempted','None','LumpSum10') NOT NULL DEFAULT 'Exempted'")) {
            throw new RuntimeException('m309 could not add the lump-sum concession type: ' . $conn->error);
        }
    }
    $mode = $conn->query("SHOW COLUMNS FROM fee_exemptions LIKE 'adjustment_mode'")->fetch_assoc();
    if ($mode && !str_contains((string)$mode['Type'], "'paid_lump_sum_10'")) {
        if (!$conn->query("ALTER TABLE fee_exemptions MODIFY adjustment_mode ENUM('standard','paid_advance_two_months','paid_mixed_three_months','future_amendment','settled_reversal','paid_lump_sum_10') NOT NULL DEFAULT 'standard'")) {
            throw new RuntimeException('m309 could not add the paid lump-sum correction mode: ' . $conn->error);
        }
    }
    return true;
};
