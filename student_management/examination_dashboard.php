<?php
/**
 * Registration & Examinations permission-aware landing dashboard.
 */

ob_start();

require_once __DIR__ . '/../includes/bootstrap.php';

$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
    && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

requireLogin($_SERVER['REQUEST_URI'] ?? null, $isAjax);

if (($_SESSION['role'] ?? '') === 'student') {
    http_response_code(403);
    exit('Access denied.');
}

$institution = requireInstitutionApproval($conn);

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
        'access' => $canManageStudents ? 'Full Access' : 'Read Only',
    ];
}

if ($canUseRollNumbers) {
    $examinationTools[] = [
        'label' => 'Roll Number Settings',
        'description' => 'Configure roll-number formats, sequences, and admission mappings.',
        'module' => 'roll_number_settings.php',
        'icon' => 'ti ti-number',
        'tone' => 'violet',
        'access' => 'Manage',
    ];
}

if ($canUseAdmitCards) {
    $examinationTools[] = [
        'label' => 'Admit Card Designer',
        'description' => 'Design, prepare, and print examination admit cards.',
        'module' => 'admit_card_builder.php',
        'icon' => 'ti ti-id-badge',
        'tone' => 'amber',
        'access' => 'Manage',
    ];
}

if ($canUseExamResults) {
    $examinationTools[] = [
        'label' => 'Exam & Sessional Marks',
        'description' => 'Enter, review, and compile examination results.',
        'module' => 'exam_results.php',
        'icon' => 'ti ti-report-analytics',
        'tone' => 'green',
        'access' => 'Manage',
    ];
}

if ($canUseIdCards) {
    $examinationTools[] = [
        'label' => 'Student ID Cards',
        'description' => 'Design and print student identity cards in batches.',
        'module' => 'id_card_builder.php',
        'icon' => 'ti ti-id',
        'tone' => 'cyan',
        'access' => 'Manage',
    ];
}

if ($canUseQrGenerator) {
    $examinationTools[] = [
        'label' => 'Bulk QR Generator',
        'description' => 'Generate printable QR codes and student labels in bulk.',
        'module' => 'qr_generator.php',
        'icon' => 'ti ti-qrcode',
        'tone' => 'slate',
        'access' => 'Manage',
    ];
}

if ($examinationTools === []) {
    http_response_code(403);
    echo '<div class="alert alert-warning m-4">No Registration &amp; Examinations access has been assigned to this account.</div>';
    exit;
}

if (!$isAjax && !defined('APP_SHELL_LOADED')) {
    header('Location: index.php?module=examination_dashboard.php');
    exit;
}

$studentAccess = $canManageStudents ? 'Full Access' : ($canViewStudents ? 'Read Only' : 'Not Assigned');
$academicToolCount = (int)$canViewStudents + (int)$canUseRollNumbers + (int)$canUseExamResults;
$printToolCount = (int)$canUseAdmitCards + (int)$canUseIdCards + (int)$canUseQrGenerator;

require __DIR__ . '/views/examination_dashboard/layout.php';

ob_end_flush();

