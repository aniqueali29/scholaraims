<?php

return static function (mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM students LIKE 'plain_password'");
    if ($column && $column->num_rows > 0) {
        if (!$conn->query('UPDATE students SET plain_password = NULL WHERE plain_password IS NOT NULL')) {
            throw new RuntimeException('m202 could not clear legacy plaintext student passwords: ' . $conn->error);
        }
        if (!$conn->query('ALTER TABLE students DROP COLUMN plain_password')) {
            throw new RuntimeException('m202 could not remove legacy plaintext student password storage: ' . $conn->error);
        }
    }

    return true;
};
