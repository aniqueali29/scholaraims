<?php

return function(mysqli $conn): bool {
    $auditColumn = $conn->query("SHOW COLUMNS FROM audit_events LIKE 'actor_identifier_snapshot'");
    if (!$auditColumn || $auditColumn->num_rows === 0) {
        if (!$conn->query("ALTER TABLE audit_events ADD COLUMN actor_identifier_snapshot VARCHAR(255) NULL AFTER actor_name_snapshot")) {
            throw new RuntimeException('m169 could not add audit identifier snapshots: ' . $conn->error);
        }
    }

    $authColumn = $conn->query("SHOW COLUMNS FROM authentication_events LIKE 'identifier_snapshot'");
    if (!$authColumn || $authColumn->num_rows === 0) {
        if (!$conn->query("ALTER TABLE authentication_events ADD COLUMN identifier_snapshot VARCHAR(255) NULL AFTER identifier_masked")) {
            throw new RuntimeException('m169 could not add authentication identifier snapshots: ' . $conn->error);
        }
    }

    if (!$conn->query("UPDATE audit_events ae
                       JOIN users u ON u.id = ae.actor_user_id AND u.institution_id = ae.institution_id
                       SET ae.actor_identifier_snapshot = u.email
                       WHERE ae.actor_identifier_snapshot IS NULL")) {
        throw new RuntimeException('m169 could not backfill audit identifier snapshots: ' . $conn->error);
    }

    if (!$conn->query("UPDATE authentication_events ae
                       JOIN users u ON u.id = ae.user_id AND u.institution_id = ae.institution_id
                       SET ae.identifier_snapshot = u.email
                       WHERE ae.identifier_snapshot IS NULL")) {
        throw new RuntimeException('m169 could not backfill authentication identifier snapshots: ' . $conn->error);
    }
    return true;
};
