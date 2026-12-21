<?php
/**
 * ScholarAIMS - Print Bank Advice Letter Controller & Presentation
 * Parity: FoxPro bank_letter.frx, bank_letter50.frx, bank_letter60.frx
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

$letterId = (int)($_GET['letter_id'] ?? $_GET['id'] ?? 0);
$runId = (int)($_GET['run_id'] ?? 0);

$letterData = null;
try {
    if ($letterId > 0) {
        $letterData = $payrollService->getBankLetterPrintData($institution_id, $letterId);
    } elseif ($runId > 0) {
        $letters = $payrollService->getBankLetters($institution_id, $runId);
        if (!empty($letters)) {
            $letterData = $payrollService->getBankLetterPrintData($institution_id, (int)$letters[0]['id']);
        }
    }
} catch (InvalidArgumentException $e) {
    $letterData = null;
}

if (!$letterData || empty($letterData['letter'])) {
    http_response_code(404);
    die("Bank advice letter not found or not linked to this institution.");
}

$letter = $letterData['letter'];
$items = $letterData['items'];
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$institutionName = trim((string)($institution['institution_name'] ?? 'ScholarAIMS'));
$institutionAddress = trim((string)($institution['address'] ?? ''));
$institutionPhone = trim((string)($institution['phone'] ?? ''));

$totalInWords = $payrollService->numberToWords((float)$letter['total_amount']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Bank Advice Letter - <?= htmlspecialchars($letter['letter_no']) ?></title>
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
            font-size: 13px;
        }
        .print-container {
            max-width: 820px;
            margin: 20px auto;
            background: #fff;
            padding: 40px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            border-radius: 8px;
        }
        .letterhead-title {
            font-size: 22px;
            font-weight: 800;
            color: #1a237e;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .meta-line {
            line-height: 1.6;
        }
        .letter-body {
            line-height: 1.7;
            text-align: justify;
        }
        .schedule-table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
            font-size: 12px;
        }
        .schedule-table th {
            background-color: #f1f3f5;
            border: 1px solid #dee2e6;
            padding: 8px 10px;
            font-weight: 700;
            color: #343a40;
            text-transform: uppercase;
        }
        .schedule-table td {
            border: 1px solid #dee2e6;
            padding: 8px 10px;
        }
        .signature-section {
            margin-top: 50px;
            display: flex;
            justify-content: space-between;
            page-break-inside: avoid;
        }
        .sig-block {
            width: 200px;
            text-align: center;
            border-top: 1px solid #495057;
            padding-top: 8px;
            font-weight: 600;
            font-size: 12px;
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
        <i class="fas fa-print me-1"></i>Print Bank Letter
    </button>
    <button type="button" class="btn btn-light rounded-pill px-3 ms-2 btn-close-action" id="btnCloseReport">
        Close
    </button>
</div>

<div class="print-container">
    <!-- Letterhead -->
    <div class="text-center border-bottom pb-3 mb-4">
        <div class="letterhead-title"><?= htmlspecialchars($institutionName) ?></div>
        <?php if (!empty($institutionAddress)): ?>
            <div class="text-muted small"><?= htmlspecialchars($institutionAddress) ?></div>
        <?php endif; ?>
        <?php if (!empty($institutionPhone)): ?>
            <div class="text-muted small">Phone: <?= htmlspecialchars($institutionPhone) ?></div>
        <?php endif; ?>
    </div>

    <!-- Letter Meta -->
    <div class="d-flex justify-content-between meta-line mb-4">
        <div>
            <strong>Ref No:</strong> <?= htmlspecialchars($letter['letter_no']) ?>
        </div>
        <div>
            <strong>Date:</strong> <?= htmlspecialchars(formatDisplayDate($letter['letter_date'] ?? null), ENT_QUOTES, 'UTF-8') ?>
        </div>
    </div>

    <!-- Addressee -->
    <div class="mb-4 meta-line">
        <div>To,</div>
        <div class="fw-bold">The Branch Manager,</div>
        <div><?= htmlspecialchars($letter['bank_name']) ?></div>
        <?php if (!empty($letter['branch_name'])): ?>
            <div><?= htmlspecialchars($letter['branch_name']) ?></div>
        <?php endif; ?>
    </div>

    <!-- Subject -->
    <div class="mb-4">
        <strong>Subject: <u>SALARY DISBURSEMENT FOR THE MONTH OF <?= strtoupper(htmlspecialchars($letter['payroll_month'] . ' ' . $letter['payroll_year'])) ?></u></strong>
    </div>

    <!-- Body Text -->
    <div class="letter-body mb-4">
        <p>Dear Sir/Madam,</p>
        <p>
            Please find enclosed our Cheque No. <strong><?= !empty($letter['cheque_no']) ? htmlspecialchars($letter['cheque_no']) : '___________________' ?></strong>
            <?php if (!empty($letter['cheque_date'])): ?>
                dated <strong><?= htmlspecialchars(formatDisplayDate($letter['cheque_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></strong>
            <?php endif; ?>
            amounting to <strong><?= $currency ?> <?= number_format((float)$letter['total_amount'], 2) ?></strong>
            (<em><?= htmlspecialchars($totalInWords) ?></em>) drawn on our institution account
            <strong><?= !empty($letter['account_no']) ? htmlspecialchars($letter['account_no']) : '___________________' ?></strong>.
        </p>
        <p>
            You are kindly requested to debit the aforementioned amount from our account and credit the net salary amounts into the respective bank accounts of our staff members as detailed in the attached schedule below:
        </p>
    </div>

    <!-- Staff Account Schedule Table (bank_letter.frx parity) -->
    <table class="schedule-table">
        <thead>
            <tr>
                <th style="width: 5%;">Sr.</th>
                <th style="width: 15%;">Emp Code</th>
                <th style="width: 25%;">Staff Name</th>
                <th style="width: 20%;">CNIC No</th>
                <th style="width: 20%;">Bank Account No</th>
                <th style="width: 15%;" class="text-end">Amount (<?= $currency ?>)</th>
            </tr>
        </thead>
        <tbody>
            <?php $sr = 1; foreach ($items as $item): ?>
                <tr>
                    <td class="text-center"><?= $sr++ ?></td>
                    <td><?= htmlspecialchars($item['employee_code'] ?: ('EMP-' . $item['staff_id'])) ?></td>
                    <td>
                        <strong><?= htmlspecialchars($item['staff_name']) ?></strong>
                        <div class="text-muted" style="font-size: 10px;"><?= htmlspecialchars($item['designation'] ?: 'Staff') ?></div>
                    </td>
                    <td><?= htmlspecialchars($item['cnic_no'] ?: '-') ?></td>
                    <td class="fw-bold font-monospace"><?= htmlspecialchars($item['bank_account_no'] ?: '-') ?></td>
                    <td class="text-end fw-bold"><?= number_format((float)$item['net_salary'], 2) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr class="fw-bold bg-light">
                <td colspan="5" class="text-end">TOTAL SALARY DISBURSEMENT:</td>
                <td class="text-end"><?= $currency ?> <?= number_format((float)$letter['total_amount'], 2) ?></td>
            </tr>
        </tfoot>
    </table>

    <div class="mt-3 letter-body">
        <p>Thanking you in anticipation for your prompt cooperation.</p>
        <p>Yours faithfully,</p>
        <p class="fw-bold">For <?= htmlspecialchars($institutionName) ?></p>
    </div>

    <!-- Signatures -->
    <div class="signature-section">
        <div class="sig-block">
            <?= htmlspecialchars(!empty($letter['signatory_1']) ? $letter['signatory_1'] : ($letter['signatory_title'] ?? 'Prepared By (Accounts)')) ?>
        </div>
        <div class="sig-block">
            <?= htmlspecialchars(!empty($letter['signatory_2']) ? $letter['signatory_2'] : 'Verified By (Bursar / Admin)') ?>
        </div>
        <div class="sig-block">
            Authorized Signatory / Principal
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
