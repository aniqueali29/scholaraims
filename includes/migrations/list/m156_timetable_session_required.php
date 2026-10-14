<?php

return function(mysqli $conn): bool {
    $result = $conn->query(
        'SELECT COUNT(*) AS total FROM `timetables` WHERE `session_id` IS NULL OR `session_id` <= 0'
    );
    if (!$result) {
        throw new RuntimeException('m156 could not audit timetable session references: ' . $conn->error);
    }
    if ((int)($result->fetch_assoc()['total'] ?? 0) > 0) {
        throw new RuntimeException('m156 refused to remove the session sentinel because invalid timetable rows exist.');
    }

    $column = $conn->query("SHOW COLUMNS FROM `timetables` LIKE 'session_id'");
    $definition = $column ? $column->fetch_assoc() : null;
    if (!$definition) {
        throw new RuntimeException('m156 could not inspect timetables.session_id.');
    }
    if (($definition['Null'] ?? '') !== 'NO' || $definition['Default'] !== null) {
        if (!$conn->query('ALTER TABLE `timetables` MODIFY `session_id` INT(11) NOT NULL')) {
            throw new RuntimeException('m156 could not require an explicit timetable session: ' . $conn->error);
        }
    }

    return true;
};
