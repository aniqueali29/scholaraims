<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root . '/student_management/student_homework.php');
$service = file_get_contents($root . '/includes/HomeworkService.php');
$script = file_get_contents($root . '/student_management/assets/js/student_homework.js');
$layout = file_get_contents($root . '/student_management/views/student_homework/student_homework_layout.php');
$table = file_get_contents($root . '/student_management/views/student_homework/table.php');
$schema = file_get_contents($root . '/install/schema.sql');

$checks = [
    'AJAX submissions return JSON' => str_contains($controller, "header('Content-Type: application/json; charset=utf-8')"),
    'Oversized or unreadable requests return a useful error' => str_contains($controller, 'may exceed the server upload limit'),
    'Upload errors are validated instead of ignored' => str_contains($service, "\$file['error'] !== UPLOAD_ERR_NO_FILE"),
    'Client checks HTTP and application success' => str_contains($script, '!response.ok || !data.success'),
    'Client displays server submission errors' => str_contains($script, "showToast('Error: ' + err.message, 'danger')"),
    'Successful submission closes the modal' => str_contains($script, "getElementById('submitAssignmentModal')")
        && str_contains($script, '?.hide()'),
    'Student receives an irreversible submission warning' => str_contains($script, 'Once submitted, you cannot replace or resubmit this assignment.'),
    'Submitted records no longer show the upload action' => str_contains($table, "if (empty(\$hw['sub_status']))"),
    'Service blocks existing submissions' => str_contains($service, 'This assignment has already been submitted and cannot be resubmitted.'),
    'Service no longer updates duplicate student submissions' => !str_contains($service, 'submission_link = VALUES(submission_link)'),
    'Database enforces one submission per student and homework' => str_contains($schema, 'UNIQUE KEY `unique_student_homework` (`student_id`,`homework_id`)'),
    'Concurrent duplicate uploads are removed' => str_contains($service, '$errno === 1062')
        && str_contains($service, '!@unlink($storedFile)'),
    'Submission script is cache busted' => str_contains($layout, 'student_homework.js?v=<?php echo getAssetVersion(); ?>'),
];

$failed = array_keys(array_filter($checks, static fn (bool $passed): bool => !$passed));
if ($failed !== []) {
    fwrite(STDERR, "Student homework AJAX checks failed:\n- " . implode("\n- ", $failed) . "\n");
    exit(1);
}

echo "Student homework AJAX submission checks passed.\n";
