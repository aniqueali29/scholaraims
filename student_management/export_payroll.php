<?php
include('../connection/db_config.php');
include('../includes/session_config.php');
require_once('../includes/app_context.php');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    exit('Unauthorized');
}
if (!checkPermission('staff_management')) {
    http_response_code(403);
    exit('Access denied');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

$csrfToken = $_POST['csrf_token'] ?? '';
if (!hash_equals($_SESSION['csrf_token'] ?? '', $csrfToken)) {
    http_response_code(403);
    exit('Invalid request token');
}

$format = $_POST['format'] ?? 'excel';
if (!in_array($format, ['excel', 'pdf'], true)) {
    http_response_code(400);
    exit('Invalid export format');
}

$institution_id = $_SESSION['institution_id'] ?? 1;

function payroll_export_cell($value) {
    $value = str_replace(["\r", "\n", "\t"], ' ', (string)$value);
    if (preg_match('/^[=+\-@]/', $value)) {
        return "'" . $value;
    }
    return $value;
}

function payroll_html($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Fetch ALL payroll records for the institution
$stmt = $conn->prepare("SELECT p.*, u.name as staff_name, u.role as staff_role, u.email as staff_email 
                        FROM staff_payroll p 
                        JOIN users u ON p.user_id = u.id 
                        WHERE p.institution_id = ? 
                        ORDER BY p.payment_date DESC");
$stmt->bind_param("i", $institution_id);
$stmt->execute();
$data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

if ($format === 'excel') {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="Staff_Payroll_Export_' . date('Y-m-d') . '.xls"');
    
    echo "ID\tStaff Name\tPeriod\tNet Salary\tDate\tStatus\tRemarks\n";
    foreach ($data as $row) {
        $period = date('F Y', mktime(0,0,0,$row['month'], 1, $row['year']));
        $cells = [
            payroll_export_cell($row['id']),
            payroll_export_cell($row['staff_name']),
            payroll_export_cell($period),
            payroll_export_cell($row['net_salary']),
            payroll_export_cell($row['payment_date']),
            payroll_export_cell(strtoupper($row['status'])),
            payroll_export_cell($row['remarks']),
        ];
        echo implode("\t", $cells) . "\n";
    }
} else {
    // PDF (Simple version)
    $nonce = defined('CSP_NONCE') ? payroll_html(CSP_NONCE) : '';
    echo "<h1>Staff Payroll Export - " . payroll_html(date('Y-m-d')) . "</h1>";
    echo '<style nonce="' . $nonce . '">.payroll-export-table{width:100%;border-collapse:collapse}</style>';
    echo "<table class='payroll-export-table' border='1' cellpadding='10' cellspacing='0'>";
    echo "<tr><th>Staff</th><th>Period</th><th>Amount</th><th>Status</th></tr>";
    foreach ($data as $row) {
        $period = date('F Y', mktime(0,0,0,$row['month'], 1, $row['year']));
        echo "<tr><td>" . payroll_html($row['staff_name']) . "</td><td>" . payroll_html($period) . "</td><td>" . payroll_html($row['net_salary']) . "</td><td>" . payroll_html(strtoupper($row['status'])) . "</td></tr>";
    }
    echo "</table>";
    echo '<script nonce="' . $nonce . '">window.print();</script>';
}
