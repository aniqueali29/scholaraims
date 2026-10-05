<?php

return function (mysqli $conn): bool {
    $status = $conn->query("SHOW COLUMNS FROM library_reservations LIKE 'status'");
    $definition = $status ? (string)($status->fetch_assoc()['Type'] ?? '') : '';
    if ($definition !== '' && !str_contains($definition, "'notifying'")) {
        if (!$conn->query(
            "ALTER TABLE library_reservations
             MODIFY status ENUM('waiting','notifying','notified','fulfilled','cancelled') DEFAULT 'waiting'"
        )) {
            return false;
        }
    }
    return true;
};
