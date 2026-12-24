<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/app_context.php';
require_once __DIR__.'/../includes/ExaminationNavigation.php';
session_start();

function assertWorkflows(string $role, array $permissions, array $expected, bool $impersonating = false, array $tools = []): void
{
    $_SESSION = ['role' => $role, 'permissions' => $permissions, 'impersonation' => $impersonating];
    $actual = array_keys(ExaminationNavigation::workflows());
    $pages = array_keys(ExaminationNavigation::pages());
    $expectedPages = in_array('policies', $expected, true) ? array_merge(['overview'], $expected, $tools) : array_merge($expected, $tools);
    if ($pages !== $expectedPages) throw new RuntimeException('Unexpected policy dashboard access for ' . $role);
    if ($actual !== $expected) {
        throw new RuntimeException($role . ' unexpected workflows ' . implode(', ', $actual));
    }
}

$institution = ['enabled_modules' => 'exam_results'];
assertWorkflows('staff', ['exam_marks_enter'], ['teaching']);
assertWorkflows('staff', ['exam_results'], []);
assertWorkflows('admin', ['academic_policy_view'], ['policies']);
assertWorkflows('admin', ['all'], [], true);
assertWorkflows('student', ['all'], []);
if (extension_loaded('bcmath') && PHP_INT_SIZE >= 8) {
    $review = ['academic_policy_view','academic_policy_assign','exam_results','exam_roster_review','exam_marks_verify'];
    assertWorkflows('staff', $review, ['policies']);
    $prior = array_merge($review, ['exam_marks_enter','academic_policy_approve']);
    assertWorkflows('staff', $prior, ['policies','teaching']);
    if (ExaminationNavigation::calendarRequirements() !== [RolePermissionCatalog::MODULES['exam_institution_wide']]) {
        throw new RuntimeException('Dashboard must identify the missing examination scope.');
    }
    assertWorkflows('staff', array_merge($prior,['exam_institution_wide']), ['policies','calendar','marks','analytics'], false, ['impact','pilots']);
    if (ExaminationNavigation::calendarRequirements() !== []) throw new RuntimeException('Unexpected access warning.');
    assertWorkflows('admin', $review, ['policies','calendar','marks','analytics'], false, ['impact','pilots']);
    assertWorkflows('admin', ['all'], ['policies','calendar','eligibility','marks','results','analytics'], false, ['impact','pilots','legacy']);
}
$institution['enabled_modules'] = 'admit_cards';
assertWorkflows('admin', ['all'], []);
$institution['enabled_modules'] = 'academics';
assertWorkflows('staff', ['grading'], [], false, ['assessments']);
assertWorkflows('staff', ['grading'], [], true);
assertWorkflows('staff', ['homework'], []);
session_abort();
echo "Examination workspace access checks passed.\n";
