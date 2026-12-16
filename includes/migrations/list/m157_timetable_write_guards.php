<?php

return function(mysqli $conn): bool {
    $buildTrigger = static function(string $name, string $event) use ($conn): void {
        if (!$conn->query("DROP TRIGGER IF EXISTS `{$name}`")) {
            throw new RuntimeException("m157 could not reset {$name}: " . $conn->error);
        }

        // This builder also runs on installations predating m320.
        $shiftGuard = $conn->query("SHOW COLUMNS FROM timetables LIKE 'schedule_shift'")->num_rows
            ? "AND (existing.schedule_shift = '' OR NEW.schedule_shift = '' OR existing.schedule_shift = NEW.schedule_shift)"
            : '';
        $sql = "CREATE TRIGGER `{$name}` BEFORE {$event} ON `timetables`
                FOR EACH ROW
                BEGIN
                    IF NEW.session_id IS NULL OR NEW.session_id <= 0 OR NOT EXISTS (
                        SELECT 1 FROM academic_sessions s
                        WHERE s.id = NEW.session_id AND s.institution_id = NEW.institution_id
                    ) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid timetable session scope';
                    END IF;

                    IF NEW.technology_id IS NULL OR NEW.technology_id <= 0 THEN
                        IF EXISTS (
                            SELECT 1 FROM technologies tech
                            JOIN departments d ON d.id = tech.dept_id
                            WHERE d.institution_id = NEW.institution_id
                        ) THEN
                            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Timetable technology is required';
                        END IF;
                    ELSEIF NOT EXISTS (
                        SELECT 1 FROM technologies tech
                        JOIN departments d ON d.id = tech.dept_id
                        WHERE tech.id = NEW.technology_id AND d.institution_id = NEW.institution_id
                    ) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid timetable technology scope';
                    END IF;

                    IF NEW.day_of_week NOT IN ('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday') THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid timetable weekday';
                    END IF;
                    IF NEW.class_name IS NULL OR TRIM(NEW.class_name) = '' THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Timetable class is required';
                    END IF;
                    IF NEW.section IS NULL OR TRIM(NEW.section) = '' OR NOT EXISTS (
                        SELECT 1 FROM academic_class_sections configured_section
                        WHERE configured_section.institution_id = NEW.institution_id
                          AND configured_section.class_name = NEW.class_name
                          AND configured_section.section = NEW.section
                          AND configured_section.is_active = 1
                    ) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Timetable section is not configured';
                    END IF;
                    IF NEW.end_time <= NEW.start_time THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid timetable time range';
                    END IF;
                    IF NEW.is_break IS NULL OR NEW.is_break NOT IN (0, 1) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid timetable break flag';
                    END IF;
                    IF NEW.color_code IS NOT NULL AND NEW.color_code <> ''
                       AND NEW.color_code NOT REGEXP '^#[0-9A-Fa-f]{6}$' THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid timetable color';
                    END IF;

                    IF NEW.is_break = 1 THEN
                        IF NEW.subject_id IS NOT NULL OR NEW.staff_id IS NOT NULL THEN
                            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid timetable break assignment';
                        END IF;
                    ELSE
                        IF NEW.subject_id IS NULL OR NOT EXISTS (
                            SELECT 1 FROM subjects sub
                            WHERE sub.id = NEW.subject_id
                              AND sub.institution_id = NEW.institution_id
                              AND sub.technology_id <=> NEW.technology_id
                              AND sub.class_name = NEW.class_name
                              AND (COALESCE(sub.section, '') = '' OR COALESCE(sub.section, '') = COALESCE(NEW.section, ''))
                              AND COALESCE(sub.is_archived, 0) = 0
                        ) THEN
                            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid timetable subject scope';
                        END IF;
                    END IF;

                    IF NEW.staff_id IS NOT NULL AND (
                        NOT EXISTS (
                            SELECT 1 FROM users u
                            WHERE u.id = NEW.staff_id AND u.institution_id = NEW.institution_id
                              AND u.role NOT IN ('student', 'parent')
                        ) OR (NEW.technology_id IS NOT NULL AND NEW.technology_id > 0 AND NOT EXISTS (
                            SELECT 1 FROM user_technologies ut
                            WHERE ut.user_id = NEW.staff_id AND ut.technology_id = NEW.technology_id
                        ))
                    ) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid timetable teacher scope';
                    END IF;

                    IF EXISTS (
                        SELECT 1 FROM timetables existing
                        WHERE existing.id <> COALESCE(NEW.id, 0)
                          AND existing.institution_id = NEW.institution_id
                          AND existing.session_id = NEW.session_id
                          AND existing.day_of_week = NEW.day_of_week
                          AND existing.technology_id <=> NEW.technology_id
                          AND existing.class_name = NEW.class_name
                          AND COALESCE(existing.section, '') = COALESCE(NEW.section, '')
                          {$shiftGuard}
                          AND existing.start_time < NEW.end_time
                          AND existing.end_time > NEW.start_time
                    ) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Timetable class overlap';
                    END IF;
                    IF NEW.staff_id IS NOT NULL AND EXISTS (
                        SELECT 1 FROM timetables existing
                        WHERE existing.id <> COALESCE(NEW.id, 0)
                          AND existing.institution_id = NEW.institution_id
                          AND existing.session_id = NEW.session_id
                          AND existing.day_of_week = NEW.day_of_week
                          AND existing.staff_id = NEW.staff_id
                          AND existing.start_time < NEW.end_time
                          AND existing.end_time > NEW.start_time
                    ) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Timetable teacher overlap';
                    END IF;
                    IF NEW.room_number IS NOT NULL AND TRIM(NEW.room_number) <> '' AND EXISTS (
                        SELECT 1 FROM timetables existing
                        WHERE existing.id <> COALESCE(NEW.id, 0)
                          AND existing.institution_id = NEW.institution_id
                          AND existing.session_id = NEW.session_id
                          AND existing.day_of_week = NEW.day_of_week
                          AND existing.room_number = NEW.room_number
                          AND existing.start_time < NEW.end_time
                          AND existing.end_time > NEW.start_time
                    ) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Timetable room overlap';
                    END IF;
                END";

        if (!$conn->query($sql)) {
            throw new RuntimeException("m157 could not create {$name}: " . $conn->error);
        }
    };

    $buildTrigger('trg_timetables_scope_insert', 'INSERT');
    $buildTrigger('trg_timetables_scope_update', 'UPDATE');
    return true;
};
