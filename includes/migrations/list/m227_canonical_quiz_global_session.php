<?php

/** Canonicalize an all-session quiz as SQL NULL. */
return function(mysqli $conn): bool {
    if (!$conn->query("UPDATE `quizzes` SET `session_id` = NULL WHERE `session_id` IN (-1, 0)")) {
        throw new RuntimeException('m227 could not normalize legacy quiz session sentinels: ' . $conn->error);
    }
    if (!$conn->query("ALTER TABLE `quizzes` MODIFY COLUMN `session_id` INT(11) NULL DEFAULT NULL")) {
        throw new RuntimeException('m227 could not set the canonical quiz session default: ' . $conn->error);
    }
    return true;
};
