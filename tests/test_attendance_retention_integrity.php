<?php

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';

$root = dirname(__DIR__);
$schema = file_get_contents($root . '/install/schema.sql') ?: '';
$migration = file_get_contents($root . '/includes/migrations/list/m311_preserve_subject_attendance_history.php') ?: '';

$failures = [];
if (!str_contains($schema, 'fk_attendance_student_retain') || !str_contains($schema, 'ON DELETE RESTRICT ON UPDATE RESTRICT')) {
    $failures[] = 'fresh-install schema does not retain subject attendance';
}
if (!str_contains($migration, "TABLE_NAME = 'attendance'") || !str_contains($migration, 'DROP FOREIGN KEY')) {
    $failures[] = 'upgrade migration does not replace destructive attendance foreign keys';
}

$result = $conn->query("
    SELECT rc.DELETE_RULE, rc.UPDATE_RULE
    FROM information_schema.KEY_COLUMN_USAGE kcu
    JOIN information_schema.REFERENTIAL_CONSTRAINTS rc
      ON rc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA
     AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
     AND rc.TABLE_NAME = kcu.TABLE_NAME
    WHERE kcu.CONSTRAINT_SCHEMA = DATABASE()
      AND kcu.TABLE_NAME = 'attendance'
      AND kcu.COLUMN_NAME = 'student_id'
      AND kcu.REFERENCED_TABLE_NAME = 'students'
");
$rules = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $rules[] = strtoupper((string)$row['DELETE_RULE']);
    }
}
if (count($rules) !== 1 || !in_array($rules[0], ['RESTRICT', 'NO ACTION'], true)) {
    $failures[] = 'live schema still permits destructive student deletion: ' . implode(',', $rules);
}

if ($failures) {
    fwrite(STDERR, 'FAIL: ' . implode('; ', $failures) . PHP_EOL);
    exit(1);
}

echo "Attendance retention integrity: PASS\n";
