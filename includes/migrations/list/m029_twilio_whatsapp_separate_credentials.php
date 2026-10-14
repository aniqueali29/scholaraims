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
        $columns[$row['Field']] = true;
    }

    if (!isset($columns['twilio_whatsapp_sid'])) {
        if (!$conn->query("ALTER TABLE global_attendance_settings ADD COLUMN twilio_whatsapp_sid VARCHAR(100) NULL AFTER twilio_phone")) {
            return false;
        }
    }

    if (!isset($columns['twilio_whatsapp_token'])) {
        if (!$conn->query("ALTER TABLE global_attendance_settings ADD COLUMN twilio_whatsapp_token TEXT NULL AFTER twilio_whatsapp_sid")) {
            return false;
        }
    }

    if (!isset($columns['twilio_whatsapp_phone'])) {
        if (!$conn->query("ALTER TABLE global_attendance_settings ADD COLUMN twilio_whatsapp_phone VARCHAR(50) NULL AFTER twilio_whatsapp_token")) {
            return false;
        }
    }

    return true;
};
