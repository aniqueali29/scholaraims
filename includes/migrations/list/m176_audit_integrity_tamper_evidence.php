<?php
/**
 * Migration m176: Audit Integrity, Referential Constraints & Tamper Evidence
 *
 * Implements:
 * - LOG-043: Foreign key referential integrity on actor and institution references,
 *            preserving snapshots on actor deletion (ON DELETE SET NULL / CASCADE).
 * - LOG-044: Tamper-evidence column and integrity hashes on audit_events.
 */

return function(mysqli $conn): bool {
    // 1. Add integrity_hash column to audit_events if not present
    $colCheck = $conn->query("SHOW COLUMNS FROM audit_events LIKE 'integrity_hash'");
    if (!$colCheck || $colCheck->num_rows === 0) {
        if (!$conn->query("ALTER TABLE audit_events ADD COLUMN integrity_hash VARCHAR(64) NULL AFTER idempotency_key")) {
            throw new RuntimeException("m176 could not add integrity_hash: " . $conn->error);
        }
    }

    $idxCheck = $conn->query("SHOW INDEX FROM audit_events WHERE Key_name = 'idx_audit_integrity'");
    if (!$idxCheck || $idxCheck->num_rows === 0) {
        if (!$conn->query("ALTER TABLE audit_events ADD INDEX idx_audit_integrity (institution_id, integrity_hash)")) {
            throw new RuntimeException("m176 could not add idx_audit_integrity: " . $conn->error);
        }
    }

    // 2. Safe cleanup of orphan references before applying constraints
    $cleanups = [
        "UPDATE audit_events ae LEFT JOIN users u ON ae.actor_user_id = u.id SET ae.actor_user_id = NULL WHERE ae.actor_user_id IS NOT NULL AND u.id IS NULL",
        "UPDATE audit_events ae LEFT JOIN students s ON ae.actor_student_id = s.id SET ae.actor_student_id = NULL WHERE ae.actor_student_id IS NOT NULL AND s.id IS NULL",
        "UPDATE authentication_events ae LEFT JOIN users u ON ae.user_id = u.id SET ae.user_id = NULL WHERE ae.user_id IS NOT NULL AND u.id IS NULL",
        "UPDATE authentication_events ae LEFT JOIN students s ON ae.student_id = s.id SET ae.student_id = NULL WHERE ae.student_id IS NOT NULL AND s.id IS NULL"
    ];
    foreach ($cleanups as $sql) {
        if (!$conn->query($sql)) {
            throw new RuntimeException("m176 orphan cleanup failed: " . $conn->error . " (Query: {$sql})");
        }
    }

    // 3. Add foreign key constraints if not already present
    $fks = [
        [
            'table' => 'audit_events',
            'name' => 'fk_audit_actor_user',
            'sql' => 'ALTER TABLE audit_events ADD CONSTRAINT fk_audit_actor_user FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL'
        ],
        [
            'table' => 'audit_events',
            'name' => 'fk_audit_actor_student',
            'sql' => 'ALTER TABLE audit_events ADD CONSTRAINT fk_audit_actor_student FOREIGN KEY (actor_student_id) REFERENCES students(id) ON DELETE SET NULL'
        ],
        [
            'table' => 'audit_events',
            'name' => 'fk_audit_institution',
            'sql' => 'ALTER TABLE audit_events ADD CONSTRAINT fk_audit_institution FOREIGN KEY (institution_id) REFERENCES institutions(id) ON DELETE CASCADE'
        ],
        [
            'table' => 'authentication_events',
            'name' => 'fk_auth_user',
            'sql' => 'ALTER TABLE authentication_events ADD CONSTRAINT fk_auth_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL'
        ],
        [
            'table' => 'authentication_events',
            'name' => 'fk_auth_student',
            'sql' => 'ALTER TABLE authentication_events ADD CONSTRAINT fk_auth_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE SET NULL'
        ]
    ];
    foreach ($fks as $fk) {
        $check = $conn->query("SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$fk['table']}' AND CONSTRAINT_NAME = '{$fk['name']}'");
        if (!$check) {
            throw new RuntimeException("m176 could not query constraints: " . $conn->error);
        }
        if ($check->num_rows === 0) {
            if (!$conn->query($fk['sql'])) {
                throw new RuntimeException("m176 failed to add constraint {$fk['name']}: " . $conn->error);
            }
        }
    }

    // 4. Backfill HMAC-SHA256 integrity_hash on historical audit_events without one
    require_once __DIR__ . '/../../AuditEventService.php';
    $unhashed = $conn->query("SELECT id, institution_id, actor_category, actor_user_id, actor_student_id,
        actor_name_snapshot, actor_identifier_snapshot, actor_identifier_masked, actor_role_snapshot,
        action_code, module, target_type, target_id, target_label, outcome, severity, retention_class,
        summary, details, changes_json, metadata_json, ip_address, user_agent, request_id,
        idempotency_key, source_table, source_id, created_at
        FROM audit_events WHERE integrity_hash IS NULL");
    if (!$unhashed) {
        throw new RuntimeException("m176 failed to query unhashed audit events: " . $conn->error);
    }
    if ($unhashed->num_rows > 0) {
        $upd = $conn->prepare("UPDATE audit_events SET integrity_hash = ? WHERE id = ?");
        if (!$upd) {
            throw new RuntimeException("m176 failed to prepare hash update: " . $conn->error);
        }
        while ($row = $unhashed->fetch_assoc()) {
            $hash = AuditEventService::computeIntegrityHash($row);
            $id = (int)$row['id'];
            $upd->bind_param("si", $hash, $id);
            if (!$upd->execute()) {
                throw new RuntimeException("m176 failed to update hash for row {$id}: " . $upd->error);
            }
        }
        $upd->close();
    }

    return true;
};
