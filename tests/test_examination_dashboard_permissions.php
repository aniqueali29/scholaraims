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
$appShell = (string)file_get_contents($root . '/student_management/index.php');
$dashboardService = (string)file_get_contents($root . '/includes/DashboardService.php');
$dashboardHeader = (string)file_get_contents($root . '/student_management/views/dashboard/header.php');

examinationDashboardAssert(str_contains($controller, "checkPermission('dashboard_examinations')"), 'Dashboard requires its separate permission');
examinationDashboardAssert(str_contains($controller, 'requireLogin('), 'Dashboard requires an authenticated staff session');
examinationDashboardAssert(str_contains($controller, 'requireInstitutionApproval($conn)'), 'Dashboard requires an approved institution');
examinationDashboardAssert(!str_contains($controller, "if (\$examinationTools === [])"), 'Dashboard can render an empty workspace after dashboard access is granted');
examinationDashboardAssert(str_contains($controller, "checkPermission('exam_students')"), 'Students card follows examination student access');
examinationDashboardAssert(str_contains($controller, "checkPermission('exam_students_manage')"), 'Students card distinguishes read-only and full access');
examinationDashboardAssert(str_contains($controller, "checkPermission('roll_number_settings')"), 'Roll-number card follows its permission');
examinationDashboardAssert(str_contains($controller, "checkPermission('admit_card_builder')"), 'Admit-card card follows its permission');
examinationDashboardAssert(str_contains($controller, "checkPermission('exam_results')"), 'Results card follows its permission');
examinationDashboardAssert(str_contains($controller, "checkPermission('id_card_builder')"), 'ID-card card follows its permission');
examinationDashboardAssert(str_contains($controller, "checkPermission('qr_generator')"), 'QR card follows its permission');
examinationDashboardAssert(str_contains($view, 'foreach ($examinationTools as $tool)'), 'View renders only authorized tool definitions');
examinationDashboardAssert(str_contains($view, 'No examination tools assigned'), 'View explains when dashboard access has no operational tools');
examinationDashboardAssert(!str_contains($view, 'Student Access'), 'Dashboard omits the redundant Student Access summary card');
examinationDashboardAssert(str_contains($sidebar, '$can_see_examinations_dashboard = checkPermission(\'dashboard_examinations\')'), 'Sidebar resolves the dedicated dashboard permission');
examinationDashboardAssert(str_contains($sidebar, 'if ($can_see_examinations_dashboard)'), 'Sidebar hides the dashboard link without its permission');
examinationDashboardAssert(
    preg_match('/<\?php if \(\$can_see_examinations_dashboard\): \?>[\s\S]*?<\?php endif; \?>\s*<\?php if \(\$can_see_exam_students\): \?>/', $sidebar) === 1,
    'Students navigation is independent from the examination dashboard permission'
);
examinationDashboardAssert(str_contains($appShell, "checkPermission('dashboard_examinations')"), 'App shell recognizes the examination dashboard landing permission');
examinationDashboardAssert(str_contains($appShell, "getAppBaseUrl() . 'examination-dashboard'"), 'Examination-only accounts land on their assigned dashboard');
examinationDashboardAssert(str_contains($appShell, "checkPermission('exam_students')") && str_contains($appShell, "getAppBaseUrl() . 'students?context=examination'"), 'Student-read accounts land on the examination roster when dashboard access is absent');
examinationDashboardAssert(str_contains($appShell, '!$hasStandardDashboard'), 'Standard dashboard grants keep their existing landing page');
examinationDashboardAssert(str_contains($dashboardService, "checkPermission('dashboard_examinations')"), 'Main dashboard switcher follows the separate examination permission');
examinationDashboardAssert(str_contains($dashboardService, "'module' => 'examination_dashboard.php'"), 'Switcher targets the secured examination dashboard module');
examinationDashboardAssert(str_contains($dashboardHeader, "\$capabilities['dashboard_links']"), 'Main dashboard renders permission-controlled external dashboard links');
examinationDashboardAssert(str_contains($dashboardHeader, 'data-dashboard-module='), 'Examination dashboard link uses the existing SPA module navigation');

echo "Examination dashboard permission checks passed.\n";

