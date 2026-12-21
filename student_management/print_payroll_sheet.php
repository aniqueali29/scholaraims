<?php
/**
 * ScholarAIMS - Comprehensive Printable Payroll Sheets Controller & Presentation
 * Parity: FoxPro salary50.frx (Master), salary50_pf.frx (PF), salary60.frx (Bank),
 *         salary71.frx (Cash Register), salary72.frx (Cheque Register)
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

$can_manage_payroll = checkPermission('payroll') && checkPermission('payroll_export');
if (!$can_manage_payroll) {
    http_response_code(403);
    die("Access Denied: Payroll and payroll export permissions required.");
}

$payrollService = new PayrollService($conn, (int)($_SESSION['user_id'] ?? 0));

$runId = (int)($_GET['run_id'] ?? 0);
$type = trim((string)($_GET['type'] ?? 'master'));
if (!in_array($type, ['master', 'pf', 'bank', 'cash', 'cheque'], true)) {
    $type = 'master';
}

if ($runId <= 0) {
    http_response_code(400);
    die("Valid payroll cycle (run_id) is required.");
}

$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$institutionName = trim((string)($institution['institution_name'] ?? 'ScholarAIMS'));
$institutionAddress = trim((string)($institution['address'] ?? ''));

$sheetData = [];
$sheetTitle = '';
$legacyFrx = '';

try {
    switch ($type) {
        case 'pf':
            $sheetData = $payrollService->getMonthlyPfSchedule($institution_id, $runId);
            $sheetTitle = 'Provident Fund Contribution Schedule';
            $legacyFrx = 'salary50_pf.frx';
            break;
        case 'bank':
            $sheetData = $payrollService->getBankDirectCreditSheet($institution_id, $runId);
            $sheetTitle = 'Bank Transfer & Direct Credit Advice Register';
            $legacyFrx = 'salary60.frx';
            break;
        case 'cash':
            $sheetData = $payrollService->getCashPaymentSheet($institution_id, $runId);
            $sheetTitle = 'Cash Salary Disbursement & Receipt Register';
            $legacyFrx = 'salary71.frx';
            break;
        case 'cheque':
            $sheetData = $payrollService->getChequePaymentSheet($institution_id, $runId);
            $sheetTitle = 'Cheque Salary Disbursement Register';
            $legacyFrx = 'salary72.frx';
            break;
        case 'master':
        default:
            $sheetData = $payrollService->getMonthlyPayrollMasterSheet($institution_id, $runId);
            $sheetTitle = 'Master Monthly Payroll Register';
            $legacyFrx = 'salary50.frx';
            break;
    }
} catch (InvalidArgumentException $e) {
    $sheetData = [];
}

if (empty($sheetData['run'])) {
    http_response_code(404);
    die("Payroll cycle not found or does not belong to this institution.");
}

$run = $sheetData['run'];
$items = $sheetData['items'] ?? ($sheetData['schedule_items'] ?? []);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($sheetTitle) ?> - <?= htmlspecialchars($run['payroll_month'] . ' ' . $run['payroll_year']) ?></title>
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/fontawesome/css/all.min.css">
    <style nonce="<?= CSP_NONCE ?>">
        @page {
            size: A4 landscape;
            margin: 10mm 10mm 10mm 10mm;
        }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            color: #212529;
            background-color: #f8f9fa;
            font-size: 11px;
        }
        .print-container {
            max-width: 1120px;
            margin: 15px auto;
            background: #fff;
            padding: 25px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.06);
            border-radius: 6px;
        }
        .header-title {
            font-size: 20px;
            font-weight: 800;
            color: #1a237e;
            text-transform: uppercase;
        }
        .sheet-sub {
            font-size: 14px;
            font-weight: 700;
            color: #333;
        }
        .report-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
            font-size: 10px;
        }
        .report-table th {
            background-color: #e9ecef;
            border: 1px solid #ced4da;
            padding: 6px 4px;
            text-transform: uppercase;
            font-weight: 700;
            text-align: center;
        }
        .report-table td {
            border: 1px solid #dee2e6;
            padding: 5px 4px;
            vertical-align: middle;
        }
        .report-table tfoot td {
            background-color: #f1f3f5;
            font-weight: 700;
            border-top: 2px solid #6c757d;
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
    <div class="btn-group me-2">
        <a href="print_payroll_sheet.php?type=master&run_id=<?= $runId ?>" class="btn btn-sm <?= $type == 'master' ? 'btn-primary' : 'btn-outline-primary' ?>">Master Sheet (salary50)</a>
        <a href="print_payroll_sheet.php?type=pf&run_id=<?= $runId ?>" class="btn btn-sm <?= $type == 'pf' ? 'btn-primary' : 'btn-outline-primary' ?>">PF Schedule (salary50_pf)</a>
        <a href="print_payroll_sheet.php?type=bank&run_id=<?= $runId ?>" class="btn btn-sm <?= $type == 'bank' ? 'btn-primary' : 'btn-outline-primary' ?>">Bank Advice (salary60)</a>
        <a href="print_payroll_sheet.php?type=cash&run_id=<?= $runId ?>" class="btn btn-sm <?= $type == 'cash' ? 'btn-primary' : 'btn-outline-primary' ?>">Cash Register (salary71)</a>
        <a href="print_payroll_sheet.php?type=cheque&run_id=<?= $runId ?>" class="btn btn-sm <?= $type == 'cheque' ? 'btn-primary' : 'btn-outline-primary' ?>">Cheque Register (salary72)</a>
    </div>
    <button type="button" class="btn btn-sm btn-dark rounded-pill px-3 btn-print-action" id="btnPrintReport">
        <i class="fas fa-print me-1"></i>Print
    </button>
    <button type="button" class="btn btn-sm btn-light rounded-pill px-3 ms-1 btn-close-action" id="btnCloseReport">
        Close
    </button>
</div>

<div class="print-container">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-3">
        <div>
            <div class="header-title"><?= htmlspecialchars($institutionName) ?></div>
            <div class="sheet-sub"><?= htmlspecialchars($sheetTitle) ?></div>
            <div class="text-muted small">Cycle: <strong><?= htmlspecialchars($run['payroll_month'] . ' ' . $run['payroll_year']) ?></strong> | Status: <?= strtoupper($run['status']) ?> | FoxPro Parity: <code><?= htmlspecialchars($legacyFrx) ?></code></div>
        </div>
        <div class="text-end text-muted small">
            <div>Printed: <?= htmlspecialchars(formatDisplayDateTime('now'), ENT_QUOTES, 'UTF-8') ?></div>
            <div>Staff Count: <strong><?= count($items) ?></strong></div>
            <div>Currency: <strong><?= $currency ?></strong></div>
        </div>
    </div>

    <!-- FORMAT 1: Master Sheet (salary50.frx) -->
    <?php if ($type === 'master'): ?>
        <table class="report-table">
            <thead>
                <tr>
                    <th style="width: 3%;">Sr.</th>
                    <th style="width: 8%;">Emp Code</th>
                    <th style="width: 14%;">Staff Name &amp; Role</th>
                    <th style="width: 7%;" class="text-end">Basic</th>
                    <th style="width: 7%;" class="text-end">Allowances</th>
                    <th style="width: 8%;" class="text-end">Gross Pay</th>
                    <th style="width: 6%;" class="text-end">Late/Leave</th>
                    <th style="width: 5%;" class="text-end">EOBI</th>
                    <th style="width: 5%;" class="text-end">SESSI</th>
                    <th style="width: 5%;" class="text-end">Tax</th>
                    <th style="width: 5%;" class="text-end">PF (Emp)</th>
                    <th style="width: 5%;" class="text-end">Loan</th>
                    <th style="width: 7%;" class="text-end">Total Ded.</th>
                    <th style="width: 9%;" class="text-end">Net Payable</th>
                    <th style="width: 6%;">Pay Mode</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $sr = 1;
                $totBasic = 0; $totAllow = 0; $totGross = 0;
                $totLeaveDed = 0; $totEobi = 0; $totSessi = 0; $totTax = 0;
                $totPf = 0; $totLoan = 0; $totDed = 0; $totNet = 0;

                foreach ($items as $item):
                    $totBasic += (float)$item['basic_salary'];
                    $totAllow += (float)($item['total_gross'] - $item['basic_salary']);
                    $totGross += (float)$item['total_gross'];
                    $totLeaveDed += ((float)$item['excess_leave_deduction'] + (float)$item['late_joining_deduction']);
                    $totEobi += (float)$item['eobi_employee'];
                    $totSessi += (float)$item['sessi_amount'];
                    $totTax += (float)$item['income_tax'];
                    $totPf += (float)($item['employee_share'] ?? $item['provident_fund']);
                    $totLoan += (float)$item['loan_deduction'];
                    $totDed += (float)$item['total_deductions'];
                    $totNet += (float)$item['net_salary'];
                ?>
                    <tr>
                        <td class="text-center"><?= $sr++ ?></td>
                        <td><?= htmlspecialchars($item['employee_code'] ?: ('EMP-' . $item['staff_id'])) ?></td>
                        <td>
                            <strong><?= htmlspecialchars($item['staff_name']) ?></strong>
                            <div class="text-muted" style="font-size: 9px;"><?= htmlspecialchars($item['designation'] ?: 'Staff') ?></div>
                        </td>
                        <td class="text-end"><?= number_format((float)$item['basic_salary'], 2) ?></td>
                        <td class="text-end"><?= number_format((float)($item['total_gross'] - $item['basic_salary']), 2) ?></td>
                        <td class="text-end fw-bold"><?= number_format((float)$item['total_gross'], 2) ?></td>
                        <td class="text-end text-danger"><?= number_format((float)$item['excess_leave_deduction'] + (float)$item['late_joining_deduction'], 2) ?></td>
                        <td class="text-end"><?= number_format((float)$item['eobi_employee'], 2) ?></td>
                        <td class="text-end"><?= number_format((float)$item['sessi_amount'], 2) ?></td>
                        <td class="text-end"><?= number_format((float)$item['income_tax'], 2) ?></td>
                        <td class="text-end"><?= number_format((float)($item['employee_share'] ?? $item['provident_fund']), 2) ?></td>
                        <td class="text-end"><?= number_format((float)$item['loan_deduction'], 2) ?></td>
                        <td class="text-end text-danger fw-bold"><?= number_format((float)$item['total_deductions'], 2) ?></td>
                        <td class="text-end fw-bold text-dark"><?= number_format((float)$item['net_salary'], 2) ?></td>
                        <td class="text-center"><span class="badge bg-light text-dark border"><?= strtoupper($item['disbursement_mode']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" class="text-end">CYCLE TOTALS:</td>
                    <td class="text-end"><?= number_format($totBasic, 2) ?></td>
                    <td class="text-end"><?= number_format($totAllow, 2) ?></td>
                    <td class="text-end"><?= number_format($totGross, 2) ?></td>
                    <td class="text-end text-danger"><?= number_format($totLeaveDed, 2) ?></td>
                    <td class="text-end"><?= number_format($totEobi, 2) ?></td>
                    <td class="text-end"><?= number_format($totSessi, 2) ?></td>
                    <td class="text-end"><?= number_format($totTax, 2) ?></td>
                    <td class="text-end"><?= number_format($totPf, 2) ?></td>
                    <td class="text-end"><?= number_format($totLoan, 2) ?></td>
                    <td class="text-end text-danger"><?= number_format($totDed, 2) ?></td>
                    <td class="text-end text-dark fs-6"><?= number_format($totNet, 2) ?></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>

    <!-- FORMAT 2: Provident Fund Schedule (salary50_pf.frx) -->
    <?php elseif ($type === 'pf'): ?>
        <table class="report-table">
            <thead>
                <tr>
                    <th style="width: 5%;">Sr.</th>
                    <th style="width: 12%;">Emp Code</th>
                    <th style="width: 25%;">Staff Member &amp; Role</th>
                    <th style="width: 15%;" class="text-end">Basic Salary</th>
                    <th style="width: 14%;" class="text-end">Employee Share</th>
                    <th style="width: 14%;" class="text-end">Employer Matching</th>
                    <th style="width: 15%;" class="text-end">Total Remittance</th>
                </tr>
            </thead>
            <tbody>
                <?php $sr = 1; foreach ($items as $item): ?>
                    <tr>
                        <td class="text-center"><?= $sr++ ?></td>
                        <td><?= htmlspecialchars($item['employee_code'] ?: ('EMP-' . $item['staff_id'])) ?></td>
                        <td>
                            <strong><?= htmlspecialchars($item['staff_name']) ?></strong>
                            <div class="text-muted" style="font-size: 9px;"><?= htmlspecialchars($item['designation'] ?: 'Staff') ?></div>
                        </td>
                        <td class="text-end"><?= number_format((float)$item['basic_salary'], 2) ?></td>
                        <td class="text-end text-danger fw-bold"><?= number_format((float)($item['employee_share'] ?? $item['provident_fund']), 2) ?></td>
                        <td class="text-end text-primary fw-bold"><?= number_format((float)$item['employer_share'], 2) ?></td>
                        <td class="text-end text-success fw-bold"><?= number_format((float)$item['total_contribution'], 2) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" class="text-end">TOTAL PF CONTRIBUTIONS:</td>
                    <td class="text-end"><?= number_format((float)(array_sum(array_column($items, 'basic_salary'))), 2) ?></td>
                    <td class="text-end text-danger"><?= number_format((float)($sheetData['total_employee_share'] ?? 0), 2) ?></td>
                    <td class="text-end text-primary"><?= number_format((float)($sheetData['total_employer_share'] ?? 0), 2) ?></td>
                    <td class="text-end text-success fs-6"><?= number_format((float)($sheetData['grand_total_pf'] ?? 0), 2) ?></td>
                </tr>
            </tfoot>
        </table>

    <!-- FORMAT 3: Bank Direct Credit Schedule (salary60.frx) -->
    <?php elseif ($type === 'bank'): ?>
        <table class="report-table">
            <thead>
                <tr>
                    <th style="width: 5%;">Sr.</th>
                    <th style="width: 12%;">Emp Code</th>
                    <th style="width: 25%;">Account Holder Name</th>
                    <th style="width: 18%;">CNIC No</th>
                    <th style="width: 22%;">Bank &amp; Account No</th>
                    <th style="width: 18%;" class="text-end">Transfer Amount (<?= $currency ?>)</th>
                </tr>
            </thead>
            <tbody>
                <?php $sr = 1; foreach ($items as $item): ?>
                    <tr>
                        <td class="text-center"><?= $sr++ ?></td>
                        <td><?= htmlspecialchars($item['employee_code'] ?: ('EMP-' . $item['staff_id'])) ?></td>
                        <td>
                            <strong><?= htmlspecialchars($item['staff_name']) ?></strong>
                            <div class="text-muted" style="font-size: 9px;"><?= htmlspecialchars($item['designation'] ?: 'Staff') ?></div>
                        </td>
                        <td><?= htmlspecialchars($item['cnic_no'] ?: '-') ?></td>
                        <td>
                            <strong><?= htmlspecialchars($item['bank_account_no'] ?: '-') ?></strong>
                            <div class="text-muted" style="font-size: 9px;"><?= htmlspecialchars($item['bank_name'] ?? '') ?></div>
                        </td>
                        <td class="text-end fw-bold"><?= number_format((float)$item['net_salary'], 2) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5" class="text-end">TOTAL BANK DIRECT CREDIT:</td>
                    <td class="text-end fs-6"><?= $currency ?> <?= number_format((float)($sheetData['total_bank_amount'] ?? 0), 2) ?></td>
                </tr>
            </tfoot>
        </table>

    <!-- FORMAT 4: Cash Salary Disbursement Register (salary71.frx) -->
    <?php elseif ($type === 'cash'): ?>
        <table class="report-table">
            <thead>
                <tr>
                    <th style="width: 5%;">Sr.</th>
                    <th style="width: 12%;">Emp Code</th>
                    <th style="width: 25%;">Staff Name</th>
                    <th style="width: 18%;">Designation &amp; Dept</th>
                    <th style="width: 15%;" class="text-end">Net Cash (<?= $currency ?>)</th>
                    <th style="width: 25%;">Recipient Signature / Thumb Impression</th>
                </tr>
            </thead>
            <tbody>
                <?php $sr = 1; foreach ($items as $item): ?>
                    <tr>
                        <td class="text-center"><?= $sr++ ?></td>
                        <td><?= htmlspecialchars($item['employee_code'] ?: ('EMP-' . $item['staff_id'])) ?></td>
                        <td><strong><?= htmlspecialchars($item['staff_name']) ?></strong></td>
                        <td><?= htmlspecialchars($item['designation'] ?: 'Staff') ?> (<?= htmlspecialchars($item['department'] ?: 'Staff') ?>)</td>
                        <td class="text-end fw-bold"><?= number_format((float)$item['net_salary'], 2) ?></td>
                        <td style="height: 35px; border-bottom: 1px solid #999;">&nbsp;</td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="4" class="text-end">TOTAL CASH DISBURSEMENT:</td>
                    <td class="text-end fs-6"><?= $currency ?> <?= number_format((float)($sheetData['total_cash_amount'] ?? 0), 2) ?></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>

    <!-- FORMAT 5: Cheque Salary Disbursement Register (salary72.frx) -->
    <?php elseif ($type === 'cheque'): ?>
        <table class="report-table">
            <thead>
                <tr>
                    <th style="width: 5%;">Sr.</th>
                    <th style="width: 12%;">Emp Code</th>
                    <th style="width: 23%;">Staff Name</th>
                    <th style="width: 15%;" class="text-end">Net Amount (<?= $currency ?>)</th>
                    <th style="width: 15%;">Cheque No</th>
                    <th style="width: 12%;">Cheque Date</th>
                    <th style="width: 18%;">Receiver's Signature</th>
                </tr>
            </thead>
            <tbody>
                <?php $sr = 1; foreach ($items as $item): ?>
                    <tr>
                        <td class="text-center"><?= $sr++ ?></td>
                        <td><?= htmlspecialchars($item['employee_code'] ?: ('EMP-' . $item['staff_id'])) ?></td>
                        <td><strong><?= htmlspecialchars($item['staff_name']) ?></strong></td>
                        <td class="text-end fw-bold"><?= number_format((float)$item['net_salary'], 2) ?></td>
                        <td style="border-bottom: 1px dashed #aaa;">&nbsp;</td>
                        <td style="border-bottom: 1px dashed #aaa;">&nbsp;</td>
                        <td style="height: 35px; border-bottom: 1px solid #999;">&nbsp;</td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" class="text-end">TOTAL CHEQUE DISBURSEMENT:</td>
                    <td class="text-end fs-6"><?= $currency ?> <?= number_format((float)($sheetData['total_cheque_amount'] ?? 0), 2) ?></td>
                    <td colspan="3"></td>
                </tr>
            </tfoot>
        </table>
    <?php endif; ?>

    <!-- Signature Section -->
    <div class="sig-row">
        <div class="sig-box">Prepared By (Accounts Officer)</div>
        <div class="sig-box">Checked By (Internal Audit)</div>
        <div class="sig-box">Approved By (Bursar / Director)</div>
        <div class="sig-box">Authorized Signature / Principal</div>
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
