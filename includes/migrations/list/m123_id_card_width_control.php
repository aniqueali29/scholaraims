<?php

return function(mysqli $conn): bool {
    $check = $conn->query("SHOW COLUMNS FROM `id_card_configs` LIKE 'card_width'");
    if (!$check) {
        throw new RuntimeException('m123 failed checking card_width: ' . $conn->error);
    }
    $exists = $check->num_rows > 0;
    $check->free();

    if (!$exists && !$conn->query("ALTER TABLE `id_card_configs` ADD COLUMN `card_width` INT NOT NULL DEFAULT 480 AFTER `card_height`")) {
        throw new RuntimeException('m123 failed adding card_width: ' . $conn->error);
    }

    return true;
};
