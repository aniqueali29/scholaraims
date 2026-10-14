<?php
/**
 * Migration m105: Add student status for admissions paid but awaiting final confirmation.
 */
return function(mysqli $conn): bool {
    $res = $conn->query("SHOW COLUMNS FROM `students` LIKE 'status'");
    $row = $res ? $res->fetch_assoc() : null;
    $type = strtolower((string)($row['Type'] ?? ''));

    if (!str_contains($type, "'pending_confirmation'")) {
        if (!$conn->query("ALTER TABLE `students` MODIFY `status` ENUM('active','pending_payment','pending_confirmation','inactive','suspended','graduated') DEFAULT 'active'")) {
            throw new RuntimeException('m105 failed updating students.status: ' . $conn->error);
        }
    }

    return true;
};
