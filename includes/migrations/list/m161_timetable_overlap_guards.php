<?php

return function(mysqli $conn): bool {
    $overlaps = [
        'class' => "SELECT 1 FROM timetables a JOIN timetables b
                    ON b.id > a.id
                   AND b.institution_id = a.institution_id
                   AND b.session_id = a.session_id
                   AND b.day_of_week = a.day_of_week
                   AND b.technology_id <=> a.technology_id
                   AND b.class_name = a.class_name
                   AND COALESCE(b.section, '') = COALESCE(a.section, '')
                   AND b.start_time < a.end_time AND b.end_time > a.start_time LIMIT 1",
        'teacher' => "SELECT 1 FROM timetables a JOIN timetables b
                      ON b.id > a.id
                     AND b.institution_id = a.institution_id
                     AND b.session_id = a.session_id
                     AND b.day_of_week = a.day_of_week
                     AND b.staff_id = a.staff_id AND a.staff_id IS NOT NULL
                     AND b.start_time < a.end_time AND b.end_time > a.start_time LIMIT 1",
        'room' => "SELECT 1 FROM timetables a JOIN timetables b
                   ON b.id > a.id
                  AND b.institution_id = a.institution_id
                  AND b.session_id = a.session_id
                  AND b.day_of_week = a.day_of_week
                  AND b.room_number = a.room_number
                  AND a.room_number IS NOT NULL AND TRIM(a.room_number) <> ''
                  AND b.start_time < a.end_time AND b.end_time > a.start_time LIMIT 1",
    ];
    foreach ($overlaps as $scope => $sql) {
        $result = $conn->query($sql);
        if (!$result) {
            throw new RuntimeException("m161 could not audit timetable {$scope} overlaps: " . $conn->error);
        }
        if ($result->num_rows > 0) {
            throw new RuntimeException("m161 refused to install guards because timetable {$scope} overlaps exist");
        }
    }

    $rebuildGuards = require __DIR__ . '/m157_timetable_write_guards.php';
    return $rebuildGuards($conn);
};
