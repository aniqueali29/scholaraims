<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root . '/student_management/create_quiz.php');
$view = file_get_contents($root . '/student_management/views/quizzes/question_builder.php');
$service = file_get_contents($root . '/includes/QuizService.php');

$checks = [
    'Quiz form exposes the violation limit field' => str_contains($view, 'name="violation_limit"'),
    'Quiz form keeps the default at two violations' => str_contains($view, "['violation_limit'] ?? 2"),
    'Quiz form limits the accepted UI range' => str_contains($view, 'name="violation_limit"')
        && str_contains($view, 'min="1" max="10"'),
    'Quiz controller includes the submitted limit' => str_contains($controller, "'violation_limit' => intval(\$_POST['violation_limit'] ?? 2)"),
    'Quiz service validates the lower limit' => str_contains($service, '$violation_limit < 1'),
    'Quiz service validates the upper limit' => str_contains($service, '$violation_limit > 10'),
    'Quiz updates persist the limit' => str_contains($service, 'passing_percentage=?, violation_limit=? WHERE id=? AND institution_id=?'),
    'Quiz inserts persist the limit' => str_contains($service, 'passing_percentage, violation_limit) VALUES'),
];

$failed = array_keys(array_filter($checks, static fn (bool $passed): bool => !$passed));
if ($failed !== []) {
    fwrite(STDERR, "Quiz violation limit checks failed:\n- " . implode("\n- ", $failed) . "\n");
    exit(1);
}

echo "Quiz violation limit UI and persistence checks passed.\n";
