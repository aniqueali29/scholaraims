<?php
/** Allow immutable concession history while enforcing at most one pending request. */
return function(mysqli $conn): bool {
    $oldIndex = $conn->query("SHOW INDEX FROM fee_exemptions WHERE Key_name = 'uq_fee_exemption_student_session'");
    if ($oldIndex && $oldIndex->num_rows > 0
        && !$conn->query('ALTER TABLE fee_exemptions DROP INDEX uq_fee_exemption_student_session')) {
        throw new RuntimeException('m196 could not remove permanent concession uniqueness: ' . $conn->error);
    }

    $column = $conn->query("SHOW COLUMNS FROM fee_exemptions LIKE 'active_request_key'");
    if (!$column || $column->num_rows === 0) {
        $sql = "ALTER TABLE fee_exemptions ADD COLUMN active_request_key VARCHAR(100)
            GENERATED ALWAYS AS (
                CASE WHEN status = 'pending'
                    THEN CONCAT(institution_id, '_', student_id, '_', session_id)
                    ELSE NULL
                END
            ) STORED AFTER status";
        if (!$conn->query($sql)) {
            throw new RuntimeException('m196 could not add active concession request key: ' . $conn->error);
        }
    }

    $activeIndex = $conn->query("SHOW INDEX FROM fee_exemptions WHERE Key_name = 'uq_fee_exemption_active_request'");
    if (!$activeIndex || $activeIndex->num_rows === 0) {
        if (!$conn->query('ALTER TABLE fee_exemptions ADD UNIQUE KEY uq_fee_exemption_active_request (active_request_key)')) {
            throw new RuntimeException('m196 could not enforce active concession uniqueness: ' . $conn->error);
        }
    }

    return true;
};
