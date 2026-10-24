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
$canUseRollNumbers = checkPermission('roll_number_settings');
$canUseAdmitCards = isModuleEnabled('admit_cards', $institution) && checkPermission('admit_card_builder');
$canUseExamResults = checkPermission('exam_results') || checkPermission('grading') || checkPermission('performance');
$canUseIdCards = isModuleEnabled('id_cards', $institution) && checkPermission('id_card_builder');
$canUseQrGenerator = isModuleEnabled('qr_generator', $institution)
    && (checkPermission('qr_generator') || checkPermission('id_card_builder'));

$examinationTools = [];

if ($canViewStudents) {
    $examinationTools[] = [
        'label' => 'Students',
        'description' => $canManageStudents
            ? 'View and update registration and examination student profiles.'
            : 'Explore student profiles and export the directory without editing.',
        'module' => 'students.php?context=examination',
        'icon' => 'ti ti-users',
        'tone' => 'blue',
    ];
}

if ($canUseRollNumbers) {
    $examinationTools[] = [
        'label' => 'Roll Number Settings',
        'description' => 'Configure roll-number formats, sequences, and admission mappings.',
        'module' => 'roll_number_settings.php',
        'icon' => 'ti ti-number',
        'tone' => 'violet',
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

if ($canUseExamResults) {
    $examinationTools[] = [
        'label' => 'Exam & Sessional Marks',
        'description' => 'Enter, review, and compile examination results.',
        'module' => 'exam_results.php',
        'icon' => 'ti ti-report-analytics',
        'tone' => 'green',
    ];
}

if ($canUseIdCards) {
    $examinationTools[] = [
        'label' => 'Student ID Cards',
        'description' => 'Design and print student identity cards in batches.',
        'module' => 'id_card_builder.php',
        'icon' => 'ti ti-id',
        'tone' => 'cyan',
    ];
}

if ($canUseQrGenerator) {
    $examinationTools[] = [
        'label' => 'Bulk QR Generator',
        'description' => 'Generate printable QR codes and student labels in bulk.',
        'module' => 'qr_generator.php',
        'icon' => 'ti ti-qrcode',
        'tone' => 'slate',
    ];
}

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
    $institutionWide = hasInstitutionWideAcademicScope();
    $technologyIds = DepartmentService::getUserTechnologyIds($conn, (int)($_SESSION['user_id'] ?? 0));
    $examSummary = (new ExamResultService($conn, $institutionId))->getDashboardSummary(
        $activeSessionId,
        $technologyIds,
        !$institutionWide
    );
}

require __DIR__ . '/views/examination_dashboard/layout.php';

ob_end_flush();

