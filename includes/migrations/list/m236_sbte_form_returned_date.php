<?php

/** Track when a completed SBTE registration form is returned by the student. */
return function(mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM `student_sbte_registrations` LIKE 'form_returned_date'");
    if (!$column) {
        throw new RuntimeException('m236 could not inspect student_sbte_registrations: ' . $conn->error);
    }
    if ($column->num_rows === 0 && !$conn->query("ALTER TABLE `student_sbte_registrations` ADD COLUMN `form_returned_date` DATE NULL AFTER `challan_number`")) {
        throw new RuntimeException('m236 could not add form_returned_date: ' . $conn->error);
    }
    // A previously forwarded dossier was necessarily returned first; preserve that invariant on upgrade.
    if (!$conn->query("UPDATE `student_sbte_registrations` SET `form_returned_date` = `sbte_forward_date` WHERE `form_returned_date` IS NULL AND `sbte_forward_date` IS NOT NULL")) {
        throw new RuntimeException('m236 could not backfill forwarded SBTE records: ' . $conn->error);
    }
    return true;
};
