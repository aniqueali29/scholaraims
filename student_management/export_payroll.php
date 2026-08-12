<?php
include('../connection/db_config.php');
include('../includes/session_config.php');
require_once('../includes/app_context.php');

if (!isset($_SESSION['user_id'])) die("Unauthorized");
if (!checkPermission('staff_management')) die("Access denied.");

$format = $_GET['format'] ?? 'excel';
$institution_id = $_SESSION['institution_id'] ?? 1;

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
        echo "{$row['id']}\t{$row['staff_name']}\t{$period}\t{$row['net_salary']}\t{$row['payment_date']}\t" . strtoupper($row['status']) . "\t" . str_replace(["\r","\n","\t"], ' ', $row['remarks']) . "\n";
    }
} else {
    // PDF (Simple version)
    echo "<h1>Staff Payroll Export - " . date('Y-m-d') . "</h1>";
    echo "<table border='1' cellpadding='10' cellspacing='0' style='width:100%; border-collapse: collapse;'>";
    echo "<tr><th>Staff</th><th>Period</th><th>Amount</th><th>Status</th></tr>";
    foreach ($data as $row) {
        $period = date('F Y', mktime(0,0,0,$row['month'], 1, $row['year']));
        echo "<tr><td>{$row['staff_name']}</td><td>{$period}</td><td>{$row['net_salary']}</td><td>" . strtoupper($row['status']) . "</td></tr>";
    }
    echo "</table>";
    echo "<script>window.print();</script>";
}
