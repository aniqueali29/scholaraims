<?php

/** Add fail-closed ownership constraints to gate attendance without deleting history. */
return function(mysqli $conn): bool {
    $orphanSql = "SELECT COUNT(*) AS total
                  FROM global_attendance ga
                  LEFT JOIN institutions i ON i.id = ga.institution_id
                  LEFT JOIN students s ON s.id = ga.student_id
                  LEFT JOIN academic_sessions ac ON ac.id = ga.session_id
                  WHERE i.id IS NULL OR s.id IS NULL
                     OR (ga.session_id IS NOT NULL AND ac.id IS NULL)
                     OR s.institution_id <> ga.institution_id
                     OR (ac.id IS NOT NULL AND ac.institution_id <> ga.institution_id)";
    $orphanResult = $conn->query($orphanSql);
    if (!$orphanResult) throw new RuntimeException('m240 could not audit global attendance ownership: ' . $conn->error);
    $orphans = (int)($orphanResult->fetch_assoc()['total'] ?? 0);
    if ($orphans > 0) {
        throw new RuntimeException("m240 refused to add constraints: {$orphans} orphaned or cross-tenant global attendance row(s) require manual reconciliation.");
    }

    $hasIndex = static function(mysqli $db, string $index): bool {
        $stmt = $db->prepare("SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'global_attendance' AND index_name = ? LIMIT 1");
        $stmt->bind_param('s', $index);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        return $exists;
    };
    if (!$hasIndex($conn, 'idx_ga_session') && !$conn->query('ALTER TABLE global_attendance ADD INDEX idx_ga_session (session_id)')) {
        throw new RuntimeException('m240 could not index global attendance sessions: ' . $conn->error);
    }

    $constraints = [
        'fk_ga_institution' => 'ALTER TABLE global_attendance ADD CONSTRAINT fk_ga_institution FOREIGN KEY (institution_id) REFERENCES institutions(id) ON DELETE RESTRICT ON UPDATE RESTRICT',
        'fk_ga_student' => 'ALTER TABLE global_attendance ADD CONSTRAINT fk_ga_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT ON UPDATE RESTRICT',
        'fk_ga_session' => 'ALTER TABLE global_attendance ADD CONSTRAINT fk_ga_session FOREIGN KEY (session_id) REFERENCES academic_sessions(id) ON DELETE RESTRICT ON UPDATE RESTRICT',
    ];
    foreach ($constraints as $name => $sql) {
        $stmt = $conn->prepare("SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema = DATABASE() AND table_name = 'global_attendance' AND constraint_name = ? AND constraint_type = 'FOREIGN KEY' LIMIT 1");
        $stmt->bind_param('s', $name);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        if (!$exists && !$conn->query($sql)) throw new RuntimeException("m240 could not add {$name}: " . $conn->error);
    }
    return true;
};
