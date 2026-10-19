<?php

require_once __DIR__ . '/../includes/AcademicClassService.php';

$rows = [
    ['class_name' => '1st Year', 'section' => 'B', 'department_id' => 1, 'technology_id' => 10],
    ['class_name' => '1st Year', 'section' => 'A', 'department_id' => 1, 'technology_id' => 10],
    ['class_name' => '1st Year', 'section' => 'C', 'department_id' => 2, 'technology_id' => 20],
    ['class_name' => '2nd Year', 'section' => 'A', 'department_id' => 1, 'technology_id' => 10],
];

$actual = AcademicClassService::filterSectionOptions($rows, '1st Year', 1, 10);
if ($actual !== ['A', 'B']) {
    fwrite(STDERR, 'FAIL: Section options were not filtered by class and program.' . PHP_EOL);
    exit(1);
}

$restricted = AcademicClassService::filterSectionOptions($rows, '1st Year', null, null, [20], true);
if ($restricted !== ['C']) {
    fwrite(STDERR, 'FAIL: Restricted section options escaped assigned technology scope.' . PHP_EOL);
    exit(1);
}

$sources = [
    __DIR__ . '/../student_management/quizzes.php' => "'section' => \$section_filter",
    __DIR__ . '/../includes/HomeworkService.php' => 'AND h.section = ?',
    __DIR__ . '/../includes/OnlineClassService.php' => 'AND oc.section = ?',
];
foreach ($sources as $file => $needle) {
    $source = file_get_contents($file);
    if (!is_string($source) || !str_contains($source, $needle)) {
        fwrite(STDERR, 'FAIL: Section filtering is not wired through ' . basename($file) . PHP_EOL);
        exit(1);
    }
}

echo "Learning section filter checks passed.\n";
