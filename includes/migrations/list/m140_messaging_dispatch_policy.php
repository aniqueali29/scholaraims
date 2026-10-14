<?php

return function(mysqli $conn): bool {
    $addColumn = static function(string $table, string $name, string $definition) use ($conn): void {
        $table = str_replace('`', '', $table);
        $nameEsc = $conn->real_escape_string($name);
        $check = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$nameEsc}'");
        if (!$check) throw new RuntimeException("m140 failed checking {$table}.{$name}: " . $conn->error);
        $exists = $check->num_rows > 0;
        $check->free();
        if (!$exists && !$conn->query("ALTER TABLE `{$table}` ADD COLUMN {$definition}")) {
            throw new RuntimeException("m140 failed adding {$table}.{$name}: " . $conn->error);
        }
    };

    $addColumn('global_attendance_settings', 'sms_default_country_calling_code', "`sms_default_country_calling_code` VARCHAR(5) NOT NULL DEFAULT '92' AFTER `sms_max_segments_per_message`");
    $addColumn('global_attendance_settings', 'sms_timezone', "`sms_timezone` VARCHAR(64) NOT NULL DEFAULT 'Asia/Karachi' AFTER `sms_default_country_calling_code`");
    $addColumn('global_attendance_settings', 'sms_quiet_hours_enabled', "`sms_quiet_hours_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `sms_timezone`");
    $addColumn('global_attendance_settings', 'sms_quiet_start', "`sms_quiet_start` TIME NOT NULL DEFAULT '21:00:00' AFTER `sms_quiet_hours_enabled`");
    $addColumn('global_attendance_settings', 'sms_quiet_end', "`sms_quiet_end` TIME NOT NULL DEFAULT '07:00:00' AFTER `sms_quiet_start`");
    $addColumn('sms_queue', 'priority', "`priority` TINYINT UNSIGNED NOT NULL DEFAULT 5 AFTER `status`");

    $index = $conn->query("SHOW INDEX FROM sms_queue WHERE Key_name = 'idx_sms_queue_priority_due'");
    if (!$index) throw new RuntimeException('m140 failed checking queue priority index: ' . $conn->error);
    $hasIndex = $index->num_rows > 0;
    $index->free();
    if (!$hasIndex && !$conn->query(
        "ALTER TABLE sms_queue ADD KEY idx_sms_queue_priority_due
         (institution_id, status, priority, next_attempt_at, scheduled_at, id)"
    )) {
        throw new RuntimeException('m140 failed adding queue priority index: ' . $conn->error);
    }

    return true;
};
