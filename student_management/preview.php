<?php
/**
 * ScholarAIMS - Unified Document & Data Preview Orchestrator Controller
 * Supports interactive preview of PDF sheets and CSV data tables before printing or downloading.
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/SessionService.php');
require_once('../includes/PreviewService.php');
require_once('../includes/AuditEventService.php');

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

// 1. Require Authenticated Login
requireLogin($_SERVER['REQUEST_URI'] ?? null, $isAjax);

// 2. Require Active & Approved Institution
$institution = requireInstitutionApproval($conn, 'institution_register.php');
if (!$institution) {
    exit;
}
$institution_id = (int)$institution['id'];
$institution_name = $institution['institution_name'] ?? 'ScholarAIMS';
$raw_session_id = $institution['active_session_id'] ?? null;
$active_session_id = ($raw_session_id !== null && (int)$raw_session_id > 0) ? (int)$raw_session_id : null;
$reqSess = $_POST['session_id'] ?? $_GET['session_id'] ?? null;
if ($reqSess !== null) {
    $reqSessStr = trim((string)$reqSess);
    if ($reqSessStr === 'all' || $reqSessStr === '-1') {
        $active_session_id = null;
    } elseif ((int)$reqSessStr > 0) {
        $candidate_sess_id = (int)$reqSessStr;
        if (SessionService::isValidSession($conn, $institution_id, $candidate_sess_id)) {
            $active_session_id = $candidate_sess_id;
        }
    }
}
$inst_tz = new DateTimeZone($institution['timezone'] ?? 'Asia/Karachi');
$institution_logo = '';
foreach (['logo_small_path', 'logo_path'] as $logoKey) {
    $logoPath = trim((string)($institution[$logoKey] ?? ''));
    if ($logoPath === '') {
        continue;
    }

    $cleanLogoPath = ltrim(str_replace('\\', '/', $logoPath), '/');
    $absoluteLogoPath = realpath(__DIR__ . '/../' . $cleanLogoPath);
    $uploadsRoot = realpath(__DIR__ . '/../uploads');
    if ($absoluteLogoPath && $uploadsRoot && str_starts_with($absoluteLogoPath, $uploadsRoot)) {
        $institution_logo = getAppBaseUrl() . $cleanLogoPath;
        break;
    }
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    if ($csrfToken === '' || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        http_response_code(403);
        die("<div class='container py-5 text-center'><div class='alert alert-danger shadow-sm fw-bold'>Invalid or expired security token. Please reopen the preview.</div></div>");
    }
}

// 3. Resolve & Whitelist Source and Mode
$source = strtolower(trim($_POST['source'] ?? $_GET['source'] ?? 'invoices'));
$doc_type = strtolower(trim($_POST['doc_type'] ?? $_GET['doc_type'] ?? 'pdf'));

// Whitelist checks for supported preview sources.
$allowedSources = [
    'invoices' => ['permission' => 'fee_invoice_export'],
    'fee_reports' => ['permission' => 'finance'],
    'fee_heads' => ['permission' => 'finance'],
    'trial_balance' => ['permission' => 'finance'],
    'cash_book' => ['permission' => 'finance'],
    'bank_book' => ['permission' => 'finance'],
    'voucher_summary' => ['permission' => 'finance'],
    'fee_reconciliation' => ['permission' => 'finance'],
    'receivable_aging' => ['permission' => 'finance'],
    'finance_rollup' => ['permission' => 'finance'],
    'performance' => ['permission' => 'performance'],
    'student_record' => ['permission' => 'performance'],
    'attendance_records' => ['permission' => 'attendance'],
    'global_attendance' => ['permission' => 'attendance'],
    'global_session_details' => ['permission' => 'attendance'],
    'homework_submissions' => ['permission' => 'homework'],
    'quiz_results' => ['permission' => 'quizzes'],
    'students_directory' => ['permission' => 'students'],
    'alumni_directory' => ['permission' => 'students'],
    'admission_form_vouchers' => ['permission' => 'fee_invoices'],
    'admission_reports' => ['permission' => 'students'],
    'admissions_comparison' => ['permission' => 'students'],
    'admission_workflow' => ['permission' => 'students'],
    'sbte_registration_reports' => ['permission' => 'exam_students'],
    'sbte_registration_summary' => ['permission' => 'exam_students'],
    'admissions' => ['permission' => 'admission_reports'],
    'library_books' => ['permission' => 'library'],
    'library_transactions' => ['permission' => 'library'],
    'library_analytics' => ['permission' => 'library'],
    'staff_payroll' => ['permission' => 'staff_management'],
    'student_credentials' => ['permission' => 'student_credentials'],
    'audit_logs' => ['permission' => 'audit_export']
];

if (!isset($allowedSources[$source])) {
    http_response_code(400);
    die("<div class='container py-5 text-center'><div class='alert alert-warning shadow-sm fw-bold'>Invalid preview source requested.</div></div>");
}

$userRole = $_SESSION['role'] ?? '';
$allowedPayrollRoles = ['admin', 'super_admin', 'accountant'];
$financeSources = ['fee_reports', 'fee_heads', 'trial_balance', 'cash_book', 'bank_book', 'voucher_summary', 'fee_reconciliation', 'receivable_aging', 'finance_rollup'];

if (in_array($source, $financeSources, true)) {
    $hasPreviewPermission = checkPermission('fee_reports') || checkPermission('accounting_daybook') || checkPermission('finance') || checkPermission('fee_invoices') || in_array($userRole, $allowedPayrollRoles, true);
} elseif ($source === 'staff_payroll') {
    $hasPreviewPermission = checkPermission('payroll');
} elseif ($source === 'student_credentials') {
    $hasPreviewPermission = checkPermission('student_credentials') || in_array($userRole, ['admin', 'super_admin'], true);
} elseif ($source === 'student_record') {
    $hasPreviewPermission = checkPermission('students')
        || checkPermission('performance')
        || checkPermission('exam_students')
        || checkPermission('admission_lifecycle')
        || in_array($userRole, ['admin', 'super_admin'], true);
} elseif ($source === 'students_directory') {
    $studentContext = strtolower(trim((string)($_GET['context'] ?? $_POST['context'] ?? 'academic')));
    if ($studentContext === 'admission') {
        $hasPreviewPermission = checkPermission('admission_students')
            || (checkPermission('students') && checkPermission('admission_lifecycle'))
            || in_array($userRole, ['admin', 'super_admin'], true);
    } elseif ($studentContext === 'examination') {
        $hasPreviewPermission = checkPermission('exam_students');
    } else {
        $hasPreviewPermission = checkPermission('students');
    }
} elseif ($source === 'attendance_records') {
    $hasPreviewPermission = checkPermission('attendance_records') || checkPermission('attendance');
} elseif (in_array($source, ['global_attendance', 'global_session_details'], true)) {
    $hasPreviewPermission = checkPermission('attendance_scan_records') || checkPermission('attendance_scanning') || checkPermission('attendance');
} elseif (in_array($source, ['admission_reports', 'admissions_comparison', 'admission_workflow'], true)) {
    $hasPreviewPermission = checkPermission('admission_reports')
        || checkPermission('students')
        || checkPermission('registration_records')
        || checkPermission('fee_invoices')
        || checkPermission('finance')
        || in_array($userRole, ['admin', 'super_admin', 'accountant'], true);
} elseif (in_array($source, ['sbte_registration_reports', 'sbte_registration_summary'], true)) {
    $hasPreviewPermission = checkPermission('exam_students') || in_array($userRole, ['admin', 'super_admin'], true);
} elseif ($source === 'admission_form_vouchers') {
    $hasPreviewPermission = checkPermission('admission_intake')
        || checkPermission('fee_invoices')
        || checkPermission('finance')
        || checkPermission('admission_lifecycle')
        || in_array($userRole, ['admin', 'super_admin', 'accountant'], true);
} elseif ($source === 'library_books') {
    $hasPreviewPermission = checkPermission('library_books') || checkPermission('library');
} elseif ($source === 'library_transactions') {
    $hasPreviewPermission = checkPermission('library_transactions') || checkPermission('library');
} elseif ($source === 'library_analytics') {
    $hasPreviewPermission = checkPermission('library_analytics') || checkPermission('library');
} elseif ($source === 'audit_logs') {
    $auditTab = strtolower(trim((string)($_GET['tab'] ?? $_POST['tab'] ?? 'admin')));
    $hasAuditTabPermission = match ($auditTab) {
        'all' => checkPermission('audit_admin_activity')
            && checkPermission('audit_staff_activity')
            && checkPermission('audit_student_activity')
            && (checkPermission('audit_login_history') || checkPermission('audit_authentication')),
        'admin' => checkPermission('audit_admin_activity'),
        'activity' => checkPermission('audit_staff_activity'),
        'student' => checkPermission('audit_student_activity'),
        'login' => checkPermission('audit_login_history') || checkPermission('audit_authentication'),
        default => false,
    };
    $hasPreviewPermission = checkPermission('audit_export') && $hasAuditTabPermission;
    if ($hasPreviewPermission) {
        $rateLimit = checkRateLimit('audit_logs_export', 5, 300);
        if (is_array($rateLimit) && empty($rateLimit['allowed'])) {
            http_response_code(429);
            header('Retry-After: ' . (int)($rateLimit['retry_after'] ?? 300));
            exit('Too many export previews. Please try again later.');
        }
    }
} else {
    $hasPreviewPermission = checkPermission($allowedSources[$source]['permission']);
}
if (!$hasPreviewPermission) {
    http_response_code(403);
    die("<div class='container py-5 text-center'><div class='alert alert-danger shadow-sm fw-bold'>Access Denied: You do not have permission to view or export {$source} records.</div></div>");
}

if (!in_array($doc_type, ['pdf', 'csv', 'workbook'], true)) {
    $doc_type = 'pdf';
}

// 4. Resolve Filter Parameters
$params = array_merge($_GET, $_POST);
if ($source === 'invoices' && array_key_exists('export_record_type', $params)) {
    // Keep export-only controls in their own namespace.  Reusing the invoice
    // page's f_type field allowed preview choices to leak into the main list
    // URL when a browser reused the named preview window.
    $params['f_type'] = (string)$params['export_record_type'];
    unset($params['export_record_type']);
}
if (in_array($source, ['students_directory', 'alumni_directory'], true)) {
    $params['limit'] = 'all';
    $params['page'] = 1;
}

if ($source === 'homework_submissions') {
    require_once('../includes/HomeworkService.php');

    $hwId = (int)($params['homework_id'] ?? $params['id'] ?? 0);
    if ($hwId <= 0) {
        http_response_code(400);
        die("<div class='container py-5 text-center'><div class='alert alert-warning shadow-sm fw-bold'>Invalid homework preview request.</div></div>");
    }

    $homeworkService = new HomeworkService($conn, $institution_id, $active_session_id ?: -1, (int)($_SESSION['user_id'] ?? 0));
    $homework = $homeworkService->getHomeworkDetails($hwId);
    $role = strtolower((string)($_SESSION['role'] ?? ''));
    $adminRoles = ['admin', 'owner', 'super_admin'];
    $restrictedRoles = ['teacher', 'staff', 'hod', 'coordinator'];
    $userTechId = (int)($_SESSION['technology_id'] ?? 0);

    if (!$homework
        || (in_array($role, $restrictedRoles, true) && $userTechId > 0 && (int)($homework['technology_id'] ?? 0) !== $userTechId)
        || (!in_array($role, $adminRoles, true) && (int)($homework['created_by'] ?? 0) !== (int)($_SESSION['user_id'] ?? 0))
        || ($active_session_id > 0 && !empty($homework['session_id']) && (int)$homework['session_id'] !== $active_session_id)
    ) {
        http_response_code(403);
        die("<div class='container py-5 text-center'><div class='alert alert-danger shadow-sm fw-bold'>Access Denied: You can only preview homework you are allowed to review.</div></div>");
    }
}

// 5. Fetch Preview Payload via Service Layer
$previewService = new PreviewService($conn, $institution_id, $active_session_id, $inst_tz);
try {
    $previewData = $previewService->resolvePreviewData($source, $doc_type, $params, $institution_name);
    if ($source === 'invoices' && $previewData) {
        $auditService = new AuditEventService($conn);
        $auditRecorded = $auditService->record([
            'institution_id' => $institution_id,
            'actor_user_id' => (int)($_SESSION['user_id'] ?? 0) ?: null,
            'actor_email' => (string)($_SESSION['email'] ?? ''),
            'action_code' => 'FEE_INVOICES_EXPORTED',
            'module' => 'finance',
            'target_type' => 'invoices',
            'outcome' => 'success',
            'severity' => 'notice',
            'retention_class' => 'critical',
            'summary' => 'Prepared fee invoice ' . strtoupper($doc_type) . ' export',
            'metadata' => [
                'format' => $doc_type,
                'row_count' => (int)($previewData['total_records'] ?? 0),
                'filters' => array_intersect_key($params, array_flip(['q_inv', 'f_sess', 'filter_dt', 'f_status', 'f_type', 'fee_head_id'])),
            ],
        ]);
        if (!$auditRecorded) {
            throw new RuntimeException('Unable to record the invoice export audit event.');
        }
    } elseif (in_array($source, ['students_directory', 'sbte_registration_reports', 'sbte_registration_summary'], true) && $previewData) {
        $auditService = new AuditEventService($conn);
        $auditRecorded = $auditService->record([
            'institution_id' => $institution_id,
            'actor_user_id' => (int)($_SESSION['user_id'] ?? 0) ?: null,
            'actor_email' => (string)($_SESSION['email'] ?? ''),
            'action_code' => 'STUDENT_DIRECTORY_EXPORTED',
            'module' => 'student',
            'target_type' => 'export',
            'outcome' => 'success',
            'severity' => 'notice',
            'retention_class' => 'critical',
            'summary' => 'Prepared ' . ($source === 'students_directory' ? 'student directory' : ($source === 'sbte_registration_summary' ? 'SBTE technology summary' : 'SBTE registration')) . ' ' . strtoupper($doc_type) . ' export',
            'metadata' => [
                'format' => $doc_type,
                'row_count' => (int)($previewData['total_records'] ?? 0),
                'columns' => array_values(array_map(
                    static fn(array $column): string => (string)($column['key'] ?? ''),
                    $previewData['columns'] ?? []
                )),
                'filters' => array_intersect_key($params, array_flip([
                    'class', 'section', 'shift', 'status', 'session', 'technology', 'concession',
                    'academic_record', 'context', 'admission_queue', 'sbte_status', 'search_roll',
                    'session_id', 'technology_id', 'class_name', 'registration_status',
                    'date_basis', 'date_from', 'date_to', 'overdue_days', 'search',
                ])),
            ],
        ]);
        if (!$auditRecorded) {
            throw new RuntimeException('Unable to record the student directory export audit event.');
        }
    }
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    $message = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
    die("<div class='container py-5 text-center'><div class='alert alert-warning shadow-sm fw-bold'>{$message}</div></div>");
} catch (RuntimeException $e) {
    http_response_code(503);
    die("<div class='container py-5 text-center'><div class='alert alert-danger shadow-sm fw-bold'>The requested preview could not be released safely.</div></div>");
}

if (!$previewData) {
    http_response_code(404);
    die("<div class='container py-5 text-center'><div class='alert alert-danger shadow-sm fw-bold'>Unable to generate preview for the requested report.</div></div>");
}

// Extract variables for layout
$doc_title       = $previewData['title'];
$doc_subtitle    = $previewData['subtitle'];
$doc_filename    = $previewData['filename'];
$columns         = $previewData['columns'];
$rows            = $previewData['rows'];
$total_records   = $previewData['total_records'];
$record_label    = $previewData['record_label'] ?? 'records';
$record_context  = $previewData['record_context'] ?? '';
$empty_message   = $previewData['empty_message'] ?? 'No records found for these filters.';
$metrics         = $previewData['metrics'] ?? [];
$summary_cards   = $previewData['summary_cards'] ?? [];
$pdf_columns     = $previewData['pdf_columns'] ?? $columns;
$filters         = $previewData['filters'];
$report_details  = $previewData['report_details'] ?? [];
$signature_labels = $previewData['signature_labels'] ?? [];
$csv_notice      = $previewData['csv_notice'] ?? '';
$server_csv_download = $previewData['server_csv_download'] ?? null;
$workbook_sheets = $previewData['workbook_sheets'] ?? [];
$workbook_download = $previewData['workbook_download'] ?? null;

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/preview/preview_layout.php');
