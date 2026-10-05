<?php

function timetable_common_section_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$root = dirname(__DIR__);
$service = file_get_contents($root . '/includes/TimetableService.php');
$filters = file_get_contents($root . '/student_management/views/timetables/filters.php');
$script = file_get_contents($root . '/student_management/assets/js/timetables.js');

timetable_common_section_assert(
    str_contains($service, "array_key_exists('section', \$params)")
        && str_contains($service, '!$section_was_provided'),
    'Timetable dashboard does not distinguish an omitted section from an explicit common section.'
);
timetable_common_section_assert(
    str_contains($filters, '>Common / All Sections</option>'),
    'Timetable section filter does not expose the common section scope.'
);
timetable_common_section_assert(
    str_contains($script, "sectionParam !== null ? sectionParam"),
    'Timetable navigation still replaces an explicit empty section with the default section.'
);

echo "Timetable common-section navigation checks passed.\n";
