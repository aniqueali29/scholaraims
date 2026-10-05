<?php

return function(mysqli $conn): bool {
    $constraintExists = static function(string $name) use ($conn): bool {
        $stmt = $conn->prepare(
            'SELECT 1 FROM information_schema.table_constraints
             WHERE constraint_schema = DATABASE()
               AND table_name = \'timetables\'
               AND constraint_name = ?
               AND constraint_type = \'FOREIGN KEY\'
             LIMIT 1'
        );
        $stmt->bind_param('s', $name);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $exists;
    };

    // Zero historically meant "unassigned"; NULL is the canonical representation and
    // permits an ON DELETE SET NULL staff reference.
    if (!$conn->query('UPDATE `timetables` SET `staff_id` = NULL WHERE `staff_id` = 0')) {
        throw new RuntimeException('m155 could not normalize unassigned timetable staff: ' . $conn->error);
    }

    $orphanChecks = [
        'session' => "SELECT COUNT(*) AS total FROM timetables t
                      LEFT JOIN academic_sessions s ON s.id = t.session_id
                     WHERE t.session_id IS NULL OR t.session_id <= 0 OR s.id IS NULL",
        'technology' => "SELECT COUNT(*) AS total FROM timetables t
                         LEFT JOIN technologies tech ON tech.id = t.technology_id
                        WHERE (t.technology_id IS NOT NULL AND t.technology_id > 0 AND tech.id IS NULL)
                           OR ((t.technology_id IS NULL OR t.technology_id <= 0) AND EXISTS (
                               SELECT 1 FROM technologies it
                               JOIN departments idp ON idp.id = it.dept_id
                               WHERE idp.institution_id = t.institution_id
                           ))",
        'staff' => "SELECT COUNT(*) AS total FROM timetables t
                    LEFT JOIN users u ON u.id = t.staff_id
                   WHERE t.staff_id IS NOT NULL AND u.id IS NULL",
    ];
    foreach ($orphanChecks as $label => $sql) {
        $result = $conn->query($sql);
        if (!$result) {
            throw new RuntimeException("m155 could not audit timetable {$label} references: " . $conn->error);
        }
        if ((int)($result->fetch_assoc()['total'] ?? 0) > 0) {
            throw new RuntimeException("m155 refused to add the timetable {$label} foreign key because orphan rows exist.");
        }
    }

    $constraints = [
        'fk_timetables_session' => 'FOREIGN KEY (`session_id`) REFERENCES `academic_sessions` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT',
        'fk_timetables_technology' => 'FOREIGN KEY (`technology_id`) REFERENCES `technologies` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT',
        'fk_timetables_staff' => 'FOREIGN KEY (`staff_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT',
    ];
    foreach ($constraints as $name => $definition) {
        if (!$constraintExists($name) && !$conn->query("ALTER TABLE `timetables` ADD CONSTRAINT `{$name}` {$definition}")) {
            throw new RuntimeException("m155 could not add {$name}: " . $conn->error);
        }
    }

    return true;
};
