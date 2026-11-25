<?php

/** Repair upgraded installations that missed weekday-specific attendance timing storage. */
return static function (mysqli $conn): bool {
    $sql = "CREATE TABLE IF NOT EXISTS `attendance_day_schedules` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `institution_id` int(11) NOT NULL,
        `weekday` enum('Mon','Tue','Wed','Thu','Fri','Sat','Sun') NOT NULL,
        `checkin_start` time NOT NULL,
        `checkin_end` time NOT NULL,
        `late_starts_at` time NOT NULL,
        `checkout_start` time NOT NULL,
        `checkout_end` time NOT NULL,
        `absent_process_time` time NOT NULL,
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_attendance_day_schedule` (`institution_id`,`weekday`),
        CONSTRAINT `fk_attendance_day_schedule_institution`
            FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

    if (!$conn->query($sql)) {
        throw new RuntimeException('m310 could not repair attendance_day_schedules: ' . $conn->error);
    }
    return true;
};
