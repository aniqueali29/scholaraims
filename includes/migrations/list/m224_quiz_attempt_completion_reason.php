<?php

/**
 * Record the authoritative server-side reason a quiz attempt became terminal.
 * Historical completed attempts predate this distinction and are conservatively
 * classified as manual submissions rather than guessed from mutable counters.
 */
return function(mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM `quiz_attempts` LIKE 'completion_reason'");
    if (!$column) {
        throw new RuntimeException('m224 could not inspect quiz_attempts.completion_reason: ' . $conn->error);
    }
    if ($column->num_rows === 0 && !$conn->query("ALTER TABLE `quiz_attempts`
        ADD COLUMN `completion_reason` ENUM('manual','expired','disqualified') NULL DEFAULT NULL
        AFTER `status`")) {
        throw new RuntimeException('m224 could not add quiz_attempts.completion_reason: ' . $conn->error);
    }
    if (!$conn->query("UPDATE `quiz_attempts`
        SET `completion_reason` = 'manual'
        WHERE `status` = 'completed' AND `completion_reason` IS NULL")) {
        throw new RuntimeException('m224 could not backfill quiz attempt completion reasons: ' . $conn->error);
    }
    return true;
};
