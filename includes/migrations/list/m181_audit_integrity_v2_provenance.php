<?php
/**
 * Migration m181: Audit Integrity V2 Canonical Upgrade and Provenance
 *
 * Upgrades audit hashes to canonical v2 format while preserving provenance,
 * verifying historical v1 hashes, marking unhashed records as legacy_unverified,
 * and flagging mismatches in audit_integrity_migration_log.
 *
 * Implements: LOG-045
 */

return function(mysqli $conn): bool {
    require_once __DIR__ . '/../../AuditEventService.php';

    $counts = AuditEventService::upgradeIntegrityHashes($conn);

    if (($counts['failed'] ?? 0) > 0) {
        error_log("[MIGRATION_ERROR] Migration m181 encountered {$counts['failed']} failure(s).");
        return false;
    }

    return true;
};
