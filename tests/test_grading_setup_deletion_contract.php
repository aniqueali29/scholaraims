<?php

$service = file_get_contents(__DIR__ . '/../includes/GradingSetupService.php');
$controller = file_get_contents(__DIR__ . '/../student_management/grading_setup_ajax.php');
$view = file_get_contents(__DIR__ . '/../student_management/views/academic_policies/assessments.php');
$registry = file_get_contents(__DIR__ . '/../includes/AuditActionRegistry.php');

function grading_delete_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

grading_delete_assert(str_contains($service, "['Draft', 'Archived']") && str_contains($service, "category_count'] > 0"), 'Scheme removal must require an empty Draft or Archived scheme.');
grading_delete_assert(str_contains($service, 'Cannot delete this category. It is referenced by'), 'Category removal must protect categories carrying assessment history.');
grading_delete_assert(substr_count($service, 'AND institution_id = ?') >= 3, 'Destructive grading queries must retain tenant scope.');
grading_delete_assert(str_contains($service, "source_type = 'manual'") && str_contains($service, "record_count'] > 0") && str_contains($service, "quiz_links'] > 0") && str_contains($service, "homework_links'] > 0"), 'Manual exam removal must reject generated or referenced records.');
grading_delete_assert(str_contains($controller, "case 'delete_scheme':") && str_contains($controller, "case 'delete_event':"), 'Deletion endpoints are not wired through the protected grading controller.');
grading_delete_assert(str_contains($view, "data-grading-action=\"delete-scheme\"") && str_contains($view, "data-grading-action=\"delete-event\""), 'Deletion controls are missing from Assessment Setup.');
grading_delete_assert(str_contains($registry, "'GRADING_SCHEME_DELETED'") && str_contains($registry, "'ASSESSMENT_EVENT_DELETED'"), 'Destructive grading actions are not registered for canonical audit logging.');

echo "Grading setup deletion contract checks passed.\n";
