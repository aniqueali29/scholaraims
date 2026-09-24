<?php
/**
 * Admission Reports
 * Operational reporting for form vouchers and confirmed student admissions.
 */

ob_start();
require_once __DIR__ . '/../includes/bootstrap.php';

requireLogin($_SERVER['REQUEST_URI'] ?? null);

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$active_session_id = isset($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;
$isAjax = isset($_GET['ajax']);

$role = $_SESSION['role'] ?? '';
$canViewAdmissionReports = checkPermission('students')
    || checkPermission('registration_records')
    || checkPermission('fee_invoices')
    || checkPermission('finance')
    || in_array($role, ['admin', 'institution_admin', 'super_admin', 'accountant'], true);

if (!$canViewAdmissionReports) {
    http_response_code(403);
    die('Access Denied.');
}

try {
    $inst_tz = new DateTimeZone($institution['timezone'] ?? 'Asia/Karachi');
} catch (Exception $e) {
    $inst_tz = new DateTimeZone('Asia/Karachi');
}

$todayObj = new DateTime('now', $inst_tz);
$date_to = trim((string)($_GET['date_to'] ?? $todayObj->format('Y-m-d')));
$date_from = trim((string)($_GET['date_from'] ?? $todayObj->modify('first day of this month')->format('Y-m-d')));
$session_filter = (int)($_GET['session_id'] ?? ($active_session_id ?: 0));

$safeDate = static function(string $date, string $fallback) use ($inst_tz): string {
    $dt = DateTime::createFromFormat('Y-m-d', $date, $inst_tz);
    return $dt ? $dt->format('Y-m-d') : $fallback;
};
$date_to = $safeDate($date_to, (new DateTime('now', $inst_tz))->format('Y-m-d'));
$date_from = $safeDate($date_from, $date_to);
if ($date_from > $date_to) {
    [$date_from, $date_to] = [$date_to, $date_from];
}
$status_filter = trim((string)($_GET['status'] ?? 'all'));
$technology_filter = (int)($_GET['technology_id'] ?? 0);
$range_filter = trim((string)($_GET['range'] ?? ''));
$validStatuses = ['all', 'pending_admission', 'admitted', 'unpaid', 'cancelled'];
if (!in_array($status_filter, $validStatuses, true)) {
    $status_filter = 'all';
}
$validRanges = ['today', 'week', 'month'];
if (!in_array($range_filter, $validRanges, true)) {
    $range_filter = '';
}

$previous_from = (new DateTime($date_from, $inst_tz))->modify('-1 year')->format('Y-m-d');
$previous_to = (new DateTime($date_to, $inst_tz))->modify('-1 year')->format('Y-m-d');
$today = (new DateTime('now', $inst_tz))->format('Y-m-d');
$week_from = (new DateTime('now', $inst_tz))->modify('monday this week')->format('Y-m-d');
$month_from = (new DateTime('now', $inst_tz))->modify('first day of this month')->format('Y-m-d');
$daysInRange = max(1, (int)((strtotime($date_to) - strtotime($date_from)) / 86400) + 1);
$monthDays = (int)(new DateTime($today, $inst_tz))->format('t');
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';

$sessions = [];
$stmt = $conn->prepare("SELECT id, session_name, is_active FROM academic_sessions WHERE institution_id = ? ORDER BY is_active DESC, session_name DESC");
if ($stmt) {
    $stmt->bind_param("i", $institution_id);
    $stmt->execute();
    $sessions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$technologies = [];
$stmt = $conn->prepare("SELECT t.id, t.name FROM technologies t JOIN departments d ON d.id = t.dept_id WHERE d.institution_id = ? ORDER BY t.name ASC");
if ($stmt) {
    $stmt->bind_param("i", $institution_id);
    $stmt->execute();
    $technologies = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}
$selectedProgramName = 'All Programs';
foreach ($technologies as $technology) {
    if ((int)$technology['id'] === $technology_filter) {
        $selectedProgramName = (string)$technology['name'];
        break;
    }
}

$fetchOne = function(string $sql, string $types, array $params) use ($conn): array {
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return [];
    }
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();
    return $row;
};

$fetchAll = function(string $sql, string $types, array $params) use ($conn): array {
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return [];
    }
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
};

$fmtInt = static fn($value): string => number_format((int)$value);
$fmtMoney = static fn($value): string => number_format((float)$value, 2);
$e = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');

$statusLabel = static function(string $stage): string {
    return match ($stage) {
        'pending_admission' => 'Form Sold - Pending Admission',
        'admitted' => 'Admitted',
        'unpaid' => 'Unpaid / Ghosted',
        'cancelled' => 'Cancelled',
        default => 'All Status',
    };
};

$statusBadge = static function(string $stage): string {
    return match ($stage) {
        'pending_admission' => 'text-bg-warning',
        'admitted' => 'text-bg-success',
        'unpaid' => 'text-bg-secondary',
        'cancelled' => 'text-bg-light text-muted border',
        default => 'text-bg-light text-dark',
    };
};

// Base filter for admission form vouchers (scoped by institution, dates, session, technology)
$baseVoucherWhere = ['v.institution_id = ?', 'v.issue_date BETWEEN ? AND ?'];
$baseVoucherTypes = 'iss';
$baseVoucherParams = [$institution_id, $date_from, $date_to];

if ($session_filter > 0) {
    $baseVoucherWhere[] = 'v.session_id = ?';
    $baseVoucherTypes .= 'i';
    $baseVoucherParams[] = $session_filter;
}
if ($technology_filter > 0) {
    $baseVoucherWhere[] = 'v.technology_id = ?';
    $baseVoucherTypes .= 'i';
    $baseVoucherParams[] = $technology_filter;
}

// Status condition (Fixes P1: exclude cancelled from unpaid; Fixes P2: apply status filter to entire page)
$statusCondition = match ($status_filter) {
    'pending_admission' => "v.status = 'paid' AND (v.student_id IS NULL OR v.student_id = 0)",
    'admitted' => "v.status = 'paid' AND v.student_id IS NOT NULL AND v.student_id > 0",
    'unpaid' => "v.status = 'unpaid'",
    'cancelled' => "v.status = 'cancelled'",
    default => ''
};

$reportWhere = $baseVoucherWhere;
$reportTypes = $baseVoucherTypes;
$reportParams = $baseVoucherParams;
if ($statusCondition !== '') {
    $reportWhere[] = $statusCondition;
}
$reportWhereSql = implode(' AND ', $reportWhere);

// 1. Conversion Funnel KPIs (Scoped consistently with active filters)
$funnelRaw = $fetchOne(
    "SELECT 
        COUNT(*) AS total_vouchers,
        SUM(CASE WHEN v.status != 'cancelled' THEN 1 ELSE 0 END) AS active_forms_issued,
        SUM(CASE WHEN v.status = 'unpaid' THEN 1 ELSE 0 END) AS unpaid_ghosted,
        SUM(CASE WHEN v.status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_vouchers,
        SUM(CASE WHEN v.status = 'paid' THEN 1 ELSE 0 END) AS forms_sold,
        SUM(CASE WHEN v.status = 'paid' AND (v.student_id IS NULL OR v.student_id = 0) THEN 1 ELSE 0 END) AS pending_followup,
        SUM(CASE WHEN v.status = 'paid' AND v.student_id IS NOT NULL AND v.student_id > 0 THEN 1 ELSE 0 END) AS admissions_confirmed,
        COALESCE(SUM(CASE WHEN v.status = 'paid' THEN v.paid_amount ELSE 0 END), 0) AS form_revenue,
        COALESCE(SUM(CASE WHEN v.status = 'paid' AND (v.student_id IS NULL OR v.student_id = 0) THEN v.paid_amount ELSE 0 END), 0) AS pending_revenue,
        COALESCE(SUM(CASE WHEN v.status = 'paid' AND v.student_id IS NOT NULL AND v.student_id > 0 THEN v.paid_amount ELSE 0 END), 0) AS admitted_revenue
     FROM admission_form_vouchers v
     WHERE {$reportWhereSql}",
    $reportTypes,
    $reportParams
);

$totalVouchers = (int)($funnelRaw['total_vouchers'] ?? 0);
$activeFormsIssued = (int)($funnelRaw['active_forms_issued'] ?? 0);
$formsSold = (int)($funnelRaw['forms_sold'] ?? 0);
$unpaidGhosted = (int)($funnelRaw['unpaid_ghosted'] ?? 0);
$cancelledVouchers = (int)($funnelRaw['cancelled_vouchers'] ?? 0);
$pendingFollowup = (int)($funnelRaw['pending_followup'] ?? 0);
$admissionsConfirmed = (int)($funnelRaw['admissions_confirmed'] ?? 0);
$formRevenue = (float)($funnelRaw['form_revenue'] ?? 0.0);
$pendingRevenue = (float)($funnelRaw['pending_revenue'] ?? 0.0);
$admittedRevenue = (float)($funnelRaw['admitted_revenue'] ?? 0.0);
$conversionRate = $formsSold > 0 ? round(($admissionsConfirmed / $formsSold) * 100, 1) : 0.0;
$overallConversionRate = $conversionRate;

// If a status filter is selected, retain overall funnel conversion rate so the KPI card remains meaningful
if ($status_filter !== 'all') {
    $baseWhereSql = implode(' AND ', $baseVoucherWhere);
    $overallRaw = $fetchOne(
        "SELECT 
            SUM(CASE WHEN v.status = 'paid' THEN 1 ELSE 0 END) AS forms_sold,
            SUM(CASE WHEN v.status = 'paid' AND v.student_id IS NOT NULL AND v.student_id > 0 THEN 1 ELSE 0 END) AS admissions_confirmed
         FROM admission_form_vouchers v
         WHERE {$baseWhereSql}",
        $baseVoucherTypes,
        $baseVoucherParams
    );
    $baseSold = (int)($overallRaw['forms_sold'] ?? 0);
    $baseConfirmed = (int)($overallRaw['admissions_confirmed'] ?? 0);
    $overallConversionRate = $baseSold > 0 ? round(($baseConfirmed / $baseSold) * 100, 1) : 0.0;
}

// When 'all' is selected, forms issued represents active non-cancelled vouchers; when filtered, it represents the filtered set
$displayFormsIssued = $status_filter === 'all' ? $activeFormsIssued : $totalVouchers;

$funnelKPIs = [
    'forms_issued' => $displayFormsIssued,
    'total_vouchers' => $totalVouchers,
    'forms_sold' => $formsSold,
    'unpaid_ghosted' => $unpaidGhosted,
    'cancelled_vouchers' => $cancelledVouchers,
    'pending_followup' => $pendingFollowup,
    'admissions_confirmed' => $admissionsConfirmed,
    'form_revenue' => $formRevenue,
    'pending_revenue' => $pendingRevenue,
    'admitted_revenue' => $admittedRevenue,
    'conversion_rate' => $overallConversionRate,
    'subset_conversion_rate' => $conversionRate,
];

// 2. Program-wise Form Sales vs Admissions (Tenant-guarded via departments)
$programFunnel = $fetchAll(
    "SELECT 
        CASE WHEN td.id IS NULL THEN 'Not Selected' ELSE t.name END AS program_name,
        COUNT(*) AS forms_issued,
        SUM(CASE WHEN v.status = 'paid' THEN 1 ELSE 0 END) AS forms_sold,
        SUM(CASE WHEN v.status = 'unpaid' THEN 1 ELSE 0 END) AS unpaid_ghosted,
        SUM(CASE WHEN v.status = 'paid' AND (v.student_id IS NULL OR v.student_id = 0) THEN 1 ELSE 0 END) AS pending_admission,
        SUM(CASE WHEN v.status = 'paid' AND v.student_id IS NOT NULL AND v.student_id > 0 THEN 1 ELSE 0 END) AS admissions_confirmed,
        COALESCE(SUM(CASE WHEN v.status = 'paid' THEN v.paid_amount ELSE 0 END), 0) AS program_revenue
     FROM admission_form_vouchers v
     LEFT JOIN technologies t ON t.id = v.technology_id
     LEFT JOIN departments td ON td.id = t.dept_id AND td.institution_id = v.institution_id
     WHERE {$reportWhereSql}
     GROUP BY (CASE WHEN td.id IS NULL THEN 0 ELSE v.technology_id END), program_name
     ORDER BY forms_sold DESC, forms_issued DESC, program_name ASC",
    $reportTypes,
    $reportParams
);

// 3. Actionable Leads / Recent Vouchers (Tenant-guarded via departments, sorted by follow-up priority)
$actionableLeads = $fetchAll(
    "SELECT 
        v.id,
        v.voucher_no,
        v.candidate_name,
        v.father_name,
        v.phone,
        v.amount,
        v.paid_amount,
        v.status AS raw_status,
        v.student_id,
        v.issue_date,
        v.due_date,
        v.paid_at,
        CASE WHEN td.id IS NULL THEN 'Not Selected' ELSE t.name END AS program_name,
        s.roll_no AS linked_roll_no,
        CASE 
            WHEN v.status = 'cancelled' THEN 'cancelled'
            WHEN v.status = 'unpaid' THEN 'unpaid'
            WHEN v.student_id IS NULL OR v.student_id = 0 THEN 'pending_admission'
            ELSE 'admitted'
        END AS funnel_status
     FROM admission_form_vouchers v
     LEFT JOIN technologies t ON t.id = v.technology_id
     LEFT JOIN departments td ON td.id = t.dept_id AND td.institution_id = v.institution_id
     LEFT JOIN students s ON s.id = v.student_id AND s.institution_id = v.institution_id
     WHERE {$reportWhereSql}
     ORDER BY 
        CASE 
            WHEN v.status = 'paid' AND (v.student_id IS NULL OR v.student_id = 0) THEN 1
            WHEN v.status = 'unpaid' THEN 2
            WHEN v.status = 'paid' AND v.student_id IS NOT NULL AND v.student_id > 0 THEN 3
            ELSE 4
        END ASC,
        v.issue_date DESC,
        v.id DESC
     LIMIT 150",
    $reportTypes,
    $reportParams
);

$formatReportDate = static function(string $date): string {
    $ts = strtotime($date);
    return $ts ? date('d M Y', $ts) : $date;
};
$dateRangeLabel = $date_from === $date_to
    ? $formatReportDate($date_from)
    : $formatReportDate($date_from) . ' to ' . $formatReportDate($date_to);

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Location: preview?' . http_build_query([
        'source' => 'admission_reports',
        'doc_type' => 'csv',
        'date_from' => $date_from,
        'date_to' => $date_to,
        'session_id' => $session_filter,
        'technology_id' => $technology_filter,
        'status' => $status_filter,
        'range' => $range_filter,
    ]));
    exit;
}

if (!defined('CSP_NONCE')) {
    define('CSP_NONCE', $_SESSION['csp_nonce'] ?? '');
}

require __DIR__ . '/views/admission_reports/reports_layout.php';
ob_end_flush();
