<?php

return function (mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM students LIKE 'parent_email'");
    if ($column && $column->num_rows === 0) {
        if (!$conn->query("ALTER TABLE students ADD COLUMN parent_email VARCHAR(255) NULL AFTER parent_phone")) {
            throw new RuntimeException('Unable to add the parent/guardian email field: ' . $conn->error);
        }
    }
    return true;
};
