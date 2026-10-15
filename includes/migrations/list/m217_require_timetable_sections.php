<?php

return function(mysqli $conn): bool {
    $conflicts = $conn->query("SELECT 1
        FROM timetables common_slot
        JOIN timetables section_a
          ON section_a.institution_id = common_slot.institution_id
         AND section_a.session_id = common_slot.session_id
         AND section_a.class_name = common_slot.class_name
         AND section_a.technology_id <=> common_slot.technology_id
         AND section_a.day_of_week = common_slot.day_of_week
         AND section_a.start_time < common_slot.end_time
         AND section_a.end_time > common_slot.start_time
         AND TRIM(section_a.section) = 'A'
        WHERE common_slot.section IS NULL OR TRIM(common_slot.section) = ''
        LIMIT 1");
    if (!$conflicts) {
        throw new RuntimeException('m217 could not inspect timetable section conflicts: ' . $conn->error);
    }
    if ($conflicts->num_rows > 0) {
        throw new RuntimeException('m217 cannot move Common timetable slots because Section A contains an overlapping slot.');
    }

    if (!$conn->query("INSERT INTO academic_class_sections (institution_id, class_name, section, is_active)
        SELECT DISTINCT institution_id, class_name,
               COALESCE(NULLIF(TRIM(section), ''), 'A'), 1
        FROM timetables
        ON DUPLICATE KEY UPDATE is_active = 1")) {
        throw new RuntimeException('m217 could not configure existing timetable sections: ' . $conn->error);
    }

    if (!$conn->query("UPDATE timetables SET section = 'A' WHERE section IS NULL OR TRIM(section) = ''")) {
        throw new RuntimeException('m217 could not move Common timetable slots to Section A: ' . $conn->error);
    }

    if (!$conn->query("ALTER TABLE timetables MODIFY section VARCHAR(50) NOT NULL")) {
        throw new RuntimeException('m217 could not require timetable sections: ' . $conn->error);
    }

    $check = $conn->query("SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE()
          AND TABLE_NAME = 'timetables'
          AND CONSTRAINT_NAME = 'chk_timetables_section'");
    if (!$check) {
        throw new RuntimeException('m217 could not inspect timetable section constraints: ' . $conn->error);
    }
    if ($check->num_rows === 0 && !$conn->query("ALTER TABLE timetables
        ADD CONSTRAINT chk_timetables_section CHECK (TRIM(section) <> '')")) {
        throw new RuntimeException('m217 could not prevent Common timetable slots: ' . $conn->error);
    }

    $migration157 = require __DIR__ . '/m157_timetable_write_guards.php';
    if (!$migration157($conn)) {
        throw new RuntimeException('m217 could not refresh timetable write guards.');
    }

    return true;
};
