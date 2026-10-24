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
$sbteService = (string)file_get_contents($root . '/includes/SbteRegistrationService.php');
$examResultService = (string)file_get_contents($root . '/includes/ExamResultService.php');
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
examinationDashboardAssert(str_contains($controller, 'getStatusCounts('), 'Dashboard loads the active-session registration pipeline');
examinationDashboardAssert(str_contains($controller, 'getDashboardSummary('), 'Dashboard loads examination-result activity');
examinationDashboardAssert(str_contains($controller, 'resolveDashboardCapabilities(') && str_contains($controller, "['dashboard_links']"), 'Dashboard reuses the permission-built dashboard switcher');
examinationDashboardAssert(str_contains($sbteService, 'AS overdue'), 'Registration summary identifies overdue form returns');
examinationDashboardAssert(str_contains($examResultService, 'public function getDashboardSummary('), 'Examination summary is provided by the domain service');
examinationDashboardAssert(str_contains($view, 'Registration Workflow') && str_contains($view, 'Examination Result Activity'), 'Dashboard presents operational registration and examination reporting');
examinationDashboardAssert(str_contains($view, 'Form Not Issued') && str_contains($view, 'Awaiting Return') && str_contains($view, 'REG Received') && str_contains($view, 'Sent to SBTE'), 'Dashboard exposes the complete registration pipeline');
examinationDashboardAssert(str_contains($view, 'foreach ($examinationTools as $tool)'), 'View keeps authorized modules as quick actions');
examinationDashboardAssert(str_contains($view, 'welcome-banner') && str_contains($view, 'admission-kpi-grid') && str_contains($view, 'admission-dashboard-primary'), 'Dashboard reuses the established operational dashboard visual system');
examinationDashboardAssert(str_contains($view, 'dash-view-switcher') && str_contains($view, "dashboard_home.php?view="), 'Examination dashboard can switch back to each authorized main dashboard view');
examinationDashboardAssert(str_contains($view, 'Priority Overview') && str_contains($view, 'Overdue Returns'), 'Dashboard surfaces operational exceptions instead of permission metadata');
examinationDashboardAssert(!str_contains($view, 'Available Tools') && !str_contains($view, 'Workspace Split') && !str_contains($view, 'Assigned Access'), 'Dashboard removes access-count presentation');
examinationDashboardAssert(!str_contains($view, 'exam-access-badge'), 'Dashboard does not display permission badges');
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

