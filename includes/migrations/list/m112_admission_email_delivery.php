<?php

return function(mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM admission_form_vouchers LIKE 'email'");
    if ($column && $column->num_rows === 0) {
        if (!$conn->query("ALTER TABLE admission_form_vouchers ADD COLUMN email VARCHAR(255) DEFAULT NULL AFTER phone")) {
            throw new RuntimeException('m112 failed adding admission candidate email: ' . $conn->error);
        }
    }
    return true;
};
