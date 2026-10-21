<?php

/** Add tenant-scoped student exit authorizations and immutable gate-use history. */
return function(mysqli $conn): bool {
    $authorizations = "CREATE TABLE IF NOT EXISTS `student_exit_authorizations` (
        `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        `institution_id` int(11) NOT NULL,
        `session_id` int(11) DEFAULT NULL,
        `student_id` int(11) NOT NULL,
        `authorization_type` enum('temporary','emergency','recurring') NOT NULL DEFAULT 'temporary',
        `reason` varchar(255) NOT NULL,
        `notes` text DEFAULT NULL,
        `valid_from` datetime NOT NULL,
        `valid_until` datetime DEFAULT NULL,
        `allowed_start_time` time DEFAULT NULL,
        `allowed_end_time` time DEFAULT NULL,
        `allowed_weekdays` varchar(20) DEFAULT NULL,
        `expected_return_at` datetime DEFAULT NULL,
        `status` enum('active','used','revoked') NOT NULL DEFAULT 'active',
        `created_by` int(11) NOT NULL,
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        `revoked_by` int(11) DEFAULT NULL,
        `revoked_at` datetime DEFAULT NULL,
        `revocation_reason` varchar(255) DEFAULT NULL,
        `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
        PRIMARY KEY (`id`),
        KEY `idx_exit_auth_student_active` (`institution_id`,`student_id`,`status`,`valid_from`,`valid_until`),
        KEY `idx_exit_auth_session_status` (`institution_id`,`session_id`,`status`,`valid_from`),
        CONSTRAINT `fk_exit_auth_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
        CONSTRAINT `fk_exit_auth_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

    $uses = "CREATE TABLE IF NOT EXISTS `student_exit_authorization_uses` (
        `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        `institution_id` int(11) NOT NULL,
        `authorization_id` bigint(20) UNSIGNED NOT NULL,
        `student_id` int(11) NOT NULL,
        `attendance_id` int(11) DEFAULT NULL,
        `used_date` date NOT NULL,
        `checkout_time` time NOT NULL,
        `verified_by` int(11) NOT NULL,
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_exit_auth_daily_use` (`authorization_id`,`used_date`),
        KEY `idx_exit_use_student_date` (`institution_id`,`student_id`,`used_date`),
        CONSTRAINT `fk_exit_use_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
        CONSTRAINT `fk_exit_use_authorization` FOREIGN KEY (`authorization_id`) REFERENCES `student_exit_authorizations` (`id`) ON DELETE CASCADE,
        CONSTRAINT `fk_exit_use_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

    if (!$conn->query($authorizations)) {
        throw new RuntimeException('m233 could not create student_exit_authorizations: ' . $conn->error);
    }
    if (!$conn->query($uses)) {
        throw new RuntimeException('m233 could not create student_exit_authorization_uses: ' . $conn->error);
    }
    return true;
};
