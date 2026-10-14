<?php

return function(mysqli $conn): bool {
    $stmt = $conn->prepare(
        "SELECT kcu.CONSTRAINT_NAME, rc.DELETE_RULE
         FROM information_schema.KEY_COLUMN_USAGE kcu
         JOIN information_schema.REFERENTIAL_CONSTRAINTS rc
           ON rc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA
          AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
          AND rc.TABLE_NAME = kcu.TABLE_NAME
         WHERE kcu.CONSTRAINT_SCHEMA = DATABASE()
           AND kcu.TABLE_NAME = 'timetables'
           AND kcu.COLUMN_NAME = 'subject_id'
           AND kcu.REFERENCED_TABLE_NAME = 'subjects'"
    );
    if (!$stmt || !$stmt->execute()) {
        throw new RuntimeException('m160 could not inspect the timetable subject reference: ' . $conn->error);
    }
    $references = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($references as $reference) {
        if (in_array(strtoupper((string)$reference['DELETE_RULE']), ['RESTRICT', 'NO ACTION'], true)) {
            return true;
        }
        $name = str_replace('`', '``', (string)$reference['CONSTRAINT_NAME']);
        if (!$conn->query("ALTER TABLE `timetables` DROP FOREIGN KEY `{$name}`")) {
            throw new RuntimeException('m160 could not remove the cascading timetable subject reference: ' . $conn->error);
        }
    }

    if (!$conn->query("ALTER TABLE `timetables`
        ADD CONSTRAINT `fk_timetables_subject`
        FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT")) {
        throw new RuntimeException('m160 could not add the restricted timetable subject reference: ' . $conn->error);
    }
    return true;
};
