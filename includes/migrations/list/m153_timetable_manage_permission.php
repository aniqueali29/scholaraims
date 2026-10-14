<?php

return function(mysqli $conn): bool {
    $roleStmt = $conn->prepare(
        "UPDATE roles
         SET permissions = CONCAT(TRIM(BOTH ',' FROM permissions), ',timetable_manage')
         WHERE role_slug = 'coordinator'
           AND permissions IS NOT NULL
           AND permissions <> ''
           AND permissions <> 'all'
           AND FIND_IN_SET('timetable', REPLACE(permissions, ' ', '')) > 0
           AND FIND_IN_SET('timetable_manage', REPLACE(permissions, ' ', '')) = 0"
    );
    $userStmt = $conn->prepare(
        "UPDATE users
         SET permissions = CONCAT(TRIM(BOTH ',' FROM permissions), ',timetable_manage')
         WHERE role = 'coordinator'
           AND permissions IS NOT NULL
           AND permissions <> ''
           AND permissions <> 'all'
           AND FIND_IN_SET('timetable', REPLACE(permissions, ' ', '')) > 0
           AND FIND_IN_SET('timetable_manage', REPLACE(permissions, ' ', '')) = 0"
    );
    if (!$roleStmt || !$userStmt) {
        throw new RuntimeException('m153 could not prepare timetable permission migration: ' . $conn->error);
    }
    if (!$roleStmt->execute() || !$userStmt->execute()) {
        throw new RuntimeException('m153 could not migrate coordinator timetable permissions.');
    }
    $roleStmt->close();
    $userStmt->close();
    return true;
};
