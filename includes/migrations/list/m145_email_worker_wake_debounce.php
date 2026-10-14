<?php

return function(mysqli $conn): bool {
    $check = $conn->query("SHOW COLUMNS FROM email_worker_heartbeats LIKE 'last_wake_requested_at'");
    if (!$check) throw new RuntimeException('m145 failed checking worker wake column: ' . $conn->error);
    $exists = $check->num_rows > 0;
    $check->free();
    if (!$exists && !$conn->query(
        'ALTER TABLE email_worker_heartbeats
         ADD COLUMN last_wake_requested_at DATETIME NULL AFTER last_finished_at'
    )) {
        throw new RuntimeException('m145 failed adding worker wake column: ' . $conn->error);
    }
    return true;
};
