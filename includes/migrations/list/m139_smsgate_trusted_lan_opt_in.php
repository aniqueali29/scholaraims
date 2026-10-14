<?php

return function(mysqli $conn): bool {
    $check = $conn->query("SHOW COLUMNS FROM global_attendance_settings LIKE 'smsgate_allow_insecure_lan'");
    if (!$check) throw new RuntimeException('m139 could not inspect messaging settings: ' . $conn->error);
    $exists = $check->num_rows > 0;
    $check->free();
    if (!$exists && !$conn->query("ALTER TABLE global_attendance_settings ADD COLUMN smsgate_allow_insecure_lan TINYINT(1) NOT NULL DEFAULT 0 AFTER smsgate_local_port")) {
        throw new RuntimeException('m139 could not add the trusted-LAN opt-in: ' . $conn->error);
    }
    return true;
};
