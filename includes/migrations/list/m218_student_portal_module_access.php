<?php

return function(mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM institutions LIKE 'student_portal_modules'");
    if (!$column) {
        throw new RuntimeException('m218 could not inspect student portal module settings: ' . $conn->error);
    }
    if ($column->num_rows === 0 && !$conn->query("ALTER TABLE institutions ADD student_portal_modules TEXT NULL AFTER enabled_modules")) {
        throw new RuntimeException('m218 could not add student portal module settings: ' . $conn->error);
    }
    return true;
};
