<?php

/** Repair legacy overlaps and enforce one active stock audit per institution. */
return function (mysqli $conn): bool {
    $exists = $conn->query("SHOW TABLES LIKE 'library_audit_sessions'");
    if (!$exists || $exists->num_rows === 0) {
        throw new RuntimeException('m245 requires missing table library_audit_sessions.');
    }

    $conn->begin_transaction();
    try {
        $groups = $conn->query("SELECT institution_id FROM library_audit_sessions WHERE status = 'in_progress' GROUP BY institution_id HAVING COUNT(*) > 1 FOR UPDATE");
        while ($group = $groups->fetch_assoc()) {
            $institutionId = (int)$group['institution_id'];
            $stmt = $conn->prepare("SELECT id FROM library_audit_sessions WHERE institution_id = ? AND status = 'in_progress' ORDER BY CASE WHEN session_name LIKE 'E2E%' OR session_name LIKE 'DEV_TEST%' THEN 1 ELSE 0 END ASC, id DESC FOR UPDATE");
            $stmt->bind_param('i', $institutionId);
            $stmt->execute();
            $ids = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'id'));
            $stmt->close();
            array_shift($ids); // Keep the newest non-test session, if one exists.
            foreach ($ids as $id) {
                $cancel = $conn->prepare("UPDATE library_audit_sessions SET status = 'cancelled', completed_at = COALESCE(completed_at, NOW()), notes = CONCAT_WS(' | ', NULLIF(notes, ''), 'Automatically closed by m245: overlapping active audit repair') WHERE id = ? AND institution_id = ? AND status = 'in_progress'");
                $cancel->bind_param('ii', $id, $institutionId);
                if (!$cancel->execute()) {
                    throw new RuntimeException('m245 could not close an overlapping audit: ' . $cancel->error);
                }
                $cancel->close();
            }
        }

        $column = $conn->query("SHOW COLUMNS FROM library_audit_sessions LIKE 'active_institution_id'");
        if (!$column || $column->num_rows === 0) {
            if (!$conn->query("ALTER TABLE library_audit_sessions ADD COLUMN active_institution_id INT GENERATED ALWAYS AS (CASE WHEN status = 'in_progress' THEN institution_id ELSE NULL END) STORED")) {
                throw new RuntimeException('m245 could not add active audit ownership column: ' . $conn->error);
            }
        }

        $index = $conn->query("SHOW INDEX FROM library_audit_sessions WHERE Key_name = 'uq_lib_audit_one_active'");
        if (!$index || $index->num_rows === 0) {
            if (!$conn->query('ALTER TABLE library_audit_sessions ADD UNIQUE INDEX uq_lib_audit_one_active (active_institution_id)')) {
                throw new RuntimeException('m245 could not enforce one active audit per institution: ' . $conn->error);
            }
        }

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    return true;
};
