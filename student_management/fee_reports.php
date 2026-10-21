<?php
/**
 * ScholarAIMS - Fee Reports Controller
 * Refactored Orchestrator Controller (Step 80)
 */

ob_start();

require_once('../includes/session_config.php');
require_once('../includes/security_headers.php');
include('../connection/db_config.php');
require_once('../includes/security.php');

requireLogin($_SERVER['REQUEST_URI'] ?? null);

require_once('../includes/app_context.php');
require_once('../includes/database_rate_limiter.php');
require_once('../includes/FeeService.php');
require_once('../includes/ExamPolicyService.php');
require_once('../includes/FinanceOverviewService.php');
require_once('../includes/FeeReportService.php');
require_once('../includes/StudentFeePositionXlsxExportService.php');
require_once('../includes/FinanceFollowUpService.php');
require_once('../includes/AuditEventService.php');

$securityHelper = new SecurityHelper($conn);
$institution     = requireInstitutionApproval($conn);
$institution_id  = $institution['id'];
$raw_session_id  = $institution['active_session_id'] ?? null;

// Retrieve all academic sessions for the institution
$academic_sessions = FeeReportService::getAcademicSessions($conn, $institution_id);

// Resolve explicit report session selection with fallback to sidebar active session
$requested_session = $_GET['session_id'] ?? $_POST['session_id'] ?? null;
if ($requested_session !== null && trim((string)$requested_session) !== '') {
    $req_val = trim((string)$requested_session);
    if ($req_val === 'all' || $req_val === '-1') {
        $active_session_id = null;
        $active_session_name = 'All Sessions';
        $selected_session_val = 'all';
    } else {
        $req_id = (int)$req_val;
        $found_session = null;
        foreach ($academic_sessions as $as) {
            if ($as['id'] === $req_id) {
                $found_session = $as;
                break;
            }
        }
        if ($found_session) {
            $active_session_id = $found_session['id'];
            $active_session_name = $found_session['name'];
            $selected_session_val = (string)$active_session_id;
        } else {
            $active_session_id = ($raw_session_id !== null && (int)$raw_session_id > 0) ? (int)$raw_session_id : null;
            $fallback_session = null;
            if ($active_session_id !== null) {
                foreach ($academic_sessions as $as) {
                    if ($as['id'] === $active_session_id) {
                        $fallback_session = $as;
                        break;
                    }
                }
            }
            $active_session_name = $fallback_session ? $fallback_session['name'] : ($institution['active_session_name'] ?? $institution['active_session'] ?? ($active_session_id ? ('Session #' . $active_session_id) : 'All Sessions'));
            $selected_session_val = $active_session_id !== null ? (string)$active_session_id : 'all';
        }
    }
} else {
    $active_session_id = ($raw_session_id !== null && (int)$raw_session_id > 0) ? (int)$raw_session_id : null;
    $found_session = null;
    if ($active_session_id !== null) {
        foreach ($academic_sessions as $as) {
            if ($as['id'] === $active_session_id) {
                $found_session = $as;
                break;
            }
        }
    }
    if ($found_session) {
        $active_session_name = $found_session['name'];
    } else {
        $active_session_name = $institution['active_session_name'] ?? $institution['active_session'] ?? ($active_session_id ? ('Session #' . $active_session_id) : 'All Sessions');
    }
    $selected_session_val = $active_session_id !== null ? (string)$active_session_id : 'all';
}

// Synchronize institution session properties so all view partials & context badges reflect selected session
$institution['active_session_id'] = $active_session_id;
$institution['active_session_name'] = $active_session_name;
$institution['active_session'] = $active_session_name;
$institution['session_name'] = $active_session_name;

// Resolve the requested report before loading optional filter dictionaries. The
// Student Fee Position landing shell does not need those queries until its
// deferred content request arrives.
$catalog = FeeReportService::getReportCatalog();
$requested_report = $_GET['report'] ?? null;
$requested_tab = $_GET['tab'] ?? null;
$active_report = FeeReportService::resolveReportSlug($requested_report, $requested_tab) ?? 'student-fee-position';
$report_meta = $catalog[$active_report] ?? null;
$student_position_content_request = $active_report === 'student-fee-position'
    && (string)($_GET['student_position_content'] ?? '') === '1';
$student_position_deferred = $active_report === 'student-fee-position' && !$student_position_content_request;

// Centralized academic class / year options from configured setup with fallback
$class_year_options = $student_position_deferred
    ? []
    : FeeReportService::getClassYearOptions($conn, (int)$institution_id, $active_session_id ? (int)$active_session_id : null);

$can_manage_finance = checkPermission('fee_reports') || checkPermission('finance') || checkPermission('fee_invoices');
if (!$can_manage_finance) {
    if (isset($_GET['ajax']) || isset($_POST['ajax'])) {
        header('Content-Type: application/json');
        die(json_encode(['status' => 'error', 'message' => 'Access Denied.']));
    }
    http_response_code(403);
    die("Access Denied.");
}

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

// Timezone
$inst_tz = new DateTimeZone($institution['timezone'] ?? 'Asia/Karachi');
$filter_preset = $_GET['filter'] ?? ((!empty($_GET['start_date']) && !empty($_GET['end_date'])) ? 'custom' : 'this_month');
$custom_start  = $_GET['start_date'] ?? '';
$custom_end    = $_GET['end_date']   ?? '';
$action        = trim((string)($_POST['action'] ?? $_GET['action'] ?? ''));

// Available technologies for report filter shells
$available_technologies = $student_position_deferred
    ? []
    : FeeReportService::getAvailableTechnologies($conn, $institution_id);
$student_position_filter_options = [];
$student_position_export_columns = StudentFeePositionXlsxExportService::positionColumnGroups();
$student_position_export_default_columns = StudentFeePositionXlsxExportService::defaultPositionColumns();

$daily_filters = [
    'date'           => $_GET['daily_date'] ?? '',
    'start_date'     => $_GET['daily_start_date'] ?? '',
    'end_date'       => $_GET['daily_end_date'] ?? '',
    'payment_method' => $_GET['payment_method'] ?? '',
    'cashier_id'     => isset($_GET['cashier_id']) && $_GET['cashier_id'] !== '' ? (int)$_GET['cashier_id'] : null,
    'technology_id'  => isset($_GET['daily_technology_id']) ? (int)$_GET['daily_technology_id'] : 0,
    'shift'          => $_GET['daily_shift'] ?? 'all',
    'academic_year'  => $_GET['daily_academic_year'] ?? 'all',
    'search'         => trim($_GET['search'] ?? ''),
    'session_id'     => $selected_session_val,
];
$challan_filters = [
    'start_date'    => $_GET['challan_start_date'] ?? '',
    'end_date'      => $_GET['challan_end_date'] ?? '',
    'status'        => $_GET['challan_status'] ?? 'all',
    'technology_id' => isset($_GET['challan_technology_id']) ? (int)$_GET['challan_technology_id'] : 0,
    'shift'         => $_GET['challan_shift'] ?? 'all',
    'academic_year' => $_GET['challan_academic_year'] ?? 'all',
    'search'        => trim($_GET['challan_search'] ?? ''),
    'session_id'    => $selected_session_val,
];
$installment_filters = [
    'academic_year' => $_GET['installment_academic_year'] ?? 'all',
    'installment_no' => $_GET['installment_no'] ?? 'all',
    'balance_status' => $_GET['installment_balance_status'] ?? 'all',
    'technology_id' => isset($_GET['installment_technology_id']) ? (int)$_GET['installment_technology_id'] : 0,
    'shift' => $_GET['installment_shift'] ?? 'all',
    'search' => trim($_GET['installment_search'] ?? ''),
    'session_id' => $selected_session_val,
];
$clearance_filters = [
    'policy_id' => isset($_GET['clearance_policy_id']) ? (int)$_GET['clearance_policy_id'] : 0,
    'rule_group' => $_GET['clearance_rule_group'] ?? 'all',
    'clearance_status' => $_GET['clearance_status'] ?? 'all',
    'technology_id' => isset($_GET['clearance_technology_id']) ? (int)$_GET['clearance_technology_id'] : 0,
    'class_name' => trim($_GET['clearance_class_name'] ?? ''),
    'shift' => $_GET['clearance_shift'] ?? 'all',
    'academic_year' => $_GET['clearance_academic_year'] ?? 'all',
    'search' => trim($_GET['clearance_search'] ?? ''),
    'session_id' => $selected_session_val,
];
$other_fee_filters = [
    'start_date' => $_GET['other_fee_start_date'] ?? '',
    'end_date' => $_GET['other_fee_end_date'] ?? '',
    'category' => $_GET['other_fee_category'] ?? 'all',
    'balance_status' => $_GET['other_fee_balance_status'] ?? 'all',
    'technology_id' => isset($_GET['other_fee_technology_id']) ? (int)$_GET['other_fee_technology_id'] : 0,
    'shift' => $_GET['other_fee_shift'] ?? 'all',
    'academic_year' => $_GET['other_fee_academic_year'] ?? 'all',
    'search' => trim($_GET['other_fee_search'] ?? ''),
    'session_id' => $selected_session_val,
];
$concession_filters = [
    'concession_category' => $_GET['concession_category'] ?? 'all',
    'technology_id'       => isset($_GET['concession_technology_id']) ? (int)$_GET['concession_technology_id'] : 0,
    'shift'               => $_GET['concession_shift'] ?? 'all',
    'academic_year'       => $_GET['concession_academic_year'] ?? 'all',
    'status'              => $_GET['concession_status'] ?? 'all',
    'search'              => trim($_GET['concession_search'] ?? ''),
    'session_id'          => $selected_session_val,
];
$student_position_filters = [
    'date_basis'    => $_GET['position_date_basis'] ?? 'issue',
    'start_date'    => $_GET['position_start_date'] ?? '',
    'end_date'      => $_GET['position_end_date'] ?? '',
    'status'        => $_GET['position_status'] ?? 'all',
    'technology_id' => isset($_GET['position_technology_id']) ? (int)$_GET['position_technology_id'] : 0,
    'shift'         => $_GET['position_shift'] ?? 'all',
    'academic_year' => $_GET['position_academic_year'] ?? 'all',
    'search'        => trim($_GET['position_search'] ?? ''),
    'session_id'    => $selected_session_val,
];

$overviewService = new FinanceOverviewService($conn, (int)$institution_id, $active_session_id ? (int)$active_session_id : null, $inst_tz);

$auditFeeExport = function(string $actionCode, string $summary, array $metadata = []) use ($conn, $institution_id) {
    $auditService = new AuditEventService($conn);
    $auditService->record([
        'institution_id' => (int)$institution_id,
        'actor_user_id' => isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
        'actor_email' => (string)($_SESSION['email'] ?? ''),
        'action_code' => $actionCode,
        'module' => 'finance',
        'target_type' => 'report',
        'target_label' => $summary,
        'outcome' => 'success',
        'severity' => 'notice',
        'retention_class' => 'critical',
        'summary' => $summary,
        'metadata' => $metadata,
    ]);
};

$jsonResponse = static function(array $payload, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
};

if ($action === 'get_finance_follow_up') {
    try {
        $service = new FinanceFollowUpService($conn, (int)$institution_id);
        $studentId = (int)($_GET['student_id'] ?? 0);
        $sessionId = isset($_GET['session_id']) && (int)$_GET['session_id'] > 0 ? (int)$_GET['session_id'] : null;
        $jsonResponse(['status' => 'success', 'data' => $service->getStudentCaseFile($studentId, $sessionId)]);
    } catch (InvalidArgumentException $e) {
        $jsonResponse(['status' => 'error', 'message' => $e->getMessage()], 422);
    } catch (Throwable $e) {
        error_log('Finance follow-up load failed: ' . $e->getMessage());
        $jsonResponse(['status' => 'error', 'message' => 'Unable to load the finance follow-up history.'], 500);
    }
}

if ($action === 'save_finance_follow_up') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCSRFToken()) {
        $jsonResponse(['status' => 'error', 'message' => 'Your session token expired. Refresh and try again.'], 403);
    }
    try {
        $service = new FinanceFollowUpService($conn, (int)$institution_id);
        $saved = $service->save($_POST, (int)($_SESSION['user_id'] ?? 0));
        $audit = new AuditEventService($conn);
        $audit->record([
            'institution_id' => (int)$institution_id,
            'actor_user_id' => isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
            'actor_email' => (string)($_SESSION['email'] ?? ''),
            'action_code' => 'FINANCE_FOLLOW_UP_SAVED',
            'module' => 'finance',
            'target_type' => 'finance_follow_up_case',
            'target_id' => (int)$saved['id'],
            'target_label' => 'Student finance follow-up',
            'outcome' => 'success',
            'severity' => 'notice',
            'retention_class' => 'critical',
            'summary' => 'Created or updated a student finance follow-up case.',
            'metadata' => ['student_id' => (int)($_POST['student_id'] ?? 0), 'status' => $saved['status']],
        ]);
        $jsonResponse(['status' => 'success', 'message' => 'Finance follow-up saved.', 'data' => $saved]);
    } catch (InvalidArgumentException $e) {
        $jsonResponse(['status' => 'error', 'message' => $e->getMessage()], 422);
    } catch (Throwable $e) {
        error_log('Finance follow-up save failed: ' . $e->getMessage());
        $jsonResponse(['status' => 'error', 'message' => 'Unable to save the finance follow-up.'], 500);
    }
}

// Handle direct CSV export for Executive Finance Rollup
if (in_array($action, ['export_rollup_csv', 'export_finance_rollup'], true)) {
    $auditFeeExport('FINANCE_ROLLUP_EXPORTED', 'Exported executive finance rollup CSV', ['preset' => $filter_preset]);
    $overviewService->exportFinanceOverviewCsv([
        'filter'     => $filter_preset,
        'start_date' => $custom_start,
        'end_date'   => $custom_end,
        'session_id' => $active_session_id,
    ], $institution['institution_name'] ?? '');
    exit;
}

// Handle direct CSV export for Daily Cash Collection Register
if ($action === 'export_daily_cash_csv') {
    $auditFeeExport('DAILY_CASH_REGISTER_EXPORTED', 'Exported daily cash collection register CSV', ['filters' => $daily_filters]);
    FeeService::exportDailyCashCollectionCsv($conn, (int)$institution_id, $active_session_id ? (int)$active_session_id : null, $daily_filters, $institution['timezone'] ?? 'Asia/Karachi', $institution['institution_name'] ?? '');
    exit;
}

if ($action === 'export_challan_register_csv') {
    $auditFeeExport('CHALLAN_REGISTER_EXPORTED', 'Exported fee challan register CSV', ['filters' => $challan_filters]);
    FeeService::exportChallanRegisterCsv(
        $conn,
        (int)$institution_id,
        $active_session_id ? (int)$active_session_id : null,
        $challan_filters,
        $institution['timezone'] ?? 'Asia/Karachi'
    );
    exit;
}

if ($action === 'export_student_installment_balances_csv') {
    $auditFeeExport('INSTALLMENT_BALANCE_REPORT_EXPORTED', 'Exported student installment balances report CSV', ['filters' => $installment_filters]);
    FeeService::exportStudentInstallmentBalanceCsv(
        $conn,
        (int)$institution_id,
        $active_session_id ? (int)$active_session_id : null,
        $installment_filters,
        $institution['timezone'] ?? 'Asia/Karachi'
    );
    exit;
}

if ($action === 'export_admit_card_clearance_csv') {
    $auditFeeExport('ADMIT_CARD_CLEARANCE_EXPORTED', 'Exported admit card clearance report CSV', ['filters' => $clearance_filters]);
    $examPolicyService = new ExamPolicyService($conn, (int)$institution_id);
    $examPolicyService->exportAdmitCardClearanceCsv(
        $active_session_id ? (int)$active_session_id : null,
        $clearance_filters
    );
    exit;
}

if ($action === 'export_other_fee_csv') {
    $auditFeeExport('OTHER_FEE_REGISTER_EXPORTED', 'Exported other fee register CSV', ['filters' => $other_fee_filters]);
    FeeService::exportOtherFeeCsv(
        $conn,
        (int)$institution_id,
        $active_session_id ? (int)$active_session_id : null,
        $other_fee_filters,
        $institution['timezone'] ?? 'Asia/Karachi'
    );
    exit;
}

if ($action === 'export_concession_csv') {
    $auditFeeExport('FEE_CONCESSION_REPORT_EXPORTED', 'Exported fee concession / freeship register CSV', ['filters' => $concession_filters]);
    FeeService::exportConcessionCsv(
        $conn,
        (int)$institution_id,
        $active_session_id ? (int)$active_session_id : null,
        $concession_filters,
        $institution['timezone'] ?? 'Asia/Karachi',
        $institution['institution_name'] ?? 'Institution'
    );
    exit;
}

if ($action === 'export_student_fee_position_csv') {
    $auditFeeExport('STUDENT_FEE_POSITION_EXPORTED', 'Exported student fee position CSV', ['filters' => $student_position_filters]);
    FeeReportService::exportStudentFeePositionCsv(
        $conn,
        (int)$institution_id,
        $active_session_id ? (int)$active_session_id : null,
        $student_position_filters,
        $institution['institution_name'] ?? 'Institution'
    );
    exit;
}

if ($action === 'export_student_fee_position_xlsx') {
    $selectedExportColumns = array_values(array_filter(
        is_array($_GET['export_columns'] ?? null) ? $_GET['export_columns'] : [],
        static fn(mixed $column): bool => is_string($column)
    ));
    $auditFeeExport('STUDENT_FEE_POSITION_EXPORTED', 'Exported student fee position Excel workbook', [
        'format' => 'xlsx', 'filters' => $student_position_filters, 'columns' => $selectedExportColumns,
    ]);
    $report = FeeReportService::getStudentFeePositionReport(
        $conn,
        (int)$institution_id,
        $active_session_id ? (int)$active_session_id : null,
        $student_position_filters
    );
    StudentFeePositionXlsxExportService::download(
        $report,
        $institution['institution_name'] ?? 'Institution',
        $active_session_name,
        $selectedExportColumns
    );
}

if ($action === 'export_technology_collection_summary_csv') {
    $auditFeeExport('TECHNOLOGY_COLLECTION_SUMMARY_EXPORTED', 'Exported technology collection summary CSV', ['filters' => $student_position_filters]);
    FeeReportService::exportTechnologyCollectionSummaryCsv(
        $conn,
        (int)$institution_id,
        $active_session_id ? (int)$active_session_id : null,
        $student_position_filters,
        $institution['institution_name'] ?? 'Institution'
    );
    exit;
}

if ($student_position_content_request) {
    // Preserve the form token, then release the session before any report queries.
    // This prevents a long report request from blocking navigation in another request.
    $finance_follow_up_csrf = generateCSRFToken();
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
}
if ($student_position_content_request || $active_report === 'technology-summary') {
    $student_position_filter_options = FeeReportService::getStudentFeePositionFilterOptions(
        $conn,
        (int)$institution_id,
        $active_session_id ? (int)$active_session_id : null
    );
}

// Map canonical slug to active_tab for partial and test compatibility
$slug_to_tab = [
    'daily-cash'           => 'daily_cash',
    'payments'             => 'collections',
    'student-fee-position' => 'student_fee_position',
    'technology-summary'   => 'technology_summary',
    'challan-register'     => 'challans',
    'defaulters'           => 'defaulters',
    'installment-balances' => 'installments',
    'fee-heads'            => 'fee-heads',
    'concessions'          => 'concessions',
    'student-ledger'       => 'ledger',
    'admit-card-clearance' => 'clearance',
];
$active_tab = $slug_to_tab[$active_report] ?? $active_report;

// Initialize safe default variables
$payments = [];
$defaulters = [];
$payment_methods = [];
$invoice_titles = [];
$fee_heads_summary = [];
$ledger_analytics = [];
$daily_cash_report = null;
$challan_register = null;
$installment_balance_report = null;
$admit_card_clearance_report = null;
$other_fee_report = null;
$concession_report = null;
$student_fee_position_report = null;
$finance_follow_up_users = [];
$finance_follow_up_issue_types = FinanceFollowUpService::issueTypes();
$finance_follow_up_statuses = FinanceFollowUpService::statuses();
$technology_collection_summary = null;
$summary = [
    'total_billed'      => 0.0,
    'total_collected'   => 0.0,
    'total_discount'    => 0.0,
    'total_pending'     => 0.0,
    'total_outstanding' => 0.0,
    'collection_rate'   => 0.0,
];
$total_billed = 0.0;
$total_collected = 0.0;
$total_discount = 0.0;
$total_pending = 0.0;
$total_outstanding = 0.0;
$collection_rate = 0.0;

// Resolve institution-specific board label for customer-facing fee classifications
$board_label = ExamPolicyService::resolveBoardLabel($conn, (int)$institution_id);

// Strictly conditional data retrieval: only execute queries required by the active report
if ($active_report === 'student-ledger') {
    $ledger_data = FeeReportService::getLedgerAnalyticsReport(
        $conn,
        (int)$institution_id,
        $active_session_id ? (int)$active_session_id : null,
        $filter_preset,
        $custom_start,
        $custom_end
    );
    extract($ledger_data);
} elseif (in_array($active_report, ['payments', 'defaulters', 'fee-heads'], true)) {
    $report = FeeService::getPaymentReport(
        $conn,
        $institution_id,
        $active_session_id,
        $filter_preset,
        $custom_start,
        $custom_end,
        $inst_tz,
        $board_label,
        false
    );
    extract($report);

    // Granular filters & instant search for Payment Register
    if ($active_report === 'payments') {
        $payments_method = $_GET['payment_method'] ?? 'all';
        $payments_tech_id = isset($_GET['payments_technology_id']) ? (int)$_GET['payments_technology_id'] : 0;
        $payments_search = trim((string)($_GET['payments_search'] ?? $_GET['search'] ?? ''));

        if (!empty($payments)) {
            $filteredPayments = [];
            foreach ($payments as $p) {
                if ($payments_method !== 'all' && !empty($payments_method)) {
                    $pMethod = strtolower((string)($p['payment_method'] ?? ''));
                    if ($pMethod !== strtolower($payments_method)) {
                        continue;
                    }
                }
                if ($payments_tech_id > 0) {
                    if (isset($p['technology_id']) && (int)$p['technology_id'] !== $payments_tech_id) {
                        continue;
                    }
                }
                if ($payments_search !== '') {
                    $haystack = strtolower(implode(' ', [
                        $p['student_name'] ?? '',
                        $p['roll_no'] ?? '',
                        $p['receipt_id'] ?? '',
                        $p['challan_no'] ?? '',
                        $p['consumer_number'] ?? '',
                        $p['invoice_title'] ?? '',
                        $p['class_name'] ?? '',
                        $p['payment_method'] ?? '',
                        $p['payment_source'] ?? '',
                        $p['payment_notes'] ?? '',
                    ]));
                    if (!str_contains($haystack, strtolower($payments_search))) {
                        continue;
                    }
                }
                $filteredPayments[] = $p;
            }
            $payments = $filteredPayments;
            $total_collected = array_sum(array_column($payments, 'amount'));
        }
    }

    // Granular filters & instant search for Defaulters Report
    if ($active_report === 'defaulters') {
        $defaulter_tech_id = isset($_GET['defaulter_technology_id']) ? (int)$_GET['defaulter_technology_id'] : 0;
        $defaulter_year = $_GET['defaulter_academic_year'] ?? 'all';
        $overdue_status = $_GET['overdue_status'] ?? 'all';
        $defaulter_search = trim((string)($_GET['defaulter_search'] ?? $_GET['search'] ?? ''));

        if (!empty($defaulters)) {
            $filteredDefaulters = [];
            foreach ($defaulters as $d) {
                if ($overdue_status === 'overdue_only' && (int)($d['days_overdue'] ?? 0) <= 0) {
                    continue;
                }
                if ($overdue_status === 'current' && (int)($d['days_overdue'] ?? 0) > 0) {
                    continue;
                }
                if ($defaulter_tech_id > 0 && isset($d['technology_id']) && (int)$d['technology_id'] !== $defaulter_tech_id) {
                    continue;
                }
                if ($defaulter_year !== 'all' && !empty($defaulter_year)) {
                    $className = (string)($d['class_name'] ?? '');
                    if (!str_contains(strtolower($className), strtolower($defaulter_year))) {
                        continue;
                    }
                }
                if ($defaulter_search !== '') {
                    $haystack = strtolower(implode(' ', [
                        $d['student_name'] ?? '',
                        $d['roll_no'] ?? '',
                        $d['student_id'] ?? '',
                        $d['challan_no'] ?? '',
                        $d['consumer_number'] ?? '',
                        $d['invoice_id'] ?? '',
                        $d['invoice_title'] ?? '',
                        $d['class_name'] ?? '',
                    ]));
                    if (!str_contains($haystack, strtolower($defaulter_search))) {
                        continue;
                    }
                }
                $filteredDefaulters[] = $d;
            }
            $defaulters = $filteredDefaulters;
        }
    }

    // Granular filters & instant search for Fee Heads Summary
    if ($active_report === 'fee-heads') {
        $category_filter = $_GET['category'] ?? $_GET['fee_heads_category'] ?? 'all';
        $fee_search = trim((string)($_GET['fee_heads_search'] ?? $_GET['search'] ?? ''));

        if (!empty($invoice_titles)) {
            $filteredTitles = [];
            foreach ($invoice_titles as $t) {
                if ($category_filter !== 'all' && !empty($category_filter)) {
                    if (($t['category'] ?? '') !== $category_filter) {
                        continue;
                    }
                }
                if ($fee_search !== '') {
                    $haystack = strtolower(implode(' ', [
                        $t['title'] ?? '',
                        $t['category'] ?? '',
                        $t['category_label'] ?? '',
                    ]));
                    if (!str_contains($haystack, strtolower($fee_search))) {
                        continue;
                    }
                }
                $filteredTitles[] = $t;
            }
            $invoice_titles = $filteredTitles;
        }

        // Fee Analysis includes the former standalone Other Fee Register as its
        // itemized auxiliary/board-charge drill-down.
        $other_fee_report = FeeService::getOtherFeeReport(
            $conn,
            (int)$institution_id,
            $active_session_id ? (int)$active_session_id : null,
            $other_fee_filters,
            $institution['timezone'] ?? 'Asia/Karachi'
        );
    }
} elseif ($active_report === 'daily-cash') {
    $daily_cash_report = FeeService::getDailyCashCollectionReport($conn, (int)$institution_id, $active_session_id ? (int)$active_session_id : null, $daily_filters, $institution['timezone'] ?? 'Asia/Karachi');
} elseif ($active_report === 'challan-register') {
    $challan_register = FeeService::getChallanRegisterReport(
        $conn,
        (int)$institution_id,
        $active_session_id ? (int)$active_session_id : null,
        $challan_filters,
        $institution['timezone'] ?? 'Asia/Karachi'
    );
} elseif ($active_report === 'installment-balances') {
    $installment_balance_report = FeeService::getStudentInstallmentBalanceReport(
        $conn,
        (int)$institution_id,
        $active_session_id ? (int)$active_session_id : null,
        $installment_filters,
        $institution['timezone'] ?? 'Asia/Karachi'
    );
} elseif ($active_report === 'admit-card-clearance') {
    $examPolicyService = new ExamPolicyService($conn, (int)$institution_id);
    $admit_card_clearance_report = $examPolicyService->getAdmitCardClearanceReport(
        $active_session_id ? (int)$active_session_id : null,
        $clearance_filters
    );
} elseif ($active_report === 'concessions') {
    $concession_report = FeeService::getConcessionReport(
        $conn,
        (int)$institution_id,
        $active_session_id ? (int)$active_session_id : null,
        $concession_filters,
        $institution['timezone'] ?? 'Asia/Karachi'
    );
} elseif ($active_report === 'student-fee-position') {
    if ($student_position_content_request) {
        $student_fee_position_report = FeeReportService::getStudentFeePositionReport(
            $conn,
            (int)$institution_id,
            $active_session_id ? (int)$active_session_id : null,
            $student_position_filters
        );
        $positionPageSize = 50;
        $positionTotalRows = count($student_fee_position_report['rows']);
        $positionTotalPages = max(1, (int)ceil($positionTotalRows / $positionPageSize));
        $positionPage = min($positionTotalPages, max(1, (int)($_GET['position_page'] ?? 1)));
        $student_fee_position_report['rows'] = array_slice(
            $student_fee_position_report['rows'],
            ($positionPage - 1) * $positionPageSize,
            $positionPageSize
        );
        $student_fee_position_pagination = [
            'page' => $positionPage,
            'pages' => $positionTotalPages,
            'total' => $positionTotalRows,
            'page_size' => $positionPageSize,
        ];
        $followUpService = new FinanceFollowUpService($conn, (int)$institution_id);
        $finance_follow_up_users = $followUpService->getAssignableUsers();
        $followUpMap = $followUpService->getActiveSummaries(
            array_column($student_fee_position_report['rows'], 'student_id'),
            $active_session_id ? (int)$active_session_id : null
        );
        foreach ($student_fee_position_report['rows'] as &$positionRow) {
            $positionRow['follow_up_case'] = $followUpMap[(int)$positionRow['student_id']] ?? null;
        }
        unset($positionRow);
    }
} elseif ($active_report === 'technology-summary') {
    $technology_collection_summary = FeeReportService::getTechnologyCollectionSummary(
        $conn,
        (int)$institution_id,
        $active_session_id ? (int)$active_session_id : null,
        $student_position_filters
    );
}

if ($student_position_content_request) {
    require __DIR__ . '/views/fee_reports/student_fee_position_tab.php';
    exit;
}

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/fees/fee_reports_layout.php');
