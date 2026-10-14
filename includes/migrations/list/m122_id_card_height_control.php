<?php

return function(mysqli $conn): bool {
    $check = $conn->query("SHOW COLUMNS FROM `id_card_configs` LIKE 'card_height'");
    if (!$check) {
        throw new RuntimeException('m122 failed checking card_height: ' . $conn->error);
    }
    $exists = $check->num_rows > 0;
    $check->free();

    if (!$exists && !$conn->query("ALTER TABLE `id_card_configs` ADD COLUMN `card_height` INT NOT NULL DEFAULT 358 AFTER `watermark_opacity`")) {
        throw new RuntimeException('m122 failed adding card_height: ' . $conn->error);
    }

    return true;
};
