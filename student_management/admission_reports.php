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
$shift_filter = trim((string)($_GET['shift'] ?? 'all'));
$validStatuses = ['all', 'active', 'pending_payment', 'inactive', 'suspended', 'graduated'];
if (!in_array($status_filter, $validStatuses, true)) {
    $status_filter = 'all';
}
$validShifts = ['all', 'Morning', 'Evening', 'Weekend'];
if (!in_array($shift_filter, $validShifts, true)) {
    $shift_filter = 'all';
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
$pretty = static fn($value): string => ucwords(str_replace('_', ' ', (string)$value));
$statusBadge = static function($status): string {
    return match ((string)$status) {
        'active', 'paid' => 'text-bg-success',
        'pending_payment', 'pending' => 'text-bg-warning',
        'inactive', 'cancelled', 'suspended' => 'text-bg-secondary',
        'graduated' => 'text-bg-primary',
        default => 'text-bg-light text-dark',
    };
};

$studentDateExpr = "(CASE WHEN s.enrollment_date IS NULL OR s.enrollment_date = '0000-00-00' THEN DATE(s.created_at) ELSE s.enrollment_date END)";
$studentWhere = ["s.institution_id = ?", "{$studentDateExpr} BETWEEN ? AND ?"];
$studentTypes = 'iss';
$studentParams = [$institution_id, $date_from, $date_to];
if ($session_filter > 0) {
    $studentWhere[] = 's.session_id = ?';
    $studentTypes .= 'i';
    $studentParams[] = $session_filter;
}
if ($status_filter !== 'all') {
    $studentWhere[] = 's.status = ?';
    $studentTypes .= 's';
    $studentParams[] = $status_filter;
}
if ($technology_filter > 0) {
    $studentWhere[] = 's.technology_id = ?';
    $studentTypes .= 'i';
    $studentParams[] = $technology_filter;
}
if ($shift_filter !== 'all') {
    $studentWhere[] = 's.shift = ?';
    $studentTypes .= 's';
    $studentParams[] = $shift_filter;
}
$studentWhereSql = implode(' AND ', $studentWhere);

$voucherWhere = ['v.institution_id = ?', 'v.issue_date BETWEEN ? AND ?'];
$voucherTypes = 'iss';
$voucherParams = [$institution_id, $date_from, $date_to];
if ($session_filter > 0) {
    $voucherWhere[] = 'v.session_id = ?';
    $voucherTypes .= 'i';
    $voucherParams[] = $session_filter;
}
$voucherWhereSql = implode(' AND ', $voucherWhere);

$admissionTotals = $fetchOne(
    "SELECT COUNT(*) AS total_admissions,
            SUM(CASE WHEN s.status = 'active' THEN 1 ELSE 0 END) AS active_admissions,
            SUM(CASE WHEN s.status = 'pending_payment' THEN 1 ELSE 0 END) AS pending_admissions
     FROM students s
     WHERE {$studentWhereSql}",
    $studentTypes,
    $studentParams
);

$periodAdmissionCount = function(string $from, string $to) use ($fetchOne, $institution_id, $studentDateExpr, $session_filter, $status_filter, $technology_filter, $shift_filter): int {
    $where = ["s.institution_id = ?", "{$studentDateExpr} BETWEEN ? AND ?"];
    $types = 'iss';
    $params = [$institution_id, $from, $to];
    if ($session_filter > 0) {
        $where[] = 's.session_id = ?';
        $types .= 'i';
        $params[] = $session_filter;
    }
    if ($status_filter !== 'all') {
        $where[] = 's.status = ?';
        $types .= 's';
        $params[] = $status_filter;
    }
    if ($technology_filter > 0) {
        $where[] = 's.technology_id = ?';
        $types .= 'i';
        $params[] = $technology_filter;
    }
    if ($shift_filter !== 'all') {
        $where[] = 's.shift = ?';
        $types .= 's';
        $params[] = $shift_filter;
    }
    return (int)($fetchOne(
        'SELECT COUNT(*) AS total FROM students s WHERE ' . implode(' AND ', $where),
        $types,
        $params
    )['total'] ?? 0);
};

$todayAdmissions = $periodAdmissionCount($today, $today);
$weekAdmissions = $periodAdmissionCount($week_from, $today);
$monthAdmissions = $periodAdmissionCount($month_from, $today);

$previousAdmissions = $periodAdmissionCount($previous_from, $previous_to);

$voucherTotals = $fetchOne(
    "SELECT COUNT(*) AS total_vouchers,
            SUM(CASE WHEN v.status = 'paid' THEN 1 ELSE 0 END) AS paid_vouchers,
            SUM(CASE WHEN v.status = 'paid' AND v.student_id IS NOT NULL THEN 1 ELSE 0 END) AS converted_vouchers,
            COALESCE(SUM(CASE WHEN v.status = 'paid' THEN v.paid_amount ELSE 0 END), 0) AS paid_amount
     FROM admission_form_vouchers v
     WHERE {$voucherWhereSql}",
    $voucherTypes,
    $voucherParams
);

$dailyAdmissions = $fetchAll(
    "SELECT {$studentDateExpr} AS admission_date, COUNT(*) AS total
     FROM students s
     WHERE {$studentWhereSql}
     GROUP BY admission_date
     ORDER BY admission_date DESC
     LIMIT 31",
    $studentTypes,
    $studentParams
);

$programAdmissions = $fetchAll(
    "SELECT CASE WHEN d.id IS NULL THEN 'Not Selected' ELSE t.name END AS program_name, COUNT(*) AS total
     FROM students s
     LEFT JOIN technologies t ON t.id = s.technology_id
     LEFT JOIN departments d ON d.id = t.dept_id AND d.institution_id = s.institution_id
     WHERE {$studentWhereSql}
     GROUP BY program_name
     ORDER BY total DESC, program_name ASC
     LIMIT 20",
    $studentTypes,
    $studentParams
);

$sectionAdmissions = $fetchAll(
    "SELECT COALESCE(NULLIF(s.class_name, ''), 'No Class') AS class_name,
            COALESCE(NULLIF(s.section, ''), 'No Section') AS section_name,
            COUNT(*) AS total
     FROM students s
     WHERE {$studentWhereSql}
     GROUP BY class_name, section_name
     ORDER BY total DESC, class_name ASC, section_name ASC
     LIMIT 20",
    $studentTypes,
    $studentParams
);

$voucherStatusRows = $fetchAll(
    "SELECT v.status, COUNT(*) AS total, COALESCE(SUM(v.paid_amount), 0) AS paid_amount
     FROM admission_form_vouchers v
     WHERE {$voucherWhereSql}
     GROUP BY v.status
     ORDER BY total DESC",
    $voucherTypes,
    $voucherParams
);

$statusAdmissions = $fetchAll(
    "SELECT s.status, COUNT(*) AS total
     FROM students s
     WHERE {$studentWhereSql}
     GROUP BY s.status
     ORDER BY total DESC",
    $studentTypes,
    $studentParams
);

$genderAdmissions = $fetchAll(
    "SELECT COALESCE(NULLIF(s.gender, ''), 'N/A') AS gender, COUNT(*) AS total
     FROM students s
     WHERE {$studentWhereSql}
     GROUP BY gender
     ORDER BY total DESC",
    $studentTypes,
    $studentParams
);

$typeAdmissions = $fetchAll(
    "SELECT COALESCE(NULLIF(s.admission_type, ''), 'regular') AS admission_type, COUNT(*) AS total
     FROM students s
     WHERE {$studentWhereSql}
     GROUP BY admission_type
     ORDER BY total DESC",
    $studentTypes,
    $studentParams
);

$shiftAdmissions = $fetchAll(
    "SELECT COALESCE(NULLIF(s.shift, ''), 'N/A') AS shift_name, COUNT(*) AS total
     FROM students s
     WHERE {$studentWhereSql}
     GROUP BY shift_name
     ORDER BY total DESC",
    $studentTypes,
    $studentParams
);

$trendWhere = ["s.institution_id = ?", "{$studentDateExpr} BETWEEN ? AND ?"];
$trendTypes = 'iss';
$trendParams = [$institution_id, (new DateTime($date_to, $inst_tz))->modify('-11 months')->format('Y-m-01'), $date_to];
if ($session_filter > 0) {
    $trendWhere[] = 's.session_id = ?';
    $trendTypes .= 'i';
    $trendParams[] = $session_filter;
}
if ($status_filter !== 'all') {
    $trendWhere[] = 's.status = ?';
    $trendTypes .= 's';
    $trendParams[] = $status_filter;
}
if ($technology_filter > 0) {
    $trendWhere[] = 's.technology_id = ?';
    $trendTypes .= 'i';
    $trendParams[] = $technology_filter;
}
if ($shift_filter !== 'all') {
    $trendWhere[] = 's.shift = ?';
    $trendTypes .= 's';
    $trendParams[] = $shift_filter;
}
$monthlyTrend = $fetchAll(
    "SELECT DATE_FORMAT({$studentDateExpr}, '%Y-%m') AS month_key, COUNT(*) AS total
     FROM students s
     WHERE " . implode(' AND ', $trendWhere) . "
     GROUP BY month_key
     ORDER BY month_key DESC
     LIMIT 12",
    $trendTypes,
    $trendParams
);

$recentAdmissions = $fetchAll(
    "SELECT s.name, s.roll_no, s.status, s.class_name, s.section, {$studentDateExpr} AS admission_date,
            CASE WHEN d.id IS NULL THEN 'Not Selected' ELSE t.name END AS program_name
     FROM students s
     LEFT JOIN technologies t ON t.id = s.technology_id
     LEFT JOIN departments d ON d.id = t.dept_id AND d.institution_id = s.institution_id
     WHERE {$studentWhereSql}
     ORDER BY admission_date DESC, s.id DESC
     LIMIT 12",
    $studentTypes,
    $studentParams
);

$admissionFeeSummary = $fetchOne(
    "SELECT COUNT(fi.id) AS invoice_count,
            COALESCE(SUM(fi.total_amount), 0) AS invoiced_amount,
            COALESCE(SUM(fi.paid_amount), 0) AS paid_amount,
            COALESCE(SUM(GREATEST(fi.total_amount - fi.paid_amount, 0)), 0) AS pending_amount
     FROM fee_invoices fi
     JOIN students s ON s.id = fi.student_id AND s.institution_id = fi.institution_id
     WHERE {$studentWhereSql}
       AND fi.institution_id = ?
       AND LOWER(fi.title) LIKE '%admission%'",
    $studentTypes . 'i',
    array_merge($studentParams, [$institution_id])
);

$totalAdmissions = (int)($admissionTotals['total_admissions'] ?? 0);
$paidVouchers = (int)($voucherTotals['paid_vouchers'] ?? 0);
$convertedVouchers = (int)($voucherTotals['converted_vouchers'] ?? 0);
$conversionRate = $paidVouchers > 0 ? round(($convertedVouchers / $paidVouchers) * 100, 1) : 0;
$difference = $totalAdmissions - $previousAdmissions;
$avgDailyAdmissions = round($totalAdmissions / $daysInRange, 1);
$currentMonthDay = max(1, (int)(new DateTime($today, $inst_tz))->format('j'));
$monthProjection = (int)round(($monthAdmissions / $currentMonthDay) * $monthDays);

if (!defined('CSP_NONCE')) {
    define('CSP_NONCE', $_SESSION['csp_nonce'] ?? '');
}

require __DIR__ . '/views/admission_reports/reports_layout.php';
ob_end_flush();
