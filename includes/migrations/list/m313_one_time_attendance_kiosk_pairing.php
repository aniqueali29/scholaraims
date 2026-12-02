<?php

/** One-time kiosk pairing keys exchange for a separate long-lived device credential. */
return static function (mysqli $conn): bool {
    $columns = [
        'pairing_token_hash' => "ADD `pairing_token_hash` char(64) DEFAULT NULL AFTER `token_hash`",
        'pairing_expires_at' => "ADD `pairing_expires_at` datetime DEFAULT NULL AFTER `pairing_token_hash`",
        'paired_at' => "ADD `paired_at` datetime DEFAULT NULL AFTER `pairing_expires_at`",
        'credential_expires_at' => "ADD `credential_expires_at` datetime DEFAULT NULL AFTER `paired_at`",
        'credential_rotated_at' => "ADD `credential_rotated_at` datetime DEFAULT NULL AFTER `credential_expires_at`",
        'previous_token_hash' => "ADD `previous_token_hash` char(64) DEFAULT NULL AFTER `credential_rotated_at`",
        'previous_token_expires_at' => "ADD `previous_token_expires_at` datetime DEFAULT NULL AFTER `previous_token_hash`",
        'last_sync_attempt_at' => "ADD `last_sync_attempt_at` datetime DEFAULT NULL AFTER `last_seen_at`",
        'last_successful_sync_at' => "ADD `last_successful_sync_at` datetime DEFAULT NULL AFTER `last_sync_attempt_at`",
        'last_error_code' => "ADD `last_error_code` varchar(64) DEFAULT NULL AFTER `last_successful_sync_at`",
        'consecutive_sync_failures' => "ADD `consecutive_sync_failures` int unsigned NOT NULL DEFAULT 0 AFTER `last_error_code`",
        'last_clock_skew_seconds' => "ADD `last_clock_skew_seconds` int DEFAULT NULL AFTER `consecutive_sync_failures`",
    ];
    foreach ($columns as $column => $definition) {
        $existing = $conn->query("SHOW COLUMNS FROM attendance_kiosk_devices LIKE '{$column}'");
        if ($existing && $existing->num_rows === 0 && !$conn->query("ALTER TABLE attendance_kiosk_devices {$definition}")) {
            throw new RuntimeException("m313 could not add {$column}: " . $conn->error);
        }
    }

    if (!$conn->query('ALTER TABLE attendance_kiosk_devices MODIFY token_hash char(64) DEFAULT NULL')) {
        throw new RuntimeException('m313 could not make the kiosk credential nullable before pairing: ' . $conn->error);
    }
    $index = $conn->query("SHOW INDEX FROM attendance_kiosk_devices WHERE Key_name = 'uq_attendance_kiosk_pairing_token'");
    if ($index && $index->num_rows === 0 && !$conn->query('ALTER TABLE attendance_kiosk_devices ADD UNIQUE KEY uq_attendance_kiosk_pairing_token (pairing_token_hash)')) {
        throw new RuntimeException('m313 could not add the kiosk pairing key index: ' . $conn->error);
    }
    return true;
};
