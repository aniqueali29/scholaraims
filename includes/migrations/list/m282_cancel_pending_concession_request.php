<?php

return function (mysqli $conn): bool {
    $status = $conn->query("SHOW COLUMNS FROM fee_exemptions LIKE 'status'")->fetch_assoc();
    if ($status && !str_contains((string)$status['Type'], "'cancelled'")) {
        if (!$conn->query("ALTER TABLE fee_exemptions MODIFY status ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending'")) {
            throw new RuntimeException('m282 could not add cancelled request status: ' . $conn->error);
        }
    }
    foreach (['cancelled_by_user_id'=>'INT NULL', 'cancelled_at'=>'DATETIME NULL', 'cancellation_reason'=>'VARCHAR(500) NULL'] as $name=>$definition) {
        $column = $conn->query("SHOW COLUMNS FROM fee_exemptions LIKE '{$name}'");
        if ($column && $column->num_rows === 0 && !$conn->query("ALTER TABLE fee_exemptions ADD {$name} {$definition}")) {
            throw new RuntimeException('m282 could not add ' . $name . ': ' . $conn->error);
        }
    }
    $closure = $conn->query("SHOW COLUMNS FROM fee_exemption_assignees LIKE 'closure_reason'")->fetch_assoc();
    if ($closure && !str_contains((string)$closure['Type'], "'request_cancelled'")) {
        if (!$conn->query("ALTER TABLE fee_exemption_assignees MODIFY closure_reason ENUM('reassigned','peer_decided','legacy_unknown','request_cancelled') NULL DEFAULT NULL")) {
            throw new RuntimeException('m282 could not add request cancellation closure: ' . $conn->error);
        }
    }
    return true;
};
