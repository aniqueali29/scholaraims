<?php
return static function (mysqli $conn): bool {
    if ($conn->query("SHOW COLUMNS FROM homework LIKE 'total_marks'")->num_rows) return true;
    return $conn->query('ALTER TABLE homework ADD total_marks DECIMAL(6,2) NULL AFTER assessment_event_id');
};
