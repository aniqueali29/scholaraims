<?php

return function(mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM announcements LIKE 'session_id'");
    if (!$column) throw new RuntimeException('m147 failed checking announcements.session_id: ' . $conn->error);
    $exists = $column->num_rows > 0;
    $column->free();
    if (!$exists && !$conn->query('ALTER TABLE announcements ADD COLUMN session_id INT NULL AFTER institution_id')) {
        throw new RuntimeException('m147 failed adding announcements.session_id: ' . $conn->error);
    }

    $index = $conn->query("SHOW INDEX FROM announcements WHERE Key_name='idx_ann_inst_session_created'");
    if (!$index) throw new RuntimeException('m147 failed checking announcement session index: ' . $conn->error);
    $hasIndex = $index->num_rows > 0;
    $index->free();
    if (!$hasIndex && !$conn->query('ALTER TABLE announcements ADD KEY idx_ann_inst_session_created (institution_id, session_id, created_at)')) {
        throw new RuntimeException('m147 failed adding announcement session index: ' . $conn->error);
    }
    return true;
};
