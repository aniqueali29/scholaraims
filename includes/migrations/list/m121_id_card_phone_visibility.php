<?php

return function(mysqli $conn): bool {
    $columns = [
        'show_student_phone' => "TINYINT(1) NOT NULL DEFAULT 1 AFTER `show_back_phone`",
        'show_parent_phone' => "TINYINT(1) NOT NULL DEFAULT 1 AFTER `show_student_phone`",
    ];

    foreach ($columns as $name => $definition) {
        $escaped = $conn->real_escape_string($name);
        $check = $conn->query("SHOW COLUMNS FROM `id_card_configs` LIKE '{$escaped}'");
        if (!$check) {
            throw new RuntimeException("m121 failed checking {$name}: " . $conn->error);
        }
        $exists = $check->num_rows > 0;
        $check->free();
        if (!$exists && !$conn->query("ALTER TABLE `id_card_configs` ADD COLUMN `{$name}` {$definition}")) {
            throw new RuntimeException("m121 failed adding {$name}: " . $conn->error);
        }
    }

    return true;
};
