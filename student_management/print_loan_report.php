<?php
/**
 * ScholarAIMS - Staff Loan Balances Report Controller & Presentation
 * Parity: FoxPro loan_bal.frx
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
$loanReport = $payrollService->getLoanBalanceReport($institution_id);

$summary = $loanReport['summary'];
$accounts = $loanReport['accounts'];

$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$institutionName = trim((string)($institution['institution_name'] ?? 'ScholarAIMS'));
$institutionAddress = trim((string)($institution['address'] ?? ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Staff Loan Balances Report (loan_bal.frx) - <?= htmlspecialchars($institutionName) ?></title>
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
            font-size: 11px;
        }
        .report-table th, .report-table td {
            border: 1px solid #dee2e6;
            padding: 6px 8px;
        }
        .report-table th {
            background-color: #f1f3f5;
            font-weight: 700;
            text-transform: uppercase;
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
        <i class="fas fa-print me-1"></i>Print Report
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
        <h5 class="fw-bold mt-2 mb-0 text-dark">Staff Loan Balances &amp; Recoveries Register</h5>
        <div class="text-muted small">FoxPro Parity: <code>loan_bal.frx</code> | As of: <?= htmlspecialchars(formatDisplayDate('now'), ENT_QUOTES, 'UTF-8') ?></div>
    </div>

    <!-- Summary KPIs -->
    <div class="row g-2 mb-3">
        <div class="col-4">
            <div class="p-2 border rounded bg-light text-center">
                <div class="text-muted small text-uppercase">Total Principal Disbursed</div>
                <div class="fw-bold fs-6"><?= $currency ?> <?= number_format((float)$summary['total_principal'], 2) ?></div>
            </div>
        </div>
        <div class="col-4">
            <div class="p-2 border rounded bg-light text-center">
                <div class="text-muted small text-uppercase">Recovered to Date</div>
                <div class="fw-bold fs-6 text-success"><?= $currency ?> <?= number_format((float)$summary['total_recovered'], 2) ?></div>
            </div>
        </div>
        <div class="col-4">
            <div class="p-2 border rounded bg-light text-center">
                <div class="text-muted small text-uppercase">Outstanding Balance</div>
                <div class="fw-bold fs-6 text-danger"><?= $currency ?> <?= number_format((float)$summary['total_outstanding'], 2) ?></div>
            </div>
        </div>
    </div>

    <!-- Table -->
    <table class="report-table">
        <thead>
            <tr>
                <th style="width: 5%;">Sr.</th>
                <th style="width: 12%;">Loan Ref</th>
                <th style="width: 25%;">Staff Member &amp; Dept</th>
                <th style="width: 12%;">Issued Date</th>
                <th style="width: 13%;" class="text-end">Principal</th>
                <th style="width: 11%;" class="text-end">Inst.</th>
                <th style="width: 11%;" class="text-end">Recovered</th>
                <th style="width: 11%;" class="text-end">Balance</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($accounts)): ?>
                <tr>
                    <td colspan="8" class="text-center py-4 text-muted">No staff loan accounts recorded.</td>
                </tr>
            <?php else: ?>
                <?php $sr = 1; foreach ($accounts as $acc): ?>
                    <tr>
                        <td class="text-center"><?= $sr++ ?></td>
                        <td><strong class="font-monospace"><?= htmlspecialchars($acc['loan_reference'] ?: ('LOAN-' . $acc['id'])) ?></strong></td>
                        <td>
                            <strong><?= htmlspecialchars($acc['staff_name']) ?></strong>
                            <div class="text-muted" style="font-size: 9.5px;"><?= htmlspecialchars($acc['department'] ?: $acc['role']) ?></div>
                        </td>
                        <td><?= htmlspecialchars(formatDisplayDate($acc['issued_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="text-end"><?= number_format((float)$acc['principal_amount'], 2) ?></td>
                        <td class="text-end"><?= number_format((float)$acc['monthly_installment'], 2) ?></td>
                        <td class="text-end text-success"><?= number_format((float)$acc['total_recovered_amount'], 2) ?></td>
                        <td class="text-end fw-bold text-danger"><?= number_format((float)$acc['outstanding_balance'], 2) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
        <tfoot>
            <tr class="fw-bold bg-light">
                <td colspan="4" class="text-end">TOTALS:</td>
                <td class="text-end"><?= number_format((float)$summary['total_principal'], 2) ?></td>
                <td></td>
                <td class="text-end text-success"><?= number_format((float)$summary['total_recovered'], 2) ?></td>
                <td class="text-end text-danger fs-6"><?= number_format((float)$summary['total_outstanding'], 2) ?></td>
            </tr>
        </tfoot>
    </table>

    <!-- Signatures -->
    <div class="sig-row">
        <div class="sig-box">Loan Accountant</div>
        <div class="sig-box">Internal Auditor</div>
        <div class="sig-box">Principal / Approving Authority</div>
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
