<?php
/**
 * Migration: m031_remove_legacy_sms_gateways
 * Removes obsolete legacy SMS gateways (AiSMS and Telerivet) from global_attendance_settings.
 * Normalizes existing records to 'twilio' and restricts enum to ('twilio','smsgate_cloud','smsgate_local').
 */

return function($conn) {
    // Check if global_attendance_settings table exists
    $res = $conn->query("SHOW TABLES LIKE 'global_attendance_settings'");
    if (!$res || $res->num_rows === 0) {
        return true;
    }

    // Step 1: Normalize any existing rows using legacy gateways to 'twilio'
    $conn->query("UPDATE global_attendance_settings SET messaging_service = 'twilio' WHERE messaging_service IN ('aisms', 'telerivet')");

    // Step 2: Alter messaging_service enum to exclude 'aisms' and 'telerivet'
    if (!$conn->query("ALTER TABLE global_attendance_settings MODIFY COLUMN messaging_service ENUM('twilio','smsgate_cloud','smsgate_local') DEFAULT 'twilio'")) {
        return false;
    }

    // Step 3: Drop obsolete columns if they exist
    $columns = [];
    $result = $conn->query("SHOW COLUMNS FROM global_attendance_settings");
    while ($result && $row = $result->fetch_assoc()) {
        $columns[$row['Field']] = true;
    }

    $legacy_cols = [
        'aisms_secret',
        'aisms_mode',
        'aisms_device',
        'aisms_whatsapp_account',
        'telerivet_api_key',
        'telerivet_project_id',
        'telerivet_phone_id'
    ];

    foreach ($legacy_cols as $col) {
        if (isset($columns[$col])) {
            if (!$conn->query("ALTER TABLE global_attendance_settings DROP COLUMN `{$col}`")) {
                return false;
            }
        }
    }

    return true;
};
