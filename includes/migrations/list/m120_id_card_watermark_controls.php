<?php

return function(mysqli $conn): bool {
    $columns = [
        'show_watermark' => "TINYINT(1) NOT NULL DEFAULT 1 AFTER `show_logo`",
        'watermark_size' => "INT NOT NULL DEFAULT 145 AFTER `show_watermark`",
        'watermark_opacity' => "INT NOT NULL DEFAULT 12 AFTER `watermark_size`",
    ];

    foreach ($columns as $name => $definition) {
        $escaped = $conn->real_escape_string($name);
        $check = $conn->query("SHOW COLUMNS FROM `id_card_configs` LIKE '{$escaped}'");
        if (!$check) {
            throw new RuntimeException("m120 failed checking {$name}: " . $conn->error);
        }
        $exists = $check->num_rows > 0;
        $check->free();
        if (!$exists && !$conn->query("ALTER TABLE `id_card_configs` ADD COLUMN `{$name}` {$definition}")) {
            throw new RuntimeException("m120 failed adding {$name}: " . $conn->error);
        }
    }

    return true;
};
