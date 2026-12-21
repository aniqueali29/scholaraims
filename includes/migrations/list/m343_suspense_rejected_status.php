<?php
declare(strict_types=1);

// m288 already included credited, so m289 could skip the rejected status.
return static function (mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM fee_payment_suspense LIKE 'status'")->fetch_assoc();
    $type = $column['Type'] ?? '';
    if (str_contains($type, "'rejected'")) {
        return true;
    }
    if ($type !== "enum('pending','applied','refunded','credited')") {
        throw new RuntimeException('Unexpected bank suspense status definition. Review before upgrading.');
    }
    if (!$conn->query("ALTER TABLE fee_payment_suspense
        MODIFY status ENUM('pending','applied','refunded','credited','rejected') NOT NULL DEFAULT 'pending'")) {
        throw new RuntimeException('Could not add the rejected bank suspense status: ' . $conn->error);
    }
    return true;
};
