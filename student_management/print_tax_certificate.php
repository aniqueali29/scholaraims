<?php
/**
 * ScholarAIMS - Statutory Annual Certificate Controller & Presentation
 * Covers:
 *   1. Section 149 Income Tax Ordinance 2001 (Salary Tax Deduction Certificate)
 *   2. EOBI Annual Contribution Certificate
 *   3. SESSI Provincial Social Security Annual Certificate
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

$staffId = (int)($_GET['staff_id'] ?? 0);
$year = (int)($_GET['year'] ?? date('Y'));
$certType = trim((string)($_GET['type'] ?? $_GET['cert_type'] ?? 'tax'));
$periodType = trim((string)($_GET['period_type'] ?? 'fiscal'));

if (!in_array($certType, ['tax', 'eobi', 'sessi'], true)) {
    $certType = 'tax';
}
if (!in_array($periodType, ['calendar', 'fiscal'], true)) {
    $periodType = 'fiscal';
}

if ($staffId <= 0) {
    http_response_code(400);
    die("Staff member (staff_id) is required.");
}

$certData = [];
$certTitle = '';
$statuteHeading = '';

switch ($certType) {
    case 'eobi':
        $certData = $payrollService->getStaffAnnualEobiCertificate($institution_id, $staffId, $year, $periodType);
        $certTitle = 'EOBI Annual Contribution Certificate';
        $statuteHeading = 'Employees\' Old-Age Benefits Act, 1976 (Section 9 & 9B)';
        break;

    case 'sessi':
        $certData = $payrollService->getStaffAnnualSessiCertificate($institution_id, $staffId, $year, $periodType);
        $certTitle = 'SESSI Annual Social Security Certificate';
        $statuteHeading = 'Sindh Employees\' Social Security Act / Provincial Social Security Ordinance';
        break;

    case 'tax':
    default:
        $certData = $payrollService->getStaffAnnualTaxCertificate($institution_id, $staffId, $year, $periodType);
        $certTitle = 'Certificate of Collection or Deduction of Income Tax';
        $statuteHeading = 'Under Section 149 read with Section 164 of the Income Tax Ordinance, 2001 (Rules 42-44)';
        break;
}

if (!$certData || empty($certData['staff'])) {
    http_response_code(404);
    die("Certificate data not found for selected staff and period.");
}

$staff = $certData['staff'];
$months = $certData['monthly_schedule'] ?? [];
$totals = $certData['totals'] ?? [];
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$institutionName = trim((string)($institution['institution_name'] ?? 'ScholarAIMS'));
$institutionAddress = trim((string)($institution['address'] ?? ''));
$institutionPhone = trim((string)($institution['phone'] ?? ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($certTitle) ?> - <?= htmlspecialchars($staff['name']) ?></title>
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/fontawesome/css/all.min.css">
    <style nonce="<?= CSP_NONCE ?>">
        @page {
            size: A4 portrait;
            margin: 15mm 15mm 15mm 15mm;
        }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            color: #212529;
            background-color: #f8f9fa;
            font-size: 12px;
        }
        .cert-container {
            max-width: 820px;
            margin: 20px auto;
            background: #fff;
            padding: 35px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.06);
            border: 2px solid #333;
            border-radius: 4px;
        }
        .cert-title {
            font-size: 18px;
            font-weight: 800;
            color: #1a237e;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .statute-line {
            font-size: 11px;
            font-weight: 600;
            color: #495057;
            font-style: italic;
        }
        .cert-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11px;
            margin-top: 15px;
        }
        .cert-table th, .cert-table td {
            border: 1px solid #dee2e6;
            padding: 5px 8px;
        }
        .cert-table th {
            background-color: #f1f3f5;
            font-weight: 700;
            text-transform: uppercase;
        }
        .cert-declaration {
            margin-top: 25px;
            padding: 12px;
            background: #f8f9fa;
            border: 1px solid #e9ecef;
            border-radius: 4px;
            font-size: 11px;
            line-height: 1.6;
        }
        .sig-section {
            margin-top: 40px;
            display: flex;
            justify-content: space-between;
            page-break-inside: avoid;
        }
        .sig-box {
            width: 220px;
            text-align: center;
            border-top: 1px solid #333;
            padding-top: 6px;
            font-size: 11px;
            font-weight: 600;
        }
        @media print {
            body {
                background-color: #fff;
                margin: 0;
            }
            .cert-container {
                box-shadow: none;
                border: 2px solid #000;
                margin: 0 auto;
                max-width: 100%;
                padding: 20px;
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
        <a href="print_tax_certificate.php?type=tax&staff_id=<?= $staffId ?>&year=<?= $year ?>&period_type=<?= $periodType ?>" class="btn btn-sm <?= $certType == 'tax' ? 'btn-primary' : 'btn-outline-primary' ?>">Income Tax (Sec 149)</a>
        <a href="print_tax_certificate.php?type=eobi&staff_id=<?= $staffId ?>&year=<?= $year ?>&period_type=<?= $periodType ?>" class="btn btn-sm <?= $certType == 'eobi' ? 'btn-primary' : 'btn-outline-primary' ?>">EOBI Certificate</a>
        <a href="print_tax_certificate.php?type=sessi&staff_id=<?= $staffId ?>&year=<?= $year ?>&period_type=<?= $periodType ?>" class="btn btn-sm <?= $certType == 'sessi' ? 'btn-primary' : 'btn-outline-primary' ?>">SESSI Certificate</a>
    </div>
    <button type="button" class="btn btn-sm btn-dark rounded-pill px-3 btn-print-action" id="btnPrintReport">
        <i class="fas fa-print me-1"></i>Print Certificate
    </button>
    <button type="button" class="btn btn-sm btn-light rounded-pill px-3 ms-1 btn-close-action" id="btnCloseReport">
        Close
    </button>
</div>

<div class="cert-container">
    <!-- Letterhead -->
    <div class="text-center border-bottom pb-3 mb-3">
        <h4 class="fw-bold text-uppercase mb-1"><?= htmlspecialchars($institutionName) ?></h4>
        <?php if (!empty($institutionAddress)): ?>
            <div class="text-muted small"><?= htmlspecialchars($institutionAddress) ?></div>
        <?php endif; ?>
        <div class="cert-title mt-2"><?= htmlspecialchars($certTitle) ?></div>
        <div class="statute-line"><?= htmlspecialchars($statuteHeading) ?></div>
        <div class="mt-1 small">
            <strong>Period Covered:</strong> <?= htmlspecialchars($certData['period_label'] ?? ($periodType === 'fiscal' ? "Tax Year $year (01-Jul-" . ($year - 1) . " to 30-Jun-$year)" : "Calendar Year $year")) ?>
        </div>
    </div>

    <!-- Particulars of Employee & Withholding Agent -->
    <div class="row g-3 mb-3">
        <div class="col-6">
            <table class="table table-sm table-borderless mb-0">
                <tr>
                    <td class="text-muted" style="width: 40%;">Employee Name:</td>
                    <td><strong><?= htmlspecialchars($staff['name']) ?></strong></td>
                </tr>
                <tr>
                    <td class="text-muted">Designation:</td>
                    <td><?= htmlspecialchars($staff['designation'] ?: ($staff['role'] ?? 'Staff')) ?></td>
                </tr>
                <tr>
                    <td class="text-muted">CNIC No:</td>
                    <td><strong class="font-monospace"><?= htmlspecialchars($staff['cnic'] ?: 'N/A') ?></strong></td>
                </tr>
                <tr>
                    <td class="text-muted">Employee Code:</td>
                    <td><?= htmlspecialchars($staff['employee_code'] ?: ('EMP-' . $staff['id'])) ?></td>
                </tr>
            </table>
        </div>
        <div class="col-6">
            <table class="table table-sm table-borderless mb-0">
                <tr>
                    <td class="text-muted" style="width: 40%;">Withholding Agent:</td>
                    <td><strong><?= htmlspecialchars($institutionName) ?></strong></td>
                </tr>
                <tr>
                    <td class="text-muted">NTN / Registration:</td>
                    <td><?= htmlspecialchars($institution['ntn_number'] ?? 'N/A') ?></td>
                </tr>
                <tr>
                    <td class="text-muted">EOBI Reg No:</td>
                    <td><?= htmlspecialchars($institution['eobi_registration_no'] ?? 'N/A') ?></td>
                </tr>
                <tr>
                    <td class="text-muted">Date of Issue:</td>
                    <td><?= date('d-M-Y') ?></td>
                </tr>
            </table>
        </div>
    </div>

    <!-- Monthly Breakdown Matrix -->
    <table class="cert-table">
        <thead>
            <tr>
                <th style="width: 5%;">Sr.</th>
                <th style="width: 25%;">Cycle Period</th>
                <th style="width: 20%;" class="text-end">Gross Salary</th>
                <?php if ($certType === 'tax'): ?>
                    <th style="width: 25%;" class="text-end">Taxable Income</th>
                    <th style="width: 25%;" class="text-end">Tax Deducted (Rs.)</th>
                <?php elseif ($certType === 'eobi'): ?>
                    <th style="width: 25%;" class="text-end">Employee EOBI</th>
                    <th style="width: 25%;" class="text-end">Employer EOBI</th>
                <?php elseif ($certType === 'sessi'): ?>
                    <th style="width: 25%;" class="text-end">Employee SESSI</th>
                    <th style="width: 25%;" class="text-end">Employer SESSI</th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <?php $sr = 1; foreach ($months as $m): ?>
                <tr>
                    <td class="text-center"><?= $sr++ ?></td>
                    <td><strong><?= htmlspecialchars($m['payroll_month'] . ' ' . $m['payroll_year']) ?></strong></td>
                    <td class="text-end"><?= number_format((float)($m['gross_salary'] ?? 0), 2) ?></td>
                    <?php if ($certType === 'tax'): ?>
                        <td class="text-end"><?= number_format((float)($m['taxable_income'] ?? $m['gross_salary'] ?? 0), 2) ?></td>
                        <td class="text-end fw-bold text-danger"><?= number_format((float)($m['income_tax'] ?? 0), 2) ?></td>
                    <?php elseif ($certType === 'eobi'): ?>
                        <td class="text-end"><?= number_format((float)($m['eobi_deduction'] ?? 0), 2) ?></td>
                        <td class="text-end"><?= number_format((float)($m['eobi_employer'] ?? 0), 2) ?></td>
                    <?php elseif ($certType === 'sessi'): ?>
                        <td class="text-end"><?= number_format((float)($m['sessi_deduction'] ?? 0), 2) ?></td>
                        <td class="text-end"><?= number_format((float)($m['sessi_employer'] ?? 0), 2) ?></td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr class="fw-bold bg-light">
                <td colspan="2" class="text-end">ANNUAL TOTALS:</td>
                <td class="text-end"><?= number_format((float)($totals['total_gross'] ?? 0), 2) ?></td>
                <?php if ($certType === 'tax'): ?>
                    <td class="text-end"><?= number_format((float)($totals['total_taxable_income'] ?? 0), 2) ?></td>
                    <td class="text-end text-danger fs-6"><?= $currency ?> <?= number_format((float)($totals['total_income_tax'] ?? 0), 2) ?></td>
                <?php elseif ($certType === 'eobi'): ?>
                    <td class="text-end"><?= number_format((float)($totals['total_' . $certType] ?? 0), 2) ?></td>
                    <td class="text-end text-primary fs-6"><?= $currency ?> <?= number_format((float)(array_sum(array_column($months, $certType . '_employer'))), 2) ?></td>
                <?php elseif ($certType === 'sessi'): ?>
                    <td class="text-end"><?= number_format((float)($totals['total_' . $certType] ?? 0), 2) ?></td>
                    <td class="text-end text-primary fs-6"><?= $currency ?> <?= number_format((float)(array_sum(array_column($months, $certType . '_employer'))), 2) ?></td>
                <?php endif; ?>
            </tr>
        </tfoot>
    </table>

    <!-- Statutory Declaration -->
    <div class="cert-declaration">
        <strong>Statutory Declaration:</strong>
        I, in my capacity as the Principal / Authorized Withholding Officer of <u><?= htmlspecialchars($institutionName) ?></u>, do hereby certify that the tax and statutory deductions indicated above have been duly collected/deducted from the salary paid to the employee named herein and remitted to the credit of the Federal Government / Statutory Board per law.
    </div>

    <!-- Signatures -->
    <div class="sig-section">
        <div class="sig-box">
            Accountant / Tax Officer
        </div>
        <div class="sig-box">
            Authorized Signatory &amp; Stamp
        </div>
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
