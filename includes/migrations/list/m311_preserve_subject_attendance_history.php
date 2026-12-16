<?php

/** Prevent student deletion from silently erasing subject-attendance history. */
return static function (mysqli $conn): bool {
    $schemaResult = $conn->query('SELECT DATABASE() AS schema_name');
    $schema = (string)(($schemaResult ? $schemaResult->fetch_assoc() : [])['schema_name'] ?? '');
    if ($schema === '') {
        throw new RuntimeException('m311 could not determine the active database schema.');
    }

    $stmt = $conn->prepare("
        SELECT kcu.CONSTRAINT_NAME, rc.DELETE_RULE, rc.UPDATE_RULE
        FROM information_schema.KEY_COLUMN_USAGE kcu
        JOIN information_schema.REFERENTIAL_CONSTRAINTS rc
          ON rc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA
         AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
         AND rc.TABLE_NAME = kcu.TABLE_NAME
        WHERE kcu.CONSTRAINT_SCHEMA = ?
          AND kcu.TABLE_NAME = 'attendance'
          AND kcu.COLUMN_NAME = 'student_id'
          AND kcu.REFERENCED_TABLE_NAME = 'students'
          AND kcu.REFERENCED_COLUMN_NAME = 'id'
    ");
    if (!$stmt) {
        throw new RuntimeException('m311 could not inspect attendance foreign keys: ' . $conn->error);
    }
    $stmt->bind_param('s', $schema);
    $stmt->execute();
    $result = $stmt->get_result();
    $constraints = [];
    // InnoDB may report an explicit RESTRICT rule as NO ACTION. Both block deletion.
    $retainsHistory = static fn(array $key): bool => in_array(strtoupper((string)$key['DELETE_RULE']), ['RESTRICT', 'NO ACTION'], true);
    $hasRestrict = false;
    while ($row = $result->fetch_assoc()) {
        $constraints[] = $row;
        $hasRestrict = $hasRestrict || $retainsHistory($row);
    }
    $stmt->close();

    if (!$hasRestrict) {
        $orphanResult = $conn->query('SELECT 1 FROM attendance a LEFT JOIN students s ON s.id = a.student_id WHERE s.id IS NULL LIMIT 1');
        if (!$orphanResult || $orphanResult->num_rows > 0) {
            throw new RuntimeException('m311 cannot protect attendance history while orphan attendance rows exist.');
        }
        if (!$conn->query("ALTER TABLE attendance ADD CONSTRAINT `fk_attendance_student_retain` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT")) {
            throw new RuntimeException('m311 could not add the retention-safe attendance foreign key: ' . $conn->error);
        }
    }

    foreach ($constraints as $constraint) {
        if ($retainsHistory($constraint)) {
            continue;
        }
        $name = (string)$constraint['CONSTRAINT_NAME'];
        if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            throw new RuntimeException('m311 encountered an unsafe attendance constraint name.');
        }
        if (!$conn->query("ALTER TABLE attendance DROP FOREIGN KEY `{$name}`")) {
            throw new RuntimeException('m311 could not remove the destructive attendance foreign key: ' . $conn->error);
        }
    }
    return true;
};
