<?php
/**
 * TEMPORARY UTILITY: Purge Global Attendance Data
 * This file will remove all records from:
 * 1. global_attendance
 * 2. global_attendance_sms_logs
 * 3. sms_queue (related to attendance)
 */

require_once 'connection/db_config.php';

// Safety Check: Require confirmation via URL
if (!isset($_GET['confirm']) || $_GET['confirm'] !== 'true') {
    die("<h1>Purge Global Attendance</h1>
         <p style='color:red; font-weight:bold;'>WARNING: This will permanently delete all global attendance records, SMS logs, and pending attendance SMS in the queue.</p>
         <p>To proceed, add <strong>?confirm=true</strong> to the URL.</p>");
}

echo "<h2>Starting Purge Process...</h2>";

// 1. Purge global_attendance
if ($conn->query("TRUNCATE TABLE global_attendance")) {
    echo "<p style='color:green;'>✅ global_attendance table truncated successfully.</p>";
} else {
    echo "<p style='color:red;'>❌ Error truncating global_attendance: " . $conn->error . "</p>";
}

// 2. Purge global_attendance_sms_logs
if ($conn->query("TRUNCATE TABLE global_attendance_sms_logs")) {
    echo "<p style='color:green;'>✅ global_attendance_sms_logs table truncated successfully.</p>";
} else {
    echo "<p style='color:red;'>❌ Error truncating global_attendance_sms_logs: " . $conn->error . "</p>";
}

// 3. Purge related sms_queue records
$conn->query("DELETE FROM sms_queue WHERE source = 'attendance'");
$affected = $conn->affected_rows;
echo "<p style='color:green;'>✅ Removed $affected pending attendance messages from sms_queue.</p>";

// 4. Reset last_absence_alert_date in settings (optional but recommended to allow re-triggering)
if ($conn->query("UPDATE global_attendance_settings SET last_absence_alert_date = NULL")) {
    echo "<p style='color:green;'>✅ Reset last_absence_alert_date in settings.</p>";
}

echo "<h3>Purge Complete. Please DELETE THIS FILE from the server immediately for security.</h3>";
?>