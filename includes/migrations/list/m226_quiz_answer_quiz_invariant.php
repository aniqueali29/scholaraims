<?php

/** Enforce that an answer's attempt and question belong to one quiz. */
return function(mysqli $conn): bool {
    $mismatches = $conn->query("SELECT COUNT(*) FROM quiz_answers a
        JOIN quiz_attempts qa ON qa.id = a.attempt_id
        JOIN quiz_questions qq ON qq.id = a.question_id
        WHERE qa.quiz_id <> qq.quiz_id");
    if (!$mismatches) throw new RuntimeException('m226 could not inspect quiz answer ownership: ' . $conn->error);
    if ((int)$mismatches->fetch_row()[0] > 0) {
        throw new RuntimeException('m226 found cross-quiz answers; repair is required before adding ownership constraints.');
    }

    $column = $conn->query("SHOW COLUMNS FROM `quiz_answers` LIKE 'quiz_id'");
    if (!$column) throw new RuntimeException('m226 could not inspect quiz_answers.quiz_id: ' . $conn->error);
    if ($column->num_rows === 0 && !$conn->query("ALTER TABLE `quiz_answers` ADD COLUMN `quiz_id` INT(11) NULL AFTER `attempt_id`")) {
        throw new RuntimeException('m226 could not add quiz_answers.quiz_id: ' . $conn->error);
    }
    if (!$conn->query("UPDATE quiz_answers a JOIN quiz_attempts qa ON qa.id = a.attempt_id SET a.quiz_id = qa.quiz_id WHERE a.quiz_id IS NULL")) {
        throw new RuntimeException('m226 could not backfill quiz_answers.quiz_id: ' . $conn->error);
    }
    if (!$conn->query("ALTER TABLE `quiz_answers` MODIFY COLUMN `quiz_id` INT(11) NOT NULL")) {
        throw new RuntimeException('m226 could not require quiz_answers.quiz_id: ' . $conn->error);
    }

    $indexes = [
        ['quiz_attempts', 'uq_quiz_attempt_id_quiz', '(`id`,`quiz_id`)'],
        ['quiz_questions', 'uq_quiz_question_id_quiz', '(`id`,`quiz_id`)'],
        ['quiz_answers', 'idx_quiz_answer_attempt_quiz', '(`attempt_id`,`quiz_id`)'],
        ['quiz_answers', 'idx_quiz_answer_question_quiz', '(`question_id`,`quiz_id`)'],
    ];
    foreach ($indexes as [$table, $name, $columns]) {
        $index = $conn->query("SHOW INDEX FROM `{$table}` WHERE Key_name = '{$name}'");
        if (!$index) throw new RuntimeException("m226 could not inspect {$table}.{$name}: " . $conn->error);
        if ($index->num_rows === 0 && !$conn->query("ALTER TABLE `{$table}` ADD " . (str_starts_with($name, 'uq_') ? 'UNIQUE ' : '') . "KEY `{$name}` {$columns}")) {
            throw new RuntimeException("m226 could not add {$table}.{$name}: " . $conn->error);
        }
    }

    $constraints = [
        ['fk_quiz_answer_attempt_quiz', 'FOREIGN KEY (`attempt_id`,`quiz_id`) REFERENCES `quiz_attempts` (`id`,`quiz_id`) ON DELETE CASCADE'],
        ['fk_quiz_answer_question_quiz', 'FOREIGN KEY (`question_id`,`quiz_id`) REFERENCES `quiz_questions` (`id`,`quiz_id`) ON DELETE CASCADE'],
    ];
    foreach ($constraints as [$name, $definition]) {
        $constraint = $conn->query("SELECT 1 FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'quiz_answers' AND CONSTRAINT_NAME = '{$name}'");
        if (!$constraint) throw new RuntimeException("m226 could not inspect {$name}: " . $conn->error);
        if ($constraint->num_rows === 0 && !$conn->query("ALTER TABLE `quiz_answers` ADD CONSTRAINT `{$name}` {$definition}")) {
            throw new RuntimeException("m226 could not add {$name}: " . $conn->error);
        }
    }
    return true;
};
