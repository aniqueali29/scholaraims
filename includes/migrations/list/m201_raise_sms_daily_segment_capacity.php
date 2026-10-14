<?php

return static function (mysqli $conn): bool {
    if (!$conn->query(
        "ALTER TABLE global_attendance_settings
         MODIFY sms_daily_segment_limit INT UNSIGNED NOT NULL DEFAULT 10000"
    )) {
        throw new RuntimeException('m201 could not raise the default SMS daily segment capacity: ' . $conn->error);
    }

    if (!$conn->query(
        "UPDATE global_attendance_settings
         SET sms_daily_segment_limit = 10000
         WHERE sms_daily_segment_limit = 500"
    )) {
        throw new RuntimeException('m201 could not upgrade the legacy SMS daily segment limit: ' . $conn->error);
    }

    return true;
};
