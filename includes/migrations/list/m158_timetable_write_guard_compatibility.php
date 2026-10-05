<?php

return function(mysqli $conn): bool {
    $migration = require __DIR__ . '/m157_timetable_write_guards.php';
    return $migration($conn);
};
