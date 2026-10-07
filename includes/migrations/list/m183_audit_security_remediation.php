<?php
/**
 * Migration m183: Audit & Authentication Security, Tamper-Evidence, Subject-Ref, and Tenant Uniqueness Remediation
 *
 * Implements:
 * - P1-1 & P1-2: Stable tenant-scoped subject_ref HMAC columns on audit_events and authentication_events.
 * - P1-7: Tamper-evident integrity_hash, integrity_version, and provenance_status on authentication_events.
 * - P1-9: audit_ledger_checkpoints table for tamper-evident ledger integrity and deletion/gap detection.
 * - P1-10: audit_redaction_manifest table for before/after hash manifests of DPA redactions.
 * - P1-13: Tenant-scoped uq_audit_source and uq_auth_source (institution_id, source_table, source_id).
 * - P1-14: ON DELETE RESTRICT on fk_audit_institution to preserve audit history and legal hold evidence.
 */

return function(mysqli $conn): bool {
    require_once __DIR__ . '/../../AuditEventService.php';
    require_once __DIR__ . '/../../AuthenticationEventService.php';

    try {
        $key = AuditEventService::getIntegrityKey();

        // -------------------------------------------------------------
        // 1. audit_events columns and indices
        // -------------------------------------------------------------
        $col = $conn->query("SHOW COLUMNS FROM audit_events LIKE 'subject_ref'");
        if ($col === false) {
            throw new RuntimeException("m183 could not inspect audit_events.subject_ref: " . $conn->error);
        }
        if ($col->num_rows === 0) {
            if (!$conn->query("ALTER TABLE audit_events ADD COLUMN subject_ref CHAR(64) NULL AFTER actor_student_id")) {
                throw new RuntimeException("m183 could not add audit_events.subject_ref: " . $conn->error);
            }
        }

        $idx = $conn->query("SHOW INDEX FROM audit_events WHERE Key_name = 'idx_audit_subject_ref'");
        if ($idx === false) {
            throw new RuntimeException("m183 could not inspect idx_audit_subject_ref: " . $conn->error);
        }
        if ($idx->num_rows === 0) {
            if (!$conn->query("ALTER TABLE audit_events ADD INDEX idx_audit_subject_ref (institution_id, subject_ref)")) {
                throw new RuntimeException("m183 could not add idx_audit_subject_ref: " . $conn->error);
            }
        }

        // Fix uq_audit_source to be tenant-scoped: (institution_id, source_table, source_id)
        $idxSource = $conn->query("SHOW INDEX FROM audit_events WHERE Key_name = 'uq_audit_source'");
        if ($idxSource === false) {
            throw new RuntimeException("m183 could not inspect uq_audit_source: " . $conn->error);
        }
        if ($idxSource->num_rows > 0) {
            $colsInIndex = [];
            while ($r = $idxSource->fetch_assoc()) {
                $colsInIndex[] = $r['Column_name'];
            }
            if (!in_array('institution_id', $colsInIndex, true)) {
                if (!$conn->query("ALTER TABLE audit_events DROP INDEX uq_audit_source")) {
                    throw new RuntimeException("m183 could not drop legacy uq_audit_source: " . $conn->error);
                }
                if (!$conn->query("ALTER TABLE audit_events ADD UNIQUE KEY uq_audit_source (institution_id, source_table, source_id)")) {
                    throw new RuntimeException("m183 could not add tenant-scoped uq_audit_source: " . $conn->error);
                }
            }
        } else {
            if (!$conn->query("ALTER TABLE audit_events ADD UNIQUE KEY uq_audit_source (institution_id, source_table, source_id)")) {
                throw new RuntimeException("m183 could not create uq_audit_source: " . $conn->error);
            }
        }

        // Reconcile fk_audit_institution to ON DELETE RESTRICT
        $fkCheck = $conn->query("SELECT CONSTRAINT_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'audit_events' AND CONSTRAINT_NAME = 'fk_audit_institution'");
        if ($fkCheck === false) {
            throw new RuntimeException("m183 could not check fk_audit_institution: " . $conn->error);
        }
        if ($fkCheck->num_rows > 0) {
            if (!$conn->query("ALTER TABLE audit_events DROP FOREIGN KEY fk_audit_institution")) {
                throw new RuntimeException("m183 could not drop legacy fk_audit_institution: " . $conn->error);
            }
        }
        if (!$conn->query("ALTER TABLE audit_events ADD CONSTRAINT fk_audit_institution FOREIGN KEY (institution_id) REFERENCES institutions(id) ON DELETE RESTRICT")) {
            if (!str_contains($conn->error, 'Duplicate foreign key constraint')) {
                throw new RuntimeException("m183 could not add fk_audit_institution with ON DELETE RESTRICT: " . $conn->error);
            }
        }

        // -------------------------------------------------------------
        // 2. authentication_events columns and indices
        // -------------------------------------------------------------
        $authCols = [
            'subject_ref' => "CHAR(64) NULL AFTER student_id",
            'integrity_hash' => "CHAR(64) NULL AFTER request_id",
            'integrity_version' => "VARCHAR(16) NOT NULL DEFAULT 'v2' AFTER integrity_hash",
            'provenance_status' => "VARCHAR(30) NOT NULL DEFAULT 'live_canonical' AFTER integrity_version",
        ];
        foreach ($authCols as $colName => $def) {
            $check = $conn->query("SHOW COLUMNS FROM authentication_events LIKE '{$colName}'");
            if ($check === false) {
                throw new RuntimeException("m183 could not inspect authentication_events.{$colName}: " . $conn->error);
            }
            if ($check->num_rows === 0) {
                if (!$conn->query("ALTER TABLE authentication_events ADD COLUMN {$colName} {$def}")) {
                    throw new RuntimeException("m183 could not add authentication_events.{$colName}: " . $conn->error);
                }
            }
        }

        $idxAuthSubj = $conn->query("SHOW INDEX FROM authentication_events WHERE Key_name = 'idx_auth_subject_ref'");
        if ($idxAuthSubj === false) {
            throw new RuntimeException("m183 could not inspect idx_auth_subject_ref: " . $conn->error);
        }
        if ($idxAuthSubj->num_rows === 0) {
            if (!$conn->query("ALTER TABLE authentication_events ADD INDEX idx_auth_subject_ref (institution_id, subject_ref)")) {
                throw new RuntimeException("m183 could not add idx_auth_subject_ref: " . $conn->error);
            }
        }

        $idxAuthInteg = $conn->query("SHOW INDEX FROM authentication_events WHERE Key_name = 'idx_auth_integrity'");
        if ($idxAuthInteg === false) {
            throw new RuntimeException("m183 could not inspect idx_auth_integrity: " . $conn->error);
        }
        if ($idxAuthInteg->num_rows === 0) {
            if (!$conn->query("ALTER TABLE authentication_events ADD INDEX idx_auth_integrity (institution_id, integrity_hash)")) {
                throw new RuntimeException("m183 could not add idx_auth_integrity: " . $conn->error);
            }
        }

        // Fix uq_auth_source to be tenant-scoped: (institution_id, source_table, source_id)
        $idxAuthSource = $conn->query("SHOW INDEX FROM authentication_events WHERE Key_name = 'uq_auth_source'");
        if ($idxAuthSource === false) {
            throw new RuntimeException("m183 could not inspect uq_auth_source: " . $conn->error);
        }
        if ($idxAuthSource->num_rows > 0) {
            $colsInAuthIdx = [];
            while ($r = $idxAuthSource->fetch_assoc()) {
                $colsInAuthIdx[] = $r['Column_name'];
            }
            if (!in_array('institution_id', $colsInAuthIdx, true)) {
                if (!$conn->query("ALTER TABLE authentication_events DROP INDEX uq_auth_source")) {
                    throw new RuntimeException("m183 could not drop legacy uq_auth_source: " . $conn->error);
                }
                if (!$conn->query("ALTER TABLE authentication_events ADD UNIQUE KEY uq_auth_source (institution_id, source_table, source_id)")) {
                    throw new RuntimeException("m183 could not add tenant-scoped uq_auth_source: " . $conn->error);
                }
            }
        } else {
            if (!$conn->query("ALTER TABLE authentication_events ADD UNIQUE KEY uq_auth_source (institution_id, source_table, source_id)")) {
                throw new RuntimeException("m183 could not create uq_auth_source: " . $conn->error);
            }
        }

        // -------------------------------------------------------------
        // 3. audit_redaction_manifest table (P1-10)
        // -------------------------------------------------------------
        $sqlManifest = "CREATE TABLE IF NOT EXISTS audit_redaction_manifest (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            institution_id INT NOT NULL,
            event_table VARCHAR(50) NOT NULL,
            event_id BIGINT UNSIGNED NOT NULL,
            dpa_reference VARCHAR(64) NOT NULL,
            operator_user_id INT NOT NULL,
            before_hash CHAR(64) NOT NULL,
            after_hash CHAR(64) NOT NULL,
            reason VARCHAR(255) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_manifest_inst_dpa (institution_id, dpa_reference),
            KEY idx_manifest_event (event_table, event_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        if (!$conn->query($sqlManifest)) {
            throw new RuntimeException("m183 could not create audit_redaction_manifest: " . $conn->error);
        }

        // -------------------------------------------------------------
        // 4. audit_ledger_checkpoints table (P1-9)
        // -------------------------------------------------------------
        $sqlCheckpoints = "CREATE TABLE IF NOT EXISTS audit_ledger_checkpoints (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            institution_id INT NOT NULL,
            store_table VARCHAR(50) NOT NULL DEFAULT 'audit_events',
            first_id BIGINT UNSIGNED NOT NULL,
            last_id BIGINT UNSIGNED NOT NULL,
            record_count INT UNSIGNED NOT NULL,
            checkpoint_hash CHAR(64) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_checkpoint_inst (institution_id, store_table, last_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        if (!$conn->query($sqlCheckpoints)) {
            throw new RuntimeException("m183 could not create audit_ledger_checkpoints: " . $conn->error);
        }

        // -------------------------------------------------------------
        // 5. Backfill subject_ref for audit_events and authentication_events
        // -------------------------------------------------------------
        $resAudit = $conn->query("SELECT id, institution_id, actor_user_id, actor_student_id, target_type, target_id FROM audit_events WHERE subject_ref IS NULL AND institution_id > 0");
        if ($resAudit === false) {
            throw new RuntimeException("m183 could not select audit_events for subject_ref backfill: " . $conn->error);
        }
        $updStmt = $conn->prepare("UPDATE audit_events SET subject_ref = ? WHERE id = ?");
        if (!$updStmt) {
            throw new RuntimeException("m183 could not prepare audit_events subject_ref statement: " . $conn->error);
        }
        while ($row = $resAudit->fetch_assoc()) {
            $instId = (int)$row['institution_id'];
            $sRef = null;
            if (!empty($row['actor_student_id'])) {
                $sRef = AuditEventService::computeSubjectRef($instId, 'student', (int)$row['actor_student_id']);
            } elseif (!empty($row['actor_user_id'])) {
                $sRef = AuditEventService::computeSubjectRef($instId, 'user', (int)$row['actor_user_id']);
            } elseif (in_array($row['target_type'], ['student', 'user', 'staff'], true) && ctype_digit((string)$row['target_id']) && (int)$row['target_id'] > 0) {
                $type = $row['target_type'] === 'student' ? 'student' : 'user';
                $sRef = AuditEventService::computeSubjectRef($instId, $type, (int)$row['target_id']);
            }
            if ($sRef !== null) {
                $rowId = (int)$row['id'];
                $updStmt->bind_param('si', $sRef, $rowId);
                if (!$updStmt->execute()) {
                    $updStmt->close();
                    throw new RuntimeException("m183 failed to update subject_ref for audit_events #{$rowId}: " . $updStmt->error);
                }
            }
        }
        $updStmt->close();

        $resAuth = $conn->query("SELECT id, institution_id, user_id, student_id FROM authentication_events WHERE subject_ref IS NULL AND institution_id > 0");
        if ($resAuth === false) {
            throw new RuntimeException("m183 could not select authentication_events for subject_ref backfill: " . $conn->error);
        }
        $updStmtAuth = $conn->prepare("UPDATE authentication_events SET subject_ref = ? WHERE id = ?");
        if (!$updStmtAuth) {
            throw new RuntimeException("m183 could not prepare authentication_events subject_ref statement: " . $conn->error);
        }
        while ($row = $resAuth->fetch_assoc()) {
            $instId = (int)$row['institution_id'];
            $sRef = null;
            if (!empty($row['student_id'])) {
                $sRef = AuditEventService::computeSubjectRef($instId, 'student', (int)$row['student_id']);
            } elseif (!empty($row['user_id'])) {
                $sRef = AuditEventService::computeSubjectRef($instId, 'user', (int)$row['user_id']);
            }
            if ($sRef !== null) {
                $rowId = (int)$row['id'];
                $updStmtAuth->bind_param('si', $sRef, $rowId);
                if (!$updStmtAuth->execute()) {
                    $updStmtAuth->close();
                    throw new RuntimeException("m183 failed to update subject_ref for authentication_events #{$rowId}: " . $updStmtAuth->error);
                }
            }
        }
        $updStmtAuth->close();

        // -------------------------------------------------------------
        // 6. Explicit legacy status for historical authentication_events
        // -------------------------------------------------------------
        // P1 Finding 1: Unhashed historical records cannot be blessed with synthetic hashes
        // or live_canonical status. Explicitly classify legacy unverified records.
        if ($conn->query("UPDATE authentication_events SET integrity_hash = NULL, integrity_version = 'legacy_unverified', provenance_status = 'legacy_unverified' WHERE integrity_hash IS NULL") === false) {
            throw new RuntimeException("m183 could not set legacy_unverified on unhashed authentication_events: " . $conn->error);
        }

        return true;
    } catch (Throwable $e) {
        error_log("[MIGRATION_ERROR] m183 failed: " . $e->getMessage());
        return false;
    }
};
