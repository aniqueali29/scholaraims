<?php
/**
 * m006_kiosk_hardware_settings.php
 * Adds scanner debounce, prefix stripping, sound tone, and camera facing settings to global_attendance_settings.
 */
return function($conn) {
    $alters = [
        "ALTER TABLE `global_attendance_settings` ADD COLUMN IF NOT EXISTS `scan_debounce_seconds` INT DEFAULT 3",
        "ALTER TABLE `global_attendance_settings` ADD COLUMN IF NOT EXISTS `usb_strip_leading_zeros` TINYINT(1) DEFAULT 1",
        "ALTER TABLE `global_attendance_settings` ADD COLUMN IF NOT EXISTS `sound_tone` VARCHAR(50) DEFAULT 'crystal_beep'",
        "ALTER TABLE `global_attendance_settings` ADD COLUMN IF NOT EXISTS `camera_facing_mode` VARCHAR(50) DEFAULT 'user'"
    ];

    foreach ($alters as $sql) {
        if (!$conn->query($sql)) {
            error_log('[MIGRATION m006] ' . $conn->error . ' SQL=' . $sql);
            return false;
        }
    }

    return true;
};
