<?php
/**
 * ScholarAIMS - Staff Attendance & Leave Deductions Ledger Controller & Presentation
 * Parity: FoxPro leaves.frx, leave_loan_100.scx
 *
 * Multi-tenant scoped by institution_id. Zero external CDN dependencies.
 */

ob_start();
require_once('../includes/session_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/security.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/PayrollService.php');

requireLogin($_SERVER['REQUEST_URI'] ?? null, false, null, 'Access Denied');

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];

$can_manage_payroll = checkPermission('payroll') || checkPermission('finance') || checkPermission('all');
if (!$can_manage_payroll) {
    http_response_code(403);
    die("Access Denied: Permission 'payroll' or 'finance' required.");
}

$payrollService = new PayrollService($conn);

$month = trim((string)($_GET['month'] ?? date('F')));
$year = (int)($_GET['year'] ?? date('Y'));

$adjustments = $payrollService->getStaffMonthAdjustments($institution_id, $month, $year);

$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$institutionName = trim((string)($institution['institution_name'] ?? 'ScholarAIMS'));
$institutionAddress = trim((string)($institution['address'] ?? ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Staff Leave &amp; Attendance Deductions (leaves.frx) - <?= htmlspecialchars($month . ' ' . $year) ?></title>
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/fontawesome/css/all.min.css">
    <style nonce="<?= CSP_NONCE ?>">
        @page {
            size: A4 portrait;
            margin: 12mm 12mm 12mm 12mm;
        }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            color: #212529;
            background-color: #f8f9fa;
            font-size: 11.5px;
        }
        .print-container {
            max-width: 860px;
            margin: 15px auto;
            background: #fff;
            padding: 30px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.06);
            border-radius: 6px;
        }
        .header-title {
            font-size: 20px;
            font-weight: 800;
            color: #1a237e;
            text-transform: uppercase;
        }
        .report-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
            font-size: 10.5px;
        }
        .report-table th, .report-table td {
            border: 1px solid #dee2e6;
            padding: 5px 6px;
        }
        .report-table th {
            background-color: #f1f3f5;
            font-weight: 700;
            text-transform: uppercase;
            text-align: center;
        }
        .sig-row {
            margin-top: 40px;
            display: flex;
            justify-content: space-between;
            page-break-inside: avoid;
        }
        .sig-box {
            width: 180px;
            text-align: center;
            border-top: 1px solid #495057;
            padding-top: 6px;
            font-size: 11px;
            font-weight: 600;
        }
        @media print {
            body {
                background-color: #fff;
                margin: 0;
            }
            .print-container {
                box-shadow: none;
                padding: 0;
                margin: 0 auto;
                max-width: 100%;
            }
            .no-print {
                display: none !important;
            }
        }
    </style>
</head>
<body>

<div class="container text-end my-3 no-print">
    <button type="button" class="btn btn-primary rounded-pill px-4 shadow-sm btn-print-action" id="btnPrintReport">
        <i class="fas fa-print me-1"></i>Print Ledger
    </button>
    <button type="button" class="btn btn-light rounded-pill px-3 ms-2 btn-close-action" id="btnCloseReport">
        Close
    </button>
</div>

<div class="print-container">
    <!-- Header -->
    <div class="text-center border-bottom pb-3 mb-3">
        <div class="header-title"><?= htmlspecialchars($institutionName) ?></div>
        <?php if (!empty($institutionAddress)): ?>
            <div class="text-muted small"><?= htmlspecialchars($institutionAddress) ?></div>
        <?php endif; ?>
        <h5 class="fw-bold mt-2 mb-0 text-dark">Staff Leave &amp; Attendance Deductions Register</h5>
        <div class="text-muted small">Cycle: <strong><?= htmlspecialchars($month . ' ' . $year) ?></strong> | FoxPro Parity: <code>leaves.frx / leave_loan_100.scx</code></div>
    </div>

    <!-- Table -->
    <table class="report-table">
        <thead>
            <tr>
                <th style="width: 4%;">Sr.</th>
                <th style="width: 22%;" class="text-start">Staff Member</th>
                <th style="width: 8%;">Shift M</th>
                <th style="width: 8%;">Shift E</th>
                <th style="width: 8%;">Casual</th>
                <th style="width: 8%;">Medical</th>
                <th style="width: 8%;">Absent</th>
                <th style="width: 8%;">Late Join</th>
                <th style="width: 10%;">Unpaid Days</th>
                <th style="width: 16%;" class="text-end">Deduction (<?= $currency ?>)</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($adjustments)): ?>
                <tr>
                    <td colspan="10" class="text-center py-4 text-muted">No leave or attendance adjustments recorded for this cycle.</td>
                </tr>
            <?php else: ?>
                <?php
                $sr = 1;
                $totUnpaid = 0;
                $totDeduction = 0;
                foreach ($adjustments as $adj):
                    $totUnpaid += (float)$adj['excess_leave_days'];
                    $totDeduction += (float)($adj['manual_excess_leave_deduction'] ?? 0);
                ?>
                    <tr>
                        <td class="text-center"><?= $sr++ ?></td>
                        <td>
                            <strong><?= htmlspecialchars($adj['staff_name']) ?></strong>
                            <div class="text-muted" style="font-size: 9px;"><?= htmlspecialchars($adj['role'] ?? '') ?></div>
                        </td>
                        <td class="text-center"><?= (float)($adj['morning_excess_days'] ?? 0) ?></td>
                        <td class="text-center"><?= (float)($adj['evening_excess_days'] ?? 0) ?></td>
                        <td class="text-center"><?= (float)($adj['casual_leave_days'] ?? 0) ?></td>
                        <td class="text-center"><?= (float)($adj['medical_leave_days'] ?? 0) ?></td>
                        <td class="text-center text-danger"><?= (float)($adj['absent_days'] ?? 0) ?></td>
                        <td class="text-center text-warning fw-bold"><?= (int)($adj['late_joining_days'] ?? 0) ?></td>
                        <td class="text-center fw-bold"><?= (float)$adj['excess_leave_days'] ?></td>
                        <td class="text-end text-danger fw-bold">
                            <?= $adj['manual_excess_leave_deduction'] !== null ? number_format((float)$adj['manual_excess_leave_deduction'], 2) : '<span class="text-muted fw-normal">Per-day auto</span>' ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
        <tfoot>
            <tr class="fw-bold bg-light">
                <td colspan="8" class="text-end">CYCLE TOTALS:</td>
                <td class="text-center"><?= !empty($adjustments) ? number_format($totUnpaid, 1) : '0.0' ?> d</td>
                <td class="text-end text-danger"><?= !empty($adjustments) && $totDeduction > 0 ? number_format($totDeduction, 2) : '-' ?></td>
            </tr>
        </tfoot>
    </table>

    <!-- Signatures -->
    <div class="sig-row">
        <div class="sig-box">Attendance In-Charge</div>
        <div class="sig-box">Payroll Accountant</div>
        <div class="sig-box">Principal / Head of Institution</div>
    </div>
</div>

<script nonce="<?= CSP_NONCE ?>">
document.addEventListener('DOMContentLoaded', function () {
    var printBtn = document.getElementById('btnPrintReport');
    var closeBtn = document.getElementById('btnCloseReport');
    if (printBtn) {
        printBtn.addEventListener('click', function () { window.print(); });
    }
    if (closeBtn) {
        closeBtn.addEventListener('click', function () { window.close(); });
    }
});
</script>
</body>
</html>
