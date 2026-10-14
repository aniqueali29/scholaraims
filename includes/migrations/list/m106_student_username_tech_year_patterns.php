<?php
/**
 * Migration m106: Add technology/session-year username generation patterns.
 */
return function(mysqli $conn): bool {
    $res = $conn->query("SHOW COLUMNS FROM `student_credential_settings` LIKE 'username_pattern'");
    $row = $res ? $res->fetch_assoc() : null;
    $type = strtolower((string)($row['Type'] ?? ''));

    if (!str_contains($type, "'tech_short_year_roll'") || !str_contains($type, "'tech_full_year_roll'")) {
        if (!$conn->query("ALTER TABLE `student_credential_settings` MODIFY `username_pattern` ENUM('prefix_year_roll','tech_full_year_roll','tech_short_year_roll','roll_only','custom') NOT NULL DEFAULT 'tech_short_year_roll'")) {
            throw new RuntimeException('m106 failed updating student_credential_settings.username_pattern: ' . $conn->error);
        }
    }

    if (!$conn->query("UPDATE `student_credential_settings` SET `username_pattern` = 'tech_short_year_roll' WHERE `username_pattern` = 'prefix_year_roll' AND LOWER(`username_prefix`) = 'std'")) {
        throw new RuntimeException('m106 failed switching default std username pattern: ' . $conn->error);
    }

    return true;
};
