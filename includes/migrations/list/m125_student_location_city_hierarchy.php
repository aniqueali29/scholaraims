<?php

return function(mysqli $conn): bool {
    $optionCity = $conn->query("SHOW COLUMNS FROM `student_location_options` LIKE 'city'");
    if (!$optionCity) {
        throw new RuntimeException('m125 failed checking location city column: ' . $conn->error);
    }
    if ($optionCity->num_rows === 0 && !$conn->query("ALTER TABLE `student_location_options` ADD COLUMN `city` VARCHAR(100) NOT NULL DEFAULT '' AFTER `province`")) {
        throw new RuntimeException('m125 failed adding location city column: ' . $conn->error);
    }
    $optionCity->free();

    if (!$conn->query("ALTER TABLE `student_location_options` MODIFY COLUMN `district` VARCHAR(100) NOT NULL DEFAULT ''")) {
        throw new RuntimeException('m125 failed making location district optional: ' . $conn->error);
    }

    $karachiDistricts = "'Karachi Central','Karachi East','Karachi South','Karachi West','Keamari','Korangi','Malir'";
    if (!$conn->query("
        UPDATE `student_location_options`
        SET `city` = CASE WHEN `province` = 'Sindh' AND `district` IN ({$karachiDistricts}) THEN 'Karachi' ELSE `district` END,
            `district` = CASE WHEN `province` = 'Sindh' AND `district` IN ({$karachiDistricts}) THEN `district` ELSE '' END
        WHERE `city` = ''
    ")) {
        throw new RuntimeException('m125 failed migrating location hierarchy: ' . $conn->error);
    }

    $index = $conn->query("SHOW INDEX FROM `student_location_options` WHERE Key_name = 'uq_student_location_option'");
    if ($index && $index->num_rows > 0 && !$conn->query("ALTER TABLE `student_location_options` DROP INDEX `uq_student_location_option`")) {
        throw new RuntimeException('m125 failed replacing location unique key: ' . $conn->error);
    }
    if ($index) {
        $index->free();
    }
    $newIndex = $conn->query("SHOW INDEX FROM `student_location_options` WHERE Key_name = 'uq_student_location_hierarchy'");
    if ($newIndex && $newIndex->num_rows === 0 && !$conn->query("ALTER TABLE `student_location_options` ADD UNIQUE KEY `uq_student_location_hierarchy` (`institution_id`, `province`, `city`, `district`, `area`)")) {
        throw new RuntimeException('m125 failed adding location hierarchy unique key: ' . $conn->error);
    }
    if ($newIndex) {
        $newIndex->free();
    }

    $studentCity = $conn->query("SHOW COLUMNS FROM `students` LIKE 'domicile_city'");
    if (!$studentCity) {
        throw new RuntimeException('m125 failed checking student domicile city: ' . $conn->error);
    }
    if ($studentCity->num_rows === 0 && !$conn->query("ALTER TABLE `students` ADD COLUMN `domicile_city` VARCHAR(100) DEFAULT NULL AFTER `domicile_province`")) {
        throw new RuntimeException('m125 failed adding student domicile city: ' . $conn->error);
    }
    $studentCity->free();

    if (!$conn->query("
        UPDATE `students`
        SET `domicile_city` = CASE WHEN `domicile_province` = 'Sindh' AND `domicile_district` IN ({$karachiDistricts}) THEN 'Karachi' ELSE `domicile_district` END,
            `domicile_district` = CASE WHEN `domicile_province` = 'Sindh' AND `domicile_district` IN ({$karachiDistricts}) THEN `domicile_district` ELSE NULL END
        WHERE (`domicile_city` IS NULL OR TRIM(`domicile_city`) = '')
          AND COALESCE(TRIM(`domicile_district`), '') <> ''
    ")) {
        throw new RuntimeException('m125 failed migrating student domicile hierarchy: ' . $conn->error);
    }

    return true;
};
