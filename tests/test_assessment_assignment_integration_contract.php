<?php

$context = file_get_contents(__DIR__ . '/../includes/app_context.php');
$performanceService = file_get_contents(__DIR__ . '/../includes/PerformanceService.php');
$performanceAjax = file_get_contents(__DIR__ . '/../student_management/performance_ajax.php');
$homeworkService = file_get_contents(__DIR__ . '/../includes/HomeworkService.php');
$homeworkReview = file_get_contents(__DIR__ . '/../student_management/homework_review.php');
$gradingEngine = file_get_contents(__DIR__ . '/../includes/GradingEngine.php');
$gradingService = file_get_contents(__DIR__ . '/../includes/GradingSetupService.php');
$gradingAjax = file_get_contents(__DIR__ . '/../student_management/grading_setup_ajax.php');
$examAjax = file_get_contents(__DIR__ . '/../student_management/exam_results_ajax.php');

function assessment_integration_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

assessment_integration_assert(str_contains($context, 'function hasInstitutionWideAcademicScope()'), 'Academic data scope is not centralized.');
assessment_integration_assert(str_contains($performanceService, 'return $ids ?') && str_contains($performanceService, "' AND 1 = 0'"), 'Empty staff technology assignments do not fail closed.');
assessment_integration_assert(str_contains($performanceAjax, 'hasInstitutionWideAcademicScope()') && str_contains($performanceAjax, '$user_tech_ids'), 'Performance endpoints do not apply the shared role/program scope.');
assessment_integration_assert(!str_contains($examAjax, "['admin', 'super_admin', 'staff', 'teacher']"), 'Exam results still contain a role-name permission bypass.');
assessment_integration_assert(str_contains($homeworkReview, 'DepartmentService::getUserTechnologyIds') && str_contains($homeworkReview, "in_array((int)\$hw['technology_id']"), 'Homework review does not check every assigned program.');
assessment_integration_assert(str_contains($homeworkService, "'homework', ?") && str_contains($homeworkService, 'UPDATE homework SET assessment_event_id = ?'), 'Homework is not linked to an automatic assessment event.');
assessment_integration_assert(str_contains($homeworkService, 'WHERE hs.id = ? AND h.id = ? AND h.institution_id = ?'), 'Single homework grading is not bound to the requested assignment.');
assessment_integration_assert(str_contains($homeworkService, 'JOIN homework h ON h.id = ? AND h.institution_id = ?') && str_contains($homeworkService, 's.session_id = h.session_id'), 'Bulk homework grading is not restricted to the assignment cohort.');
assessment_integration_assert(substr_count($gradingEngine, 'ae.academic_session_id') >= 6 && substr_count($gradingEngine, 'ae.institution_id') >= 6, 'Canonical grading does not consistently enforce tenant/session boundaries.');
assessment_integration_assert(substr_count($gradingService, "'actor_user_id' => \$user_id") >= 6, 'Grading configuration audit events do not consistently identify the actor.');
assessment_integration_assert(str_contains($gradingAjax, 'addCategory($conn, $institution_id, $scheme_id, $name, $weight, $aggMethod, $user_id)'), 'The grading controller does not pass the authenticated actor to category changes.');

echo "Assessment and assignment integration contract checks passed.\n";
