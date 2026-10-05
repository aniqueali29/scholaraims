<?php

$script = file_get_contents(__DIR__ . '/../student_management/assets/js/student_portal_shell.js');
if (!is_string($script)
    || !str_contains($script, "const HASH_ALIASES = { timetables: 'timetable' }")
    || !str_contains($script, 'hashName = HASH_ALIASES[hashName] || hashName;')
    || !str_contains($script, 'cleanHash = HASH_ALIASES[cleanHash] || cleanHash;')
    || !str_contains($script, 'This portal page is unavailable.')) {
    fwrite(STDERR, "FAIL: Student portal timetable aliases or invalid-route fallback are missing.\n");
    exit(1);
}

echo "Student portal navigation checks passed.\n";
