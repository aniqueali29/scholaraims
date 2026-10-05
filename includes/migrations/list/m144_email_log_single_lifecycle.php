<?php

return function(mysqli $conn): bool {
    $table = $conn->query("SHOW TABLES LIKE 'email_logs'");
    if (!$table) throw new RuntimeException('m144 failed checking email_logs: ' . $conn->error);
    if ($table->num_rows === 0) {
        $table->free();
        return true;
    }
    $table->free();

    if (!$conn->query(
        'DELETE older FROM email_logs older
         INNER JOIN email_logs newer
            ON newer.institution_id = older.institution_id
           AND newer.message_id = older.message_id
           AND newer.id > older.id'
    )) {
        throw new RuntimeException('m144 failed consolidating duplicate email logs: ' . $conn->error);
    }

    $index = $conn->query("SHOW INDEX FROM email_logs WHERE Key_name='uq_email_logs_message'");
    if (!$index) throw new RuntimeException('m144 failed checking email log identity: ' . $conn->error);
    $hasIndex = $index->num_rows > 0;
    $index->free();
    if (!$hasIndex && !$conn->query(
        'ALTER TABLE email_logs ADD UNIQUE KEY uq_email_logs_message (institution_id,message_id)'
    )) {
        throw new RuntimeException('m144 failed adding email log identity: ' . $conn->error);
    }
    return true;
};
