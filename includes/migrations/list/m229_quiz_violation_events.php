<?php

/** Preserve tenant-scoped quiz anti-cheat incidents through attempt resets. */
return function(mysqli $conn): bool {
    $sql = "CREATE TABLE IF NOT EXISTS `quiz_violation_events` (
        `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        `institution_id` int(11) NOT NULL,
        `quiz_id` int(11) DEFAULT NULL,
        `attempt_id` int(11) DEFAULT NULL,
        `student_id` int(11) DEFAULT NULL,
        `quiz_title_snapshot` varchar(255) NOT NULL,
        `student_name_snapshot` varchar(255) DEFAULT NULL,
        `roll_no_snapshot` varchar(100) DEFAULT NULL,
        `event_type` varchar(50) NOT NULL DEFAULT 'focus_loss',
        `violation_number` int(11) NOT NULL,
        `violation_limit` int(11) NOT NULL,
        `terminal_outcome` enum('recorded','disqualified') NOT NULL DEFAULT 'recorded',
        `occurred_at` datetime NOT NULL DEFAULT current_timestamp(),
        `expires_at` datetime NOT NULL,
        PRIMARY KEY (`id`),
        KEY `idx_quiz_violation_tenant_attempt` (`institution_id`,`attempt_id`,`occurred_at`),
        KEY `idx_quiz_violation_expiry` (`expires_at`),
        KEY `fk_quiz_violation_quiz` (`quiz_id`),
        KEY `fk_quiz_violation_attempt` (`attempt_id`),
        KEY `fk_quiz_violation_student` (`student_id`),
        CONSTRAINT `fk_quiz_violation_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
        CONSTRAINT `fk_quiz_violation_quiz` FOREIGN KEY (`quiz_id`) REFERENCES `quizzes` (`id`) ON DELETE SET NULL,
        CONSTRAINT `fk_quiz_violation_attempt` FOREIGN KEY (`attempt_id`) REFERENCES `quiz_attempts` (`id`) ON DELETE SET NULL,
        CONSTRAINT `fk_quiz_violation_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";
    if (!$conn->query($sql)) {
        throw new RuntimeException('m229 could not create quiz_violation_events: ' . $conn->error);
    }
    return true;
};
