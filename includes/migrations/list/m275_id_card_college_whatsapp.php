<?php

return function (mysqli $conn): bool {
    foreach ([
        'college_whatsapp_label' => "VARCHAR(50) NOT NULL DEFAULT 'College WhatsApp' AFTER `college_no_text`",
        'college_whatsapp_text' => "VARCHAR(100) NOT NULL DEFAULT '' AFTER `college_whatsapp_label`",
    ] as $column => $definition) {
        $existing = $conn->query("SHOW COLUMNS FROM `id_card_configs` LIKE '{$column}'");
        if (!$existing) throw new RuntimeException('m275 could not inspect ID card settings.');
        if (!$existing->fetch_assoc() && !$conn->query("ALTER TABLE `id_card_configs` ADD COLUMN `{$column}` {$definition}")) {
            throw new RuntimeException('m275 could not add ' . $column . ': ' . $conn->error);
        }
    }
    if (!$conn->query("UPDATE `id_card_configs` SET website_label = 'Website' WHERE website_label = 'Website Link'")) {
        throw new RuntimeException('m275 could not update the default website label.');
    }
    if (!$conn->query("UPDATE `id_card_configs` SET college_no_label = 'College Cell' WHERE college_no_label = 'College No'")) {
        throw new RuntimeException('m275 could not update the default college label.');
    }
    return true;
};
