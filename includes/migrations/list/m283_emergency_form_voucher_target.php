<?php

return function (mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM emergency_receipts LIKE 'target_kind'")->fetch_assoc();
    if ($column && !str_contains((string)$column['Type'], "'form_voucher'")) {
        if (!$conn->query("ALTER TABLE emergency_receipts MODIFY target_kind ENUM('invoice','assignment','unapplied','form_voucher') NULL")) {
            throw new RuntimeException('m283 could not add admission form voucher target: ' . $conn->error);
        }
    }
    return true;
};
