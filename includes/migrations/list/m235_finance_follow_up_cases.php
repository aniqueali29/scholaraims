<?php

/** Add tenant-scoped finance follow-up cases with append-only history. */
return function(mysqli $conn): bool {
    $cases = "CREATE TABLE IF NOT EXISTS `finance_follow_up_cases` (
        `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        `institution_id` INT NOT NULL,
        `session_id` INT NULL,
        `student_id` INT NOT NULL,
        `student_name` VARCHAR(150) NOT NULL,
        `roll_no` VARCHAR(100) NULL,
        `issue_type` VARCHAR(40) NOT NULL,
        `status` VARCHAR(30) NOT NULL DEFAULT 'open',
        `note` TEXT NOT NULL,
        `assigned_to_user_id` INT NULL,
        `follow_up_date` DATE NULL,
        `active_key` VARCHAR(100) NULL,
        `created_by` INT NULL,
        `updated_by` INT NULL,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_finance_follow_up_active` (`institution_id`, `active_key`),
        KEY `idx_finance_follow_up_student` (`institution_id`, `student_id`, `updated_at`),
        KEY `idx_finance_follow_up_queue` (`institution_id`, `status`, `follow_up_date`),
        KEY `idx_finance_follow_up_assignee` (`institution_id`, `assigned_to_user_id`, `status`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    $events = "CREATE TABLE IF NOT EXISTS `finance_follow_up_events` (
        `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        `institution_id` INT NOT NULL,
        `case_id` BIGINT UNSIGNED NOT NULL,
        `event_type` VARCHAR(30) NOT NULL,
        `from_status` VARCHAR(30) NULL,
        `to_status` VARCHAR(30) NOT NULL,
        `note` TEXT NOT NULL,
        `assigned_to_user_id` INT NULL,
        `follow_up_date` DATE NULL,
        `created_by` INT NULL,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_finance_follow_up_event_case` (`institution_id`, `case_id`, `created_at`),
        CONSTRAINT `fk_finance_follow_up_event_case` FOREIGN KEY (`case_id`) REFERENCES `finance_follow_up_cases` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($cases)) {
        throw new RuntimeException('m235 could not create finance_follow_up_cases: ' . $conn->error);
    }
    if (!$conn->query($events)) {
        throw new RuntimeException('m235 could not create finance_follow_up_events: ' . $conn->error);
    }
    return true;
};
