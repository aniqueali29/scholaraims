<?php
require_once __DIR__ . '/../includes/BackupService.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/RoleService.php';
require_once __DIR__ . '/../includes/DashboardService.php';
require_once __DIR__ . '/../includes/GlobalSearchService.php';

function switchSidebar(): string {
    global $institution, $conn;
    ob_start();
    require __DIR__ . '/../student_management/views/layout/sidebar.php';
    return ob_get_clean();
}

function switchAssert(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}

if (session_status() === PHP_SESSION_NONE) session_start();
$pages = [
    'students' => 'students.php?context=academic alumni.php dashboard_home.php?view=admissions students.php?context=admission admission_form_vouchers.php admission_collect_fees.php student_locations.php admission_reports.php student_credential_settings.php promotion_management.php',
    'attendance' => 'attendance.php attendance_records.php global_attendance.php global_attendance_records.php student_exit_authorizations.php',
    'performance' => 'performance.php',
    'academics' => 'grading_setup.php homework.php online_classes.php quizzes.php',
    'registration' => 'student_admissions.php registration_builder.php',
    'id_cards' => 'id_card_builder.php',
    'qr_generator' => 'qr_generator.php',
    'core_setup' => 'departments.php manage_classes.php subjects.php timetables.php roll_number_settings.php',
    'finance' => 'dashboard_home.php?view=finance fees.php expense_management.php fee_invoices.php student_fee_structure.php emergency_receipts.php bank_reconciliation.php payroll.php daybook.php finance_settings finance_help.php',
    'exam_results' => 'examination_dashboard.php students.php?context=examination sbte_registration_reports.php admit_card_builder.php academic_policies.php',
    'library' => 'dashboard_home.php?view=library library_books.php library_transactions.php library_audit.php staff_library.php',
    'announcements' => 'announcements.php sms_report.php email_center.php sms_debug.php',
];
foreach (explode(' ', 'student-fee-position technology-summary payments daily-cash challan-register defaulters fee-heads concessions installment-balances student-ledger admit-card-clearance') as $report) {
    $pages['finance'] .= " fee_reports.php?report=$report";
}
$catalog = ModuleService::getModuleCatalog();
$parents = ModuleService::getParentModuleMap();
switchAssert(!array_diff_key($catalog, $pages), 'Uncovered module');
foreach (['super_admin', 'staff'] as $role) {
    $_SESSION = ['role' => $role, 'permissions' => ['all']];
    foreach (array_diff(array_keys($catalog), ['students']) as $off) {
        $institution = ['enabled_modules' => implode(',', array_diff(array_keys($catalog), [$off]))];
        $html = switchSidebar();
        foreach ($pages as $key => $routes) {
            foreach (explode(' ', $routes) as $route) {
                switchAssert(str_contains($html, 'data-module="' . $route . '"') === ($key !== $off), "$role $off off: $route");
            }
        }
        $caps = DashboardService::resolveDashboardCapabilities($_SESSION, $institution);
        foreach (['finance', 'library'] as $view) {
            switchAssert(isset($caps['allowed_views'][$view]) === ($off !== $view), "$off off: $view view");
        }
        switchAssert(isset($caps['dashboard_links']['examinations']) === ($off !== 'exam_results'), 'Exam link mismatch');
        foreach (['finance'=>'finance','attendance'=>'attendance','performance'=>'performance','library'=>'library','sms'=>'announcements','admissions'=>'registration','homework'=>'academics','quizzes'=>'academics','online_classes'=>'academics'] as $flag => $key) {
            switchAssert($caps['can_' . $flag] === ($key !== $off), "$off off: dashboard $flag");
        }
        foreach (ModuleService::getStudentPortalModuleDependencies() as $page => $grant) {
            switchAssert(isStudentPortalModuleEnabled($page, $institution) === (($parents[$grant] ?? $grant) !== $off), "$off off: student $page");
        }
        foreach ($parents as $grant => $key) {
            if ($key === $off) switchAssert(!checkPermission($grant), "$off off: $grant");
        }
    }
}
$institution = ['enabled_modules' => implode(',', array_keys($catalog))];
$_SESSION = ['role'=>'staff', 'permissions'=>['subjects','announcements','fee_invoice_view']];
$html = switchSidebar();
$urls = array_column(GlobalSearchService::searchModules('', $institution), 'url');
foreach (['subjects.php'=>true,'announcements.php'=>true,'fee_invoices.php'=>true,'departments.php'=>false,'timetables.php'=>false] as $route => $expected) {
    switchAssert(in_array($route, $urls, true) === $expected, "Search: $route");
    switchAssert(str_contains($html, 'data-module="' . $route . '"') === $expected, "Sidebar: $route");
}
echo "Module switches passed.\n";
