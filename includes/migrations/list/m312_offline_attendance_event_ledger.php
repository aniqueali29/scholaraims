<?php

/** Durable idempotency ledger for local-first gate attendance scans. */
return static function (mysqli $conn): bool {
    $deviceSql = "CREATE TABLE IF NOT EXISTS `attendance_kiosk_devices` (
        `id` bigint unsigned NOT NULL AUTO_INCREMENT,
        `institution_id` int NOT NULL,
        `session_id` int DEFAULT NULL,
        `device_name` varchar(120) NOT NULL,
        `token_hash` char(64) NOT NULL,
        `status` enum('active','revoked') NOT NULL DEFAULT 'active',
        `created_by` int DEFAULT NULL,
        `last_seen_at` datetime DEFAULT NULL,
        `revoked_at` datetime DEFAULT NULL,
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_attendance_kiosk_token` (`token_hash`),
        KEY `idx_attendance_kiosk_devices` (`institution_id`,`status`,`session_id`),
        CONSTRAINT `fk_attendance_kiosk_device_institution`
            FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
        CONSTRAINT `fk_attendance_kiosk_device_session`
            FOREIGN KEY (`session_id`) REFERENCES `academic_sessions` (`id`) ON DELETE SET NULL,
        CONSTRAINT `fk_attendance_kiosk_device_creator`
            FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";
    if (!$conn->query($deviceSql)) {
        throw new RuntimeException('m312 could not create the attendance kiosk device registry: ' . $conn->error);
    }

    $eventSql = "CREATE TABLE IF NOT EXISTS `attendance_kiosk_events` (
        `id` bigint unsigned NOT NULL AUTO_INCREMENT,
        `institution_id` int NOT NULL,
        `session_id` int DEFAULT NULL,
        `device_id` bigint unsigned DEFAULT NULL,
        `event_uuid` varchar(64) NOT NULL,
        `roll_no` varchar(100) NOT NULL,
        `captured_at` datetime NOT NULL,
        `status` enum('pending','processed','rejected') NOT NULL DEFAULT 'pending',
        `result_json` longtext DEFAULT NULL,
        `processed_at` datetime DEFAULT NULL,
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_attendance_kiosk_event` (`institution_id`,`event_uuid`),
        KEY `idx_attendance_kiosk_pending` (`institution_id`,`status`,`captured_at`),
        KEY `idx_attendance_kiosk_session` (`institution_id`,`session_id`,`captured_at`),
        CONSTRAINT `fk_attendance_kiosk_event_institution`
            FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
        CONSTRAINT `fk_attendance_kiosk_event_session`
            FOREIGN KEY (`session_id`) REFERENCES `academic_sessions` (`id`) ON DELETE SET NULL,
        CONSTRAINT `fk_attendance_kiosk_event_device`
            FOREIGN KEY (`device_id`) REFERENCES `attendance_kiosk_devices` (`id`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

    if (!$conn->query($eventSql)) {
        throw new RuntimeException('m312 could not create the offline attendance event ledger: ' . $conn->error);
    }

    $deviceColumn = $conn->query("SHOW COLUMNS FROM attendance_kiosk_events LIKE 'device_id'");
    if ($deviceColumn && $deviceColumn->num_rows === 0) {
        if (!$conn->query('ALTER TABLE attendance_kiosk_events ADD device_id bigint unsigned DEFAULT NULL AFTER session_id, ADD KEY idx_attendance_kiosk_event_device (device_id), ADD CONSTRAINT fk_attendance_kiosk_event_device FOREIGN KEY (device_id) REFERENCES attendance_kiosk_devices(id) ON DELETE SET NULL')) {
            throw new RuntimeException('m312 could not attach devices to attendance events: ' . $conn->error);
        }
    }
    return true;
};
