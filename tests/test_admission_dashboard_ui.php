<?php
$passed = 0;
$failed = 0;

function admissionDashboardAssert(bool $condition, string $message): void {
    global $passed, $failed;
    $condition ? $passed++ : $failed++;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
}

$service = file_get_contents(__DIR__ . '/../includes/AdmissionWorkflowReportService.php');
$dashboardService = file_get_contents(__DIR__ . '/../includes/DashboardService.php');
$layout = file_get_contents(__DIR__ . '/../student_management/views/dashboard/dashboards/admissions.php');
$kpis = file_get_contents(__DIR__ . '/../student_management/views/dashboard/admissions_kpi_cards.php');
$queue = file_get_contents(__DIR__ . '/../student_management/views/dashboard/admissions_review_queue.php');
$capacity = file_get_contents(__DIR__ . '/../student_management/views/dashboard/admissions_program_breakdown.php');
$health = file_get_contents(__DIR__ . '/../student_management/views/dashboard/admissions_admit_card_summary.php');
$actions = file_get_contents(__DIR__ . '/../student_management/views/dashboard/admissions_quick_actions.php');
$css = file_get_contents(__DIR__ . '/../student_management/assets/css/dashboard_home.css');
$sidebar = file_get_contents(__DIR__ . '/../student_management/views/layout/sidebar.php');
$navigation = file_get_contents(__DIR__ . '/../student_management/assets/js/app_navigation.js');

admissionDashboardAssert(str_contains($dashboardService, 'AdmissionWorkflowReportService') && str_contains($dashboardService, 'buildDashboardSnapshot'), 'Dashboard delegates admission rules to the workflow service');
admissionDashboardAssert(str_contains($service, "'action_queue'") && str_contains($service, "'program_capacity'") && str_contains($service, "'online_applications'"), 'Snapshot exposes workflow, capacity, and separate online-channel data');
admissionDashboardAssert(str_contains($kpis, 'Confirmed Admissions') && str_contains($kpis, 'Awaiting Initial Fees') && str_contains($kpis, 'Details Missing') && str_contains($kpis, 'Ready to Confirm'), 'Operational KPI row names the four canonical stages');
admissionDashboardAssert(str_contains($kpis, 'Active Seat Holds') && str_contains($kpis, 'Expiring in 24 Hours'), 'Seat hold health is visible in the KPI row');
admissionDashboardAssert(str_contains($queue, 'Priority Action Queue') && str_contains($queue, 'search_roll'), 'Action queue links to the exact operational admission record');
admissionDashboardAssert(str_contains($capacity, 'Confirmed') && str_contains($capacity, 'Provisional') && str_contains($capacity, 'Online held'), 'Capacity presentation separates occupancy sources');
admissionDashboardAssert(str_contains($health, 'Separate from institutional admissions'), 'Online applications are explicitly separated from institutional admissions');
admissionDashboardAssert(str_contains($actions, 'admission_form_vouchers.php') && str_contains($actions, 'admission_collect_fees.php') && str_contains($actions, 'admission_reports.php'), 'Quick actions use real operational modules');
admissionDashboardAssert(str_contains($sidebar, 'dashboard_home.php?view=admissions') && str_contains($sidebar, 'Admissions Dashboard'), 'Sidebar provides a permission-aware Admissions Dashboard destination');
admissionDashboardAssert(str_contains($navigation, "fileBaseName === 'dashboard_home'") && str_contains($navigation, "'dashboard_home.php?view=' + requestedView"), 'Sidebar active state follows the selected dashboard view');
admissionDashboardAssert(str_contains($layout, 'admission_snapshot_error'), 'Dashboard fails visibly when its snapshot cannot be produced');
admissionDashboardAssert(str_contains($css, '.admission-kpi-grid') && str_contains($css, '@media (max-width: 479.98px)'), 'Admissions dashboard has desktop and mobile layouts');
admissionDashboardAssert(!preg_match('/https?:\/\//i', $css), 'Dashboard styling adds no external dependency');
admissionDashboardAssert(!preg_match('/\b(?:alert|confirm|prompt)\s*\(/', $layout . $kpis . $queue . $capacity . $health . $actions), 'Dashboard uses no native browser dialogs');

echo "\nAdmission dashboard UI checks: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
