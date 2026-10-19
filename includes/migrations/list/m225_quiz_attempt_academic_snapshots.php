<?php

/**
 * Preserve the academic identity under which an attempt was made. Completed
 * quiz evidence survives permanent student deletion with its live FK removed.
 */
return function(mysqli $conn): bool {
    $columns = [
        'student_name_snapshot' => "VARCHAR(255) NULL AFTER `student_id`",
        'roll_no_snapshot' => "VARCHAR(100) NULL AFTER `student_name_snapshot`",
        'class_name_snapshot' => "VARCHAR(50) NULL AFTER `roll_no_snapshot`",
        'section_snapshot' => "VARCHAR(50) NULL AFTER `class_name_snapshot`",
        'session_id_snapshot' => "INT(11) NULL AFTER `section_snapshot`",
        'department_id_snapshot' => "INT(11) NULL AFTER `session_id_snapshot`",
        'technology_id_snapshot' => "INT(11) NULL AFTER `department_id_snapshot`",
    ];
    foreach ($columns as $name => $definition) {
        $column = $conn->query("SHOW COLUMNS FROM `quiz_attempts` LIKE '{$name}'");
        if (!$column) throw new RuntimeException("m225 could not inspect quiz_attempts.{$name}: " . $conn->error);
        if ($column->num_rows === 0 && !$conn->query("ALTER TABLE `quiz_attempts` ADD COLUMN `{$name}` {$definition}")) {
            throw new RuntimeException("m225 could not add quiz_attempts.{$name}: " . $conn->error);
        }
    }

    if (!$conn->query("UPDATE quiz_attempts qa
        JOIN students s ON s.id = qa.student_id
        SET qa.student_name_snapshot = COALESCE(qa.student_name_snapshot, s.name),
            qa.roll_no_snapshot = COALESCE(qa.roll_no_snapshot, s.roll_no),
            qa.class_name_snapshot = COALESCE(qa.class_name_snapshot, s.class_name),
            qa.section_snapshot = COALESCE(qa.section_snapshot, s.section),
            qa.session_id_snapshot = COALESCE(qa.session_id_snapshot, s.session_id),
            qa.department_id_snapshot = COALESCE(qa.department_id_snapshot, s.department_id),
            qa.technology_id_snapshot = COALESCE(qa.technology_id_snapshot, s.technology_id)")) {
        throw new RuntimeException('m225 could not backfill quiz attempt snapshots: ' . $conn->error);
    }

    $foreignKeys = $conn->query("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'quiz_attempts'
          AND COLUMN_NAME = 'student_id' AND REFERENCED_TABLE_NAME = 'students'");
    if (!$foreignKeys) throw new RuntimeException('m225 could not inspect the quiz attempt student foreign key: ' . $conn->error);
    while ($row = $foreignKeys->fetch_assoc()) {
        $constraint = (string)$row['CONSTRAINT_NAME'];
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $constraint)
            || !$conn->query("ALTER TABLE `quiz_attempts` DROP FOREIGN KEY `{$constraint}`")) {
            throw new RuntimeException('m225 could not replace the quiz attempt student foreign key: ' . $conn->error);
        }
    }
    if (!$conn->query("ALTER TABLE `quiz_attempts` MODIFY COLUMN `student_id` INT(11) NULL")) {
        throw new RuntimeException('m225 could not make quiz_attempts.student_id nullable: ' . $conn->error);
    }
    $newForeignKey = $conn->query("SELECT 1 FROM information_schema.REFERENTIAL_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'quiz_attempts'
          AND CONSTRAINT_NAME = 'fk_quiz_attempt_student_retained'");
    if (!$newForeignKey) throw new RuntimeException('m225 could not inspect the retained quiz attempt foreign key: ' . $conn->error);
    if ($newForeignKey->num_rows === 0 && !$conn->query("ALTER TABLE `quiz_attempts`
        ADD CONSTRAINT `fk_quiz_attempt_student_retained`
        FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL")) {
        throw new RuntimeException('m225 could not add the retained quiz attempt foreign key: ' . $conn->error);
    }
    return true;
};
