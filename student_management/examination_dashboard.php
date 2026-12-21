<?php
/**
 * Registration & Examinations permission-aware landing dashboard.
 */

ob_start();

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/DashboardService.php';
require_once __DIR__ . '/../includes/DepartmentService.php';
require_once __DIR__ . '/../includes/ExamResultService.php';
require_once __DIR__ . '/../includes/SbteRegistrationService.php';

$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
    && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

requireLogin($_SERVER['REQUEST_URI'] ?? null, $isAjax);

if (($_SESSION['role'] ?? '') === 'student') {
    http_response_code(403);
    exit('Access denied.');
}

$institution = requireInstitutionApproval($conn);
$institutionId = (int)$institution['id'];
$activeSessionId = (int)($institution['active_session_id'] ?? 0);

if (!checkPermission('dashboard_examinations')) {
    http_response_code(403);
    exit('Access denied: Examination Dashboard permission is required.');
}

$dashboardCapabilities = DashboardService::resolveDashboardCapabilities($_SESSION, $institution);
$dashboardOptions = array_merge(
    $dashboardCapabilities['allowed_views'] ?? [],
    $dashboardCapabilities['dashboard_links'] ?? []
);

$canViewStudents = checkPermission('exam_students');
$canManageStudents = $canViewStudents && checkPermission('exam_students_manage');
$canUseAdmitCards = isModuleEnabled('admit_cards', $institution) && checkPermission('admit_card_builder');
$canUseExamResults = checkPermission('exam_results');

$examinationTools = [];

if ($canViewStudents) {
    $examinationTools[] = [
        'label' => 'Student Registration',
        'description' => $canManageStudents
            ? 'View and update registration and examination student profiles.'
            : 'Explore student profiles and export the directory without editing.',
        'module' => 'students.php?context=examination',
        'icon' => 'ti ti-users',
        'tone' => 'blue',
    ];
}

if ($canViewStudents) {
    $examinationTools[] = [
        'label' => 'Board Registration & Reports', 'module' => 'sbte_registration_reports.php',
        'description' => 'Review SBTE registrations and technology summaries.',
        'icon' => 'ti ti-report-analytics', 'tone' => 'blue',
    ];
}

if ($canUseAdmitCards) {
    $examinationTools[] = [
        'label' => 'Admit Card Designer',
        'description' => 'Design, prepare, and print examination admit cards.',
        'module' => 'admit_card_builder.php',
        'icon' => 'ti ti-id-badge',
        'tone' => 'amber',
    ];
}

require_once __DIR__ . '/../includes/ExaminationNavigation.php';
$examinationTools = array_merge($examinationTools, array_values(ExaminationNavigation::workflows()));


if (!$isAjax && !defined('APP_SHELL_LOADED')) {
    header('Location: index.php?module=examination_dashboard.php');
    exit;
}

$registrationSummary = ['total' => 0, 'not_issued' => 0, 'awaiting_return' => 0, 'received' => 0, 'sent' => 0, 'overdue' => 0];
if ($canViewStudents && $activeSessionId > 0) {
    $registrationSummary = (new SbteRegistrationService($conn, $institutionId))->getStatusCounts([
        'session' => $activeSessionId,
        'status' => 'active',
    ]);
}

$examSummary = ['subjects' => 0, 'records' => 0, 'passed' => 0, 'failed' => 0, 'absent' => 0, 'withheld' => 0, 'not_entered' => 0, 'pass_rate' => 0.0];
if ($canUseExamResults && $activeSessionId > 0) {
    $institutionWide = hasInstitutionWideExamScope();
    $technologyIds = DepartmentService::getUserTechnologyIds($conn, (int)($_SESSION['user_id'] ?? 0));
    $examSummary = (new ExamResultService($conn, $institutionId))->getDashboardSummary(
        $activeSessionId,
        $technologyIds,
        !$institutionWide
    );
}

require __DIR__ . '/views/examination_dashboard/layout.php';

ob_end_flush();

