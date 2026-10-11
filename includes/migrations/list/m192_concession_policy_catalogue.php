<?php

return static function (mysqli $conn): bool {
    $columns = [
        'discount_scope' => "ALTER TABLE `fee_concession_policies` ADD COLUMN `discount_scope` ENUM('package','tuition') NOT NULL DEFAULT 'package' AFTER `discount_value`",
        'payment_condition' => "ALTER TABLE `fee_concession_policies` ADD COLUMN `payment_condition` ENUM('none','lump_sum') NOT NULL DEFAULT 'none' AFTER `discount_scope`",
        'academic_year_no' => "ALTER TABLE `fee_concession_policies` ADD COLUMN `academic_year_no` TINYINT UNSIGNED NULL AFTER `payment_condition`",
        'session_id' => "ALTER TABLE `fee_concession_policies` ADD COLUMN `session_id` INT NULL AFTER `academic_year_no`",
        'effective_from' => "ALTER TABLE `fee_concession_policies` ADD COLUMN `effective_from` DATE NULL AFTER `session_id`",
        'effective_to' => "ALTER TABLE `fee_concession_policies` ADD COLUMN `effective_to` DATE NULL AFTER `effective_from`",
    ];
    foreach ($columns as $name => $sql) {
        $check = $conn->query("SHOW COLUMNS FROM `fee_concession_policies` LIKE '" . $conn->real_escape_string($name) . "'");
        if (!$check) throw new RuntimeException('m192 could not inspect ' . $name . ': ' . $conn->error);
        if ($check->num_rows === 0 && !$conn->query($sql)) {
            throw new RuntimeException('m192 could not add ' . $name . ': ' . $conn->error);
        }
    }

    foreach (['uk_fee_concession_policy_plan', 'uk_fee_concession_policy_name'] as $indexName) {
        $index = $conn->query("SHOW INDEX FROM `fee_concession_policies` WHERE Key_name = '" . $conn->real_escape_string($indexName) . "'");
        if (!$index) throw new RuntimeException('m192 could not inspect ' . $indexName . ': ' . $conn->error);
        if ($index->num_rows > 0 && !$conn->query("ALTER TABLE `fee_concession_policies` DROP INDEX `{$indexName}`")) {
            throw new RuntimeException('m192 could not drop ' . $indexName . ': ' . $conn->error);
        }
    }
    if (!$conn->query("ALTER TABLE `fee_concession_policies` ADD UNIQUE KEY `uk_fee_concession_policy_name` (`institution_id`,`fee_plan_id`,`name`)")) {
        throw new RuntimeException('m192 could not create policy identity index: ' . $conn->error);
    }

    $sessionIndex = $conn->query("SHOW INDEX FROM `fee_concession_policies` WHERE Key_name = 'idx_fee_discount_policy_session'");
    if (!$sessionIndex) throw new RuntimeException('m192 could not inspect session index: ' . $conn->error);
    if ($sessionIndex->num_rows === 0 && !$conn->query("ALTER TABLE `fee_concession_policies` ADD KEY `idx_fee_discount_policy_session` (`institution_id`,`session_id`,`is_active`,`effective_from`,`effective_to`)")) {
        throw new RuntimeException('m192 could not create session index: ' . $conn->error);
    }

    return true;
};
