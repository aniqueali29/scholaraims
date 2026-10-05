<?php

function subject_stats_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$root = dirname(__DIR__);
$controller = file_get_contents($root . '/student_management/subjects.php');
$layout = file_get_contents($root . '/student_management/views/subjects/subjects_layout.php');
$service = file_get_contents($root . '/includes/TimetableService.php');

subject_stats_assert(str_contains($controller, 'summarizeSubjects($subjects)'), 'Subjects controller does not prepare statistics from the authorized result set.');
subject_stats_assert(str_contains($layout, 'id="subjects-stats-container"'), 'Subjects statistics cards are missing.');
foreach (['Catalog Subjects', 'Academic Mappings', 'Teacher Assigned', 'Needs Scheduling'] as $label) {
    subject_stats_assert(str_contains($layout, $label), "Missing subject statistic: {$label}.");
}
subject_stats_assert(str_contains($service, "'unscheduled' => \$total - \$scheduled"), 'Unscheduled subject count is not derived from the same result set.');

require_once $root . '/includes/TimetableService.php';
$timetableService = (new ReflectionClass(TimetableService::class))->newInstanceWithoutConstructor();
$stats = $timetableService->summarizeSubjects([
    ['is_scheduled' => 2, 'teacher_id' => 11],
    ['is_scheduled' => 0, 'teacher_id' => null],
    ['is_scheduled' => 1, 'teacher_id' => null],
]);
subject_stats_assert($stats === ['total' => 3, 'scheduled' => 2, 'assigned' => 1, 'unscheduled' => 1], 'Subject statistics aggregation is incorrect.');

echo "Subject statistics UI checks passed.\n";
