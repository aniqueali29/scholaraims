<?php

$service = file_get_contents(__DIR__ . '/../includes/QuizService.php');
$controller = file_get_contents(__DIR__ . '/../student_management/create_quiz.php');
$view = file_get_contents(__DIR__ . '/../student_management/views/quizzes/question_builder.php');
$migration = file_get_contents(__DIR__ . '/../includes/migrations/list/m231_assessment_event_origins.php');

function auto_grading_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

auto_grading_assert(str_contains($service, "source_type = 'quiz'") && str_contains($service, "'quiz', ?"), 'Quiz events are not created and maintained with a safe source identity.');
auto_grading_assert(str_contains($service, "UPDATE quizzes SET assessment_event_id = ?"), 'Automatic assessment events are not linked to their quiz.');
auto_grading_assert(str_contains($service, "LIKE '%quiz%'"), 'The active scheme Quiz category is not resolved automatically.');
auto_grading_assert(!str_contains($controller, "\$_POST['assessment_event_id']"), 'Quiz publication still accepts a manually selected assessment event.');
auto_grading_assert(!str_contains($view, 'name="assessment_event_id"'), 'The quiz builder still exposes the internal assessment-event selector.');
auto_grading_assert(str_contains($migration, 'uniq_assessment_event_source'), 'Automatic assessment events do not have a database identity guard.');

echo "Quiz automatic grading contract checks passed.\n";
