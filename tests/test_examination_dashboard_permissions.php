<?php

function examinationDashboardAssert(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

$root = dirname(__DIR__);
$controller = (string)file_get_contents($root . '/student_management/examination_dashboard.php');
$view = (string)file_get_contents($root . '/student_management/views/examination_dashboard/layout.php');
$sidebar = (string)file_get_contents($root . '/student_management/views/layout/sidebar.php');

examinationDashboardAssert(!str_contains($controller, "checkPermission('dashboard_examinations')"), 'Dashboard requires no separate permission');
examinationDashboardAssert(str_contains($controller, 'requireLogin('), 'Dashboard requires an authenticated staff session');
examinationDashboardAssert(str_contains($controller, 'requireInstitutionApproval($conn)'), 'Dashboard requires an approved institution');
examinationDashboardAssert(str_contains($controller, "if (\$examinationTools === [])"), 'Dashboard fails closed when no examination access exists');
examinationDashboardAssert(str_contains($controller, "checkPermission('exam_students')"), 'Students card follows examination student access');
examinationDashboardAssert(str_contains($controller, "checkPermission('exam_students_manage')"), 'Students card distinguishes read-only and full access');
examinationDashboardAssert(str_contains($controller, "checkPermission('roll_number_settings')"), 'Roll-number card follows its permission');
examinationDashboardAssert(str_contains($controller, "checkPermission('admit_card_builder')"), 'Admit-card card follows its permission');
examinationDashboardAssert(str_contains($controller, "checkPermission('exam_results')"), 'Results card follows its permission');
examinationDashboardAssert(str_contains($controller, "checkPermission('id_card_builder')"), 'ID-card card follows its permission');
examinationDashboardAssert(str_contains($controller, "checkPermission('qr_generator')"), 'QR card follows its permission');
examinationDashboardAssert(str_contains($view, 'foreach ($examinationTools as $tool)'), 'View renders only authorized tool definitions');
examinationDashboardAssert(str_contains($sidebar, 'data-module="examination_dashboard.php"'), 'Registration & Examinations sidebar exposes the dashboard');

echo "Examination dashboard permission checks passed.\n";

