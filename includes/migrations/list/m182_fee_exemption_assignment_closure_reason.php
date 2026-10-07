<?php

return function(mysqli $conn): bool {
    $tableCheck = $conn->query("SHOW TABLES LIKE 'fee_exemption_assignees'");
    if (!$tableCheck || $tableCheck->num_rows === 0) {
        return true;
    }

    $colCheck = $conn->query("SHOW COLUMNS FROM fee_exemption_assignees LIKE 'closure_reason'");
    if (!$colCheck || $colCheck->num_rows === 0) {
        $alter = "ALTER TABLE fee_exemption_assignees
            ADD COLUMN closure_reason ENUM('reassigned', 'peer_decided', 'legacy_unknown') NULL DEFAULT NULL
            AFTER assignment_status";
        if (!$conn->query($alter)) {
            throw new RuntimeException('m182 could not add closure_reason to fee_exemption_assignees: ' . $conn->error);
        }
    }

    // Safe fail-closed legacy backfill:
    // 1. Closed assignments on pending requests: 'reassigned'
    $backfillPending = "UPDATE fee_exemption_assignees fea
        INNER JOIN fee_exemptions fe ON fe.id = fea.exemption_id AND fe.institution_id = fea.institution_id
        SET fea.closure_reason = 'reassigned'
        WHERE fea.assignment_status = 'closed'
          AND fe.status = 'pending'
          AND fea.closure_reason IS NULL";
    if (!$conn->query($backfillPending)) {
        throw new RuntimeException('m182 could not backfill pending closed assignments: ' . $conn->error);
    }

    // 2. Existing closed assignments on already-decided requests: 'legacy_unknown' (fail-closed)
    $backfillDecided = "UPDATE fee_exemption_assignees fea
        INNER JOIN fee_exemptions fe ON fe.id = fea.exemption_id AND fe.institution_id = fea.institution_id
        SET fea.closure_reason = 'legacy_unknown'
        WHERE fea.assignment_status = 'closed'
          AND fe.status IN ('approved', 'rejected')
          AND fea.closure_reason IS NULL";
    if (!$conn->query($backfillDecided)) {
        throw new RuntimeException('m182 could not backfill decided closed assignments: ' . $conn->error);
    }

    return true;
};
