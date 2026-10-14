<?php
/**
 * Migration m073: Add provisional student status for admissions awaiting first payment.
 */
return function(mysqli $conn): bool {
    $res = $conn->query("SHOW COLUMNS FROM `students` LIKE 'status'");
    $row = $res ? $res->fetch_assoc() : null;
    $type = strtolower((string)($row['Type'] ?? ''));

    if (!str_contains($type, "'pending_payment'")) {
        if (!$conn->query("ALTER TABLE `students` MODIFY `status` ENUM('active','pending_payment','inactive','suspended','graduated') DEFAULT 'active'")) {
            throw new RuntimeException('m073 failed updating students.status: ' . $conn->error);
        }
    }

    return true;
};
