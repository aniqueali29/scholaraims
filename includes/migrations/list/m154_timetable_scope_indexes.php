<?php

return function(mysqli $conn): bool {
    $indexExists = static function(string $table, string $index) use ($conn): bool {
        $stmt = $conn->prepare(
            'SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? LIMIT 1'
        );
        $stmt->bind_param('ss', $table, $index);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $exists;
    };

    $clauses = [];
    foreach (['idx_timetable_overlap', 'idx_timetable_teacher', 'idx_timetable_room'] as $index) {
        if ($indexExists('timetables', $index)) $clauses[] = "DROP INDEX `{$index}`";
    }
    $clauses[] = 'ADD KEY `idx_timetable_overlap` (`institution_id`,`session_id`,`technology_id`,`class_name`,`section`,`day_of_week`,`start_time`,`end_time`)';
    $clauses[] = 'ADD KEY `idx_timetable_teacher` (`institution_id`,`session_id`,`staff_id`,`day_of_week`,`start_time`,`end_time`)';
    $clauses[] = 'ADD KEY `idx_timetable_room` (`institution_id`,`session_id`,`room_number`,`day_of_week`,`start_time`,`end_time`)';

    if (!$conn->query('ALTER TABLE `timetables` ' . implode(', ', $clauses))) {
        throw new RuntimeException('m154 could not create timetable scope indexes: ' . $conn->error);
    }

    if (!$indexExists('student_admissions', 'idx_sa_student_session_status') && !$conn->query(
        'ALTER TABLE `student_admissions` ADD KEY `idx_sa_student_session_status` (`institution_id`,`student_id`,`academic_session_id`,`status`,`id`)'
    )) {
        throw new RuntimeException('m154 could not create portal admission scope index: ' . $conn->error);
    }

    return true;
};
