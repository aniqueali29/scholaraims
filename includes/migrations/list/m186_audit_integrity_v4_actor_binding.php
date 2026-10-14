<?php
/**
 * Migration m186: use immutable subject references for new audit signatures.
 *
 * Historical V1-V3 rows remain untouched and continue to verify with their
 * original payload definitions. V4 excludes nullable actor foreign keys from
 * the HMAC and validates any live foreign key against the signed subject_ref.
 */

return function(mysqli $conn): bool {
    if (!$conn->query("ALTER TABLE audit_events MODIFY COLUMN integrity_version VARCHAR(32) NULL DEFAULT 'v4'")) {
        throw new RuntimeException('m186 could not set audit V4 default: ' . $conn->error);
    }
    if (!$conn->query("ALTER TABLE authentication_events MODIFY COLUMN integrity_version VARCHAR(32) NULL DEFAULT 'v4'")) {
        throw new RuntimeException('m186 could not set authentication V4 default: ' . $conn->error);
    }
    return true;
};
