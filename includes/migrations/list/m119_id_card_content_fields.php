<?php

return function(mysqli $conn): bool {
    $columns = [
        'show_father_name' => "TINYINT(1) NOT NULL DEFAULT 1 AFTER `show_roll`",
        'show_front_session' => "TINYINT(1) NOT NULL DEFAULT 1 AFTER `show_program`",
        'roll_label' => "VARCHAR(50) NOT NULL DEFAULT 'Roll No.' AFTER `validity_label`",
        'father_label' => "VARCHAR(50) NOT NULL DEFAULT 'Father Name' AFTER `roll_label`",
        'program_group_label' => "VARCHAR(50) NOT NULL DEFAULT 'Program Group' AFTER `father_label`",
        'technology_label' => "VARCHAR(50) NOT NULL DEFAULT 'Technology' AFTER `program_group_label`",
        'session_label' => "VARCHAR(50) NOT NULL DEFAULT 'Session' AFTER `technology_label`",
        'back_details_heading' => "VARCHAR(100) NOT NULL DEFAULT 'IMPORTANT Details' AFTER `back_terms`",
        'issue_date_label' => "VARCHAR(50) NOT NULL DEFAULT 'Date Issue' AFTER `back_details_heading`",
        'address_label' => "VARCHAR(50) NOT NULL DEFAULT 'Address' AFTER `issue_date_label`",
        'student_phone_label' => "VARCHAR(50) NOT NULL DEFAULT 'Phone Cell' AFTER `address_label`",
        'parent_phone_label' => "VARCHAR(50) NOT NULL DEFAULT 'Parent Cell' AFTER `student_phone_label`",
        'terms_heading' => "VARCHAR(100) NOT NULL DEFAULT 'Instructions / Terms' AFTER `parent_phone_label`",
        'website_label' => "VARCHAR(50) NOT NULL DEFAULT 'Website Link' AFTER `terms_heading`",
        'website_text' => "VARCHAR(255) NOT NULL DEFAULT '' AFTER `website_label`",
        'college_no_label' => "VARCHAR(50) NOT NULL DEFAULT 'College No' AFTER `website_text`",
        'college_no_text' => "VARCHAR(100) NOT NULL DEFAULT '' AFTER `college_no_label`",
    ];

    foreach ($columns as $name => $definition) {
        $escaped = $conn->real_escape_string($name);
        $check = $conn->query("SHOW COLUMNS FROM `id_card_configs` LIKE '{$escaped}'");
        if (!$check) {
            throw new RuntimeException("m119 failed checking {$name}: " . $conn->error);
        }
        $exists = $check->num_rows > 0;
        $check->free();
        if (!$exists && !$conn->query("ALTER TABLE `id_card_configs` ADD COLUMN `{$name}` {$definition}")) {
            throw new RuntimeException("m119 failed adding {$name}: " . $conn->error);
        }
    }

    if (!$conn->query("UPDATE `id_card_configs`
        SET `validity_label` = 'Valid up to'
        WHERE `validity_label` IS NULL OR `validity_label` = '' OR `validity_label` = 'Valid Thru'")) {
        throw new RuntimeException('m119 failed updating validity labels: ' . $conn->error);
    }
    if (!$conn->query("UPDATE `id_card_configs`
        SET `back_terms` = '1. This card is non-transferable.\n2. Loss must be reported immediately.'
        WHERE `back_terms` IS NULL OR `back_terms` = '' OR `back_terms` LIKE '%Misuse of this card%'")) {
        throw new RuntimeException('m119 failed updating default terms: ' . $conn->error);
    }
    if (!$conn->query("UPDATE `id_card_configs` SET `expiry_months` = 12 WHERE `expiry_months` = 24")) {
        throw new RuntimeException('m119 failed updating default validity: ' . $conn->error);
    }
    if (!$conn->query("UPDATE `id_card_configs` SET `show_back_fees` = 0")) {
        throw new RuntimeException('m119 failed disabling the legacy fee badge: ' . $conn->error);
    }

    return true;
};
