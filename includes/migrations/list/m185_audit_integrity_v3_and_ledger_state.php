<?php
/**
 * Migration m185: establish V3 integrity defaults and a signed ledger head.
 *
 * DDL may auto-commit in MySQL. Every step is idempotent and fails closed so a
 * partially applied migration can be run again safely.
 */

require_once __DIR__ . '/../../AuditEventService.php';

return function(mysqli $conn): bool {
    try {
        if (!$conn->query("ALTER TABLE audit_events MODIFY COLUMN integrity_version VARCHAR(32) NULL DEFAULT 'v3'")) {
            throw new RuntimeException('m185 could not set audit V3 default: ' . $conn->error);
        }
        if (!$conn->query("ALTER TABLE authentication_events MODIFY COLUMN integrity_version VARCHAR(32) NULL DEFAULT 'v3', MODIFY COLUMN provenance_status VARCHAR(32) NULL DEFAULT 'live_canonical'")) {
            throw new RuntimeException('m185 could not set authentication V3 defaults: ' . $conn->error);
        }

        $checkpointTable = $conn->query("SHOW TABLES LIKE 'audit_ledger_checkpoints'");
        if ($checkpointTable && $checkpointTable->num_rows > 0) {
            $canonicalColumn = $conn->query("SHOW COLUMNS FROM audit_ledger_checkpoints LIKE 'first_id'");
            if (!$canonicalColumn || $canonicalColumn->num_rows === 0) {
                $legacyTable = $conn->query("SHOW TABLES LIKE 'audit_ledger_checkpoints_pre_v3'");
                if ($legacyTable && $legacyTable->num_rows > 0) {
                    throw new RuntimeException('m185 found both incompatible and preserved checkpoint tables; manual reconciliation is required.');
                }
                if (!$conn->query("RENAME TABLE audit_ledger_checkpoints TO audit_ledger_checkpoints_pre_v3")) {
                    throw new RuntimeException('m185 could not preserve the incompatible checkpoint table: ' . $conn->error);
                }
            }
        }

        $checkpointSql = "CREATE TABLE IF NOT EXISTS audit_ledger_checkpoints (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            institution_id INT NOT NULL,
            store_table VARCHAR(50) NOT NULL DEFAULT 'audit_events',
            first_id BIGINT UNSIGNED NOT NULL,
            last_id BIGINT UNSIGNED NOT NULL,
            record_count INT UNSIGNED NOT NULL,
            checkpoint_hash CHAR(64) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_checkpoint_range (institution_id, store_table, first_id, last_id),
            KEY idx_checkpoint_inst (institution_id, store_table, last_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        if (!$conn->query($checkpointSql)) {
            throw new RuntimeException('m185 could not create the canonical checkpoint table: ' . $conn->error);
        }

        $stateSql = "CREATE TABLE IF NOT EXISTS audit_ledger_state (
            institution_id INT NOT NULL,
            store_table VARCHAR(50) NOT NULL DEFAULT 'audit_events',
            checkpoint_count BIGINT UNSIGNED NOT NULL,
            last_checkpoint_id BIGINT UNSIGNED NOT NULL,
            last_checkpoint_hash CHAR(64) NOT NULL,
            state_signature CHAR(64) NOT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (institution_id, store_table)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        if (!$conn->query($stateSql)) {
            throw new RuntimeException('m185 could not create audit_ledger_state: ' . $conn->error);
        }
        $archiveSql = "CREATE TABLE IF NOT EXISTS audit_ledger_checkpoints_archive (
            archive_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            checkpoint_id BIGINT UNSIGNED NOT NULL,
            institution_id INT NOT NULL,
            store_table VARCHAR(50) NOT NULL,
            first_id BIGINT UNSIGNED NOT NULL,
            last_id BIGINT UNSIGNED NOT NULL,
            record_count INT UNSIGNED NOT NULL,
            checkpoint_hash CHAR(64) NOT NULL,
            original_created_at TIMESTAMP NULL,
            archived_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            archive_reason VARCHAR(100) NOT NULL,
            PRIMARY KEY (archive_id),
            UNIQUE KEY uq_checkpoint_archive (institution_id, store_table, checkpoint_id, checkpoint_hash),
            KEY idx_checkpoint_archive_inst (institution_id, store_table, last_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        if (!$conn->query($archiveSql)) {
            throw new RuntimeException('m185 could not create the checkpoint archive: ' . $conn->error);
        }

        $service = new AuditEventService($conn);
        $institutions = $conn->query("SELECT DISTINCT institution_id FROM audit_events WHERE institution_id > 0 ORDER BY institution_id");
        if ($institutions === false) {
            throw new RuntimeException('m185 could not enumerate audit institutions: ' . $conn->error);
        }
        while ($institution = $institutions->fetch_assoc()) {
            $institutionId = (int)$institution['institution_id'];
            $countStmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM audit_ledger_checkpoints WHERE institution_id = ? AND store_table = 'audit_events'");
            if (!$countStmt) throw new RuntimeException('m185 could not inspect checkpoints: ' . $conn->error);
            $countStmt->bind_param('i', $institutionId);
            $countStmt->execute();
            $checkpointCount = (int)($countStmt->get_result()->fetch_assoc()['cnt'] ?? 0);
            $countStmt->close();

            if ($checkpointCount === 0 && $service->createLedgerCheckpoint($institutionId) === null) {
                throw new RuntimeException("m185 could not establish the ledger baseline for institution {$institutionId}.");
            }

            $headStmt = $conn->prepare("SELECT COUNT(*) AS cnt, MAX(id) AS last_id FROM audit_ledger_checkpoints WHERE institution_id = ? AND store_table = 'audit_events'");
            $headStmt->bind_param('i', $institutionId);
            $headStmt->execute();
            $head = $headStmt->get_result()->fetch_assoc() ?: [];
            $headStmt->close();
            $lastId = (int)($head['last_id'] ?? 0);
            $hashStmt = $conn->prepare("SELECT checkpoint_hash FROM audit_ledger_checkpoints WHERE id = ? AND institution_id = ?");
            $hashStmt->bind_param('ii', $lastId, $institutionId);
            $hashStmt->execute();
            $lastHash = (string)($hashStmt->get_result()->fetch_assoc()['checkpoint_hash'] ?? '');
            $hashStmt->close();
            $checkpointCount = (int)($head['cnt'] ?? 0);
            $payload = "audit_events:{$institutionId}:{$checkpointCount}:{$lastId}:{$lastHash}";
            $signature = hash_hmac('sha256', $payload, AuditEventService::getIntegrityKey());
            $stateStmt = $conn->prepare("INSERT INTO audit_ledger_state (institution_id, store_table, checkpoint_count, last_checkpoint_id, last_checkpoint_hash, state_signature) VALUES (?, 'audit_events', ?, ?, ?, ?) ON DUPLICATE KEY UPDATE checkpoint_count = VALUES(checkpoint_count), last_checkpoint_id = VALUES(last_checkpoint_id), last_checkpoint_hash = VALUES(last_checkpoint_hash), state_signature = VALUES(state_signature), updated_at = CURRENT_TIMESTAMP");
            $stateStmt->bind_param('iiiss', $institutionId, $checkpointCount, $lastId, $lastHash, $signature);
            if (!$stateStmt->execute()) throw new RuntimeException('m185 could not sign ledger state: ' . $stateStmt->error);
            $stateStmt->close();

            $verified = $service->verifyLedgerCheckpoints($institutionId);
            if (!($verified['checkpoints_verified'] ?? false)) {
                $archiveStmt = $conn->prepare("INSERT IGNORE INTO audit_ledger_checkpoints_archive (checkpoint_id, institution_id, store_table, first_id, last_id, record_count, checkpoint_hash, original_created_at, archive_reason) SELECT id, institution_id, store_table, first_id, last_id, record_count, checkpoint_hash, created_at, 'm185_rebaseline' FROM audit_ledger_checkpoints WHERE institution_id = ? AND store_table = 'audit_events'");
                $deleteCp = $conn->prepare("DELETE FROM audit_ledger_checkpoints WHERE institution_id = ? AND store_table = 'audit_events'");
                $deleteState = $conn->prepare("DELETE FROM audit_ledger_state WHERE institution_id = ? AND store_table = 'audit_events'");
                if (!$archiveStmt || !$deleteCp || !$deleteState) {
                    throw new RuntimeException('m185 could not prepare ledger rebaseline statements: ' . $conn->error);
                }
                foreach ([$archiveStmt, $deleteCp, $deleteState] as $statement) {
                    $statement->bind_param('i', $institutionId);
                    if (!$statement->execute()) throw new RuntimeException('m185 could not preserve and reset an invalid ledger: ' . $statement->error);
                    $statement->close();
                }
                if ($service->createLedgerCheckpoint($institutionId) === null) {
                    throw new RuntimeException("m185 could not re-establish the ledger for institution {$institutionId}.");
                }
                $verified = $service->verifyLedgerCheckpoints($institutionId);
                if (!($verified['checkpoints_verified'] ?? false)) {
                    throw new RuntimeException("m185 ledger verification failed for institution {$institutionId} after rebaseline.");
                }
            }
        }
        return true;
    } catch (Throwable $e) {
        error_log('[MIGRATION_ERROR] m185 failed: ' . $e->getMessage());
        return false;
    }
};
