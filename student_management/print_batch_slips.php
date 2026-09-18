<?php
/**
 * ScholarAIMS - Batch Printable Salary Slips Controller & Presentation
 * Parity: FoxPro salary_slips.frx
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

$runId = (int)($_GET['run_id'] ?? 0);
$staffId = !empty($_GET['staff_id']) ? (int)$_GET['staff_id'] : null;

if ($runId <= 0) {
    http_response_code(400);
    die("Valid payroll cycle (run_id) is required.");
}

$batchData = $payrollService->getBatchPaySlips($institution_id, $runId, $staffId);
$run = $batchData['run'];
$slips = $batchData['slips'];

if (!$run || empty($slips)) {
    http_response_code(404);
    die("No salary slip records found for this cycle.");
}

$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$institutionName = trim((string)($institution['institution_name'] ?? 'ScholarAIMS'));
$institutionAddress = trim((string)($institution['address'] ?? ''));
$institutionPhone = trim((string)($institution['phone'] ?? ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Salary Slips - <?= htmlspecialchars($run['payroll_month'] . ' ' . $run['payroll_year']) ?></title>
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/fontawesome/css/all.min.css">
    <style nonce="<?= CSP_NONCE ?>">
        @page {
            size: A4 portrait;
            margin: 8mm 8mm 8mm 8mm;
        }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            color: #212529;
            background-color: #f8f9fa;
            font-size: 11px;
        }
        .print-page-wrapper {
            max-width: 800px;
            margin: 10px auto;
        }
        .slip-card {
            background: #fff;
            border: 1px solid #ced4da;
            border-radius: 6px;
            padding: 16px;
            margin-bottom: 20px;
            page-break-inside: avoid;
            box-shadow: 0 2px 6px rgba(0,0,0,0.04);
        }
        .slip-header {
            border-bottom: 2px solid #1a237e;
            padding-bottom: 6px;
            margin-bottom: 10px;
        }
        .slip-title {
            font-size: 16px;
            font-weight: 800;
            color: #1a237e;
            text-transform: uppercase;
        }
        .slip-sub {
            font-size: 12px;
            font-weight: 700;
            color: #495057;
        }
        .slip-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 10.5px;
            margin-bottom: 8px;
        }
        .slip-table th, .slip-table td {
            border: 1px solid #dee2e6;
            padding: 4px 6px;
        }
        .slip-table th {
            background-color: #f8f9fa;
            font-weight: 700;
        }
        .sig-row {
            margin-top: 25px;
            display: flex;
            justify-content: space-between;
        }
        .sig-box {
            width: 140px;
            text-align: center;
            border-top: 1px solid #6c757d;
            padding-top: 4px;
            font-size: 10px;
        }
        .slip-divider {
            border-bottom: 1px dashed #adb5bd;
            margin: 15px 0;
        }
        @media print {
            body {
                background-color: #fff;
                margin: 0;
            }
            .print-page-wrapper {
                max-width: 100%;
                margin: 0;
            }
            .slip-card {
                box-shadow: none;
                border: 1px solid #444;
                margin-bottom: 15mm;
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
        <i class="fas fa-print me-1"></i>Print Slips
    </button>
    <button type="button" class="btn btn-light rounded-pill px-3 ms-2 btn-close-action" id="btnCloseReport">
        Close
    </button>
</div>

<div class="print-page-wrapper">
    <?php foreach ($slips as $slip):
        $item = $slip['item'];
        $adj = $slip['adjustment'];
        $totDed = (float)$item['total_deductions'];
        $netPay = (float)$item['net_salary'];
    ?>
        <div class="slip-card">
            <!-- Header -->
            <div class="slip-header d-flex justify-content-between align-items-center">
                <div>
                    <div class="slip-title"><?= htmlspecialchars($institutionName) ?></div>
                    <div class="slip-sub">SALARY PAY SLIP &mdash; <?= strtoupper(htmlspecialchars($run['payroll_month'] . ' ' . $run['payroll_year'])) ?></div>
                </div>
                <div class="text-end small">
                    <div class="fw-bold text-dark">Ref: <?= htmlspecialchars($item['legacy_employee_code'] ?: ('EMP-' . $item['staff_id'])) ?></div>
                    <div class="text-muted">Pay Mode: <?= strtoupper($item['payment_method']) ?></div>
                </div>
            </div>

            <!-- Staff Info Grid -->
            <div class="row g-2 mb-2 small">
                <div class="col-4">
                    <div><strong>Staff Name:</strong> <?= htmlspecialchars($item['staff_name']) ?></div>
                    <div><strong>Designation:</strong> <?= htmlspecialchars($item['designation'] ?: $item['role']) ?></div>
                </div>
                <div class="col-4">
                    <div><strong>CNIC No:</strong> <?= htmlspecialchars($item['cnic_no'] ?: '-') ?></div>
                    <div><strong>Department:</strong> <?= htmlspecialchars($item['department'] ?: 'Academics') ?></div>
                </div>
                <div class="col-4 text-end">
                    <div><strong>Bank:</strong> <?= htmlspecialchars($item['bank_name'] ?: '-') ?></div>
                    <div><strong>Account #:</strong> <?= htmlspecialchars($item['bank_account_no'] ?: '-') ?></div>
                </div>
            </div>

            <!-- Attendance & Shift Adjustments (FoxPro leave_loan_100 parity) -->
            <?php if ($adj && (!empty($adj['morning_excess_days']) || !empty($adj['evening_excess_days']) || !empty($adj['late_joining_days']) || !empty($adj['excess_leave_days']))): ?>
                <div class="alert alert-light border py-1 px-2 mb-2 small d-flex justify-content-between">
                    <div>
                        <strong>Attendance Summary:</strong>
                        Shift M/E Excess: <em><?= (float)($adj['morning_excess_days'] ?? 0) ?> / <?= (float)($adj['evening_excess_days'] ?? 0) ?> days</em>
                        <?php if (!empty($adj['late_joining_days'])): ?>
                            | Late Join: <em><?= (int)$adj['late_joining_days'] ?> days</em>
                        <?php endif; ?>
                    </div>
                    <div>
                        Unpaid Days: <strong><?= (float)$item['excess_leave_days'] ?></strong>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Dual Columns: Earnings vs Deductions -->
            <div class="row g-3">
                <div class="col-6">
                    <table class="slip-table">
                        <thead>
                            <tr>
                                <th>EARNINGS HEAD</th>
                                <th class="text-end">AMOUNT (<?= $currency ?>)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Basic Salary</td>
                                <td class="text-end"><?= number_format((float)$item['basic_salary'], 2) ?></td>
                            </tr>
                            <tr>
                                <td>House Rent Allowance</td>
                                <td class="text-end"><?= number_format((float)$item['house_rent_allowance'], 2) ?></td>
                            </tr>
                            <tr>
                                <td>Medical Allowance</td>
                                <td class="text-end"><?= number_format((float)$item['medical_allowance'], 2) ?></td>
                            </tr>
                            <tr>
                                <td>Conveyance Allowance</td>
                                <td class="text-end"><?= number_format((float)$item['conveyance_allowance'], 2) ?></td>
                            </tr>
                            <?php if ((float)$item['special_allowance'] > 0): ?>
                                <tr>
                                    <td>Special / Other Allowance</td>
                                    <td class="text-end"><?= number_format((float)$item['special_allowance'], 2) ?></td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                        <tfoot>
                            <tr class="fw-bold bg-light">
                                <td>GROSS EARNINGS:</td>
                                <td class="text-end"><?= number_format((float)$item['gross_salary'], 2) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <div class="col-6">
                    <table class="slip-table">
                        <thead>
                            <tr>
                                <th>DEDUCTIONS HEAD</th>
                                <th class="text-end">AMOUNT (<?= $currency ?>)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ((float)$item['excess_leave_deduction'] > 0): ?>
                                <tr>
                                    <td>Leave / Absence Deduction</td>
                                    <td class="text-end text-danger"><?= number_format((float)$item['excess_leave_deduction'], 2) ?></td>
                                </tr>
                            <?php endif; ?>
                            <?php if ((float)$item['late_joining_deduction'] > 0): ?>
                                <tr>
                                    <td>Late Joining Deduction</td>
                                    <td class="text-end text-danger"><?= number_format((float)$item['late_joining_deduction'], 2) ?></td>
                                </tr>
                            <?php endif; ?>
                            <tr>
                                <td>EOBI Contribution (Employee)</td>
                                <td class="text-end"><?= number_format((float)$item['eobi_employee'], 2) ?></td>
                            </tr>
                            <tr>
                                <td>SESSI Contribution (Employee)</td>
                                <td class="text-end"><?= number_format((float)$item['sessi_employee'], 2) ?></td>
                            </tr>
                            <?php if ((float)$item['income_tax_deduction'] > 0): ?>
                                <tr>
                                    <td>Income Tax (Sec 149)</td>
                                    <td class="text-end text-danger"><?= number_format((float)$item['income_tax_deduction'], 2) ?></td>
                                </tr>
                            <?php endif; ?>
                            <?php if ((float)$item['provident_fund_employee'] > 0): ?>
                                <tr>
                                    <td>Provident Fund (Employee)</td>
                                    <td class="text-end"><?= number_format((float)$item['provident_fund_employee'], 2) ?></td>
                                </tr>
                            <?php endif; ?>
                            <?php if ((float)$item['loan_installment'] > 0): ?>
                                <tr>
                                    <td>Staff Loan Recovery</td>
                                    <td class="text-end"><?= number_format((float)$item['loan_installment'], 2) ?></td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                        <tfoot>
                            <tr class="fw-bold bg-light">
                                <td>TOTAL DEDUCTIONS:</td>
                                <td class="text-end text-danger"><?= number_format($totDed, 2) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <!-- Net Salary Banner -->
            <div class="d-flex justify-content-between align-items-center bg-light p-2 rounded-2 border my-2">
                <div class="fw-bold text-uppercase small text-muted">Net Disbursed Take-Home Salary:</div>
                <div class="fs-5 fw-bold text-dark"><?= $currency ?> <?= number_format($netPay, 2) ?></div>
            </div>

            <!-- Signatures -->
            <div class="sig-row">
                <div class="sig-box">Prepared By (Accounts)</div>
                <div class="sig-box">Verified By (Auditor)</div>
                <div class="sig-box">Employee Signature</div>
            </div>
        </div>
    <?php endforeach; ?>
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
