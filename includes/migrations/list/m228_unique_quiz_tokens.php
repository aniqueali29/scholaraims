<?php

/** Enforce globally unique quiz share tokens and remove redundant indexes. */
return function(mysqli $conn): bool {
    $duplicates = $conn->query("SELECT `token`, COUNT(*) AS duplicate_count
        FROM `quizzes`
        GROUP BY `token`
        HAVING COUNT(*) > 1
        LIMIT 1");
    if (!$duplicates) {
        throw new RuntimeException('m228 could not inspect quiz token duplicates: ' . $conn->error);
    }
    if ($duplicates->num_rows > 0) {
        throw new RuntimeException('m228 found duplicate quiz tokens; repair is required before uniqueness can be enforced.');
    }

    foreach (['token', 'idx_token'] as $indexName) {
        $index = $conn->query("SHOW INDEX FROM `quizzes` WHERE Key_name = '{$indexName}'");
        if (!$index) {
            throw new RuntimeException("m228 could not inspect quizzes.{$indexName}: " . $conn->error);
        }
        if ($index->num_rows > 0 && !$conn->query("ALTER TABLE `quizzes` DROP INDEX `{$indexName}`")) {
            throw new RuntimeException("m228 could not remove redundant quizzes.{$indexName}: " . $conn->error);
        }
    }

    $unique = $conn->query("SHOW INDEX FROM `quizzes` WHERE Key_name = 'uq_quizzes_token'");
    if (!$unique) {
        throw new RuntimeException('m228 could not inspect quizzes.uq_quizzes_token: ' . $conn->error);
    }
    if ($unique->num_rows === 0 && !$conn->query("ALTER TABLE `quizzes` ADD UNIQUE KEY `uq_quizzes_token` (`token`)")) {
        throw new RuntimeException('m228 could not enforce unique quiz tokens: ' . $conn->error);
    }
    return true;
};
