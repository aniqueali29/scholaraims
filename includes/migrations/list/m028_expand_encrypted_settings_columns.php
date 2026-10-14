<?php

return function($conn) {
    // Check if global_attendance_settings table exists
    $res = $conn->query("SHOW TABLES LIKE 'global_attendance_settings'");
    if (!$res || $res->num_rows === 0) {
        return true;
    }

    $columns = [];
    $result = $conn->query("SHOW COLUMNS FROM global_attendance_settings");
    while ($result && $row = $result->fetch_assoc()) {
        $columns[$row['Field']] = strtolower($row['Type']);
    }

    if (isset($columns['twilio_token']) && $columns['twilio_token'] !== 'text') {
        if (!$conn->query("ALTER TABLE global_attendance_settings MODIFY twilio_token TEXT NULL")) {
            return false;
        }
    }

    if (isset($columns['smsgate_password']) && $columns['smsgate_password'] !== 'text') {
        if (!$conn->query("ALTER TABLE global_attendance_settings MODIFY smsgate_password TEXT NULL")) {
            return false;
        }
    }

    return true;
};
