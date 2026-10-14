<?php
/**
 * Migration m178: Recalculate and Align All Audit Integrity Hashes
 *
 * Upgrades audit integrity hashes using canonical v2 payloads while preserving
 * provenance, logging unverified legacy records, and flagging mismatches.
 *
 * Implements: LOG-044
 */

return function(mysqli $conn): bool {
    require_once __DIR__ . '/../../AuditEventService.php';

    $counts = AuditEventService::upgradeIntegrityHashes($conn);

    if (($counts['failed'] ?? 0) > 0) {
        error_log("[MIGRATION_ERROR] Migration m178 encountered {$counts['failed']} failure(s).");
        return false;
    }

    return true;
};
