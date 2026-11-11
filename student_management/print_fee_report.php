<?php
/**
 * ScholarAIMS - Print Fee Report Controller & Presentation Shell
 * FoxPro FRX / SCX Legacy Parity Printout (fee_daily.frx, fee_daily_yearwise.frx)
 *
 * Provides A4 portrait print layouts for Daily Cash Collection Register
 * and Challan Register with institution branding, academic year subtotals,
 * cashier audit breakdowns, and verification signature blocks.
 */

ob_start();
require_once('../includes/session_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/security.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/SessionService.php');
require_once('../includes/FeeService.php');

requireLogin($_SERVER['REQUEST_URI'] ?? null, false, null, 'Access Denied');

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$raw_session_id = $institution['active_session_id'] ?? null;
$active_session_id = ($raw_session_id !== null && (int)$raw_session_id > 0) ? (int)$raw_session_id : null;
if (isset($_GET['session_id'])) {
    $reqSess = trim((string)$_GET['session_id']);
    if ($reqSess === 'all' || $reqSess === '-1') {
        $active_session_id = null;
    } elseif ((int)$reqSess > 0) {
        $candidate_sess_id = (int)$reqSess;
        if (SessionService::isValidSession($conn, $institution_id, $candidate_sess_id)) {
            $active_session_id = $candidate_sess_id;
        }
    }
}
$inst_tz = $institution['timezone'] ?? 'Asia/Karachi';

// 1. Validate Role Permissions
$can_view_fee_reports = checkPermission('fee_reports') || checkPermission('finance');
if (!$can_view_fee_reports) {
    http_response_code(403);
    die("Access Denied: Fee Reports permission required.");
}

// 2. Resolve Report Type & Filters
$reportType = trim((string)($_GET['type'] ?? 'daily_cash'));
if (!in_array($reportType, ['daily_cash', 'challans'], true)) {
    $reportType = 'daily_cash';
}

$currSymbol = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$currCode = defined('INST_CURRENCY_CODE') ? INST_CURRENCY_CODE : 'PKR';
$institutionName = trim((string)($institution['institution_name'] ?? 'ScholarAIMS'));
$institutionAddress = trim((string)($institution['address'] ?? ''));
$institutionPhone = trim((string)($institution['phone'] ?? ''));
$logoUrl = '';
foreach (['logo_small_path', 'logo_path'] as $logoKey) {
    $cleanLogoPath = ltrim(str_replace('\\', '/', trim((string)($institution[$logoKey] ?? ''))), '/');
    if ($cleanLogoPath === '') {
        continue;
    }
    $absoluteLogoPath = realpath(__DIR__ . '/../' . $cleanLogoPath);
    $uploadsRoot = realpath(__DIR__ . '/../uploads');
    if ($absoluteLogoPath && $uploadsRoot && str_starts_with($absoluteLogoPath, $uploadsRoot . DIRECTORY_SEPARATOR)) {
        $logoUrl = getAppBaseUrl() . $cleanLogoPath;
        break;
    }
}

$reportTitle = '';
$datePeriodDisplay = '';
$activeFiltersDisplay = [];
$rows = [];
$cashierBreakdown = [];
$yearBreakdown = [];
$summaryTotals = [];

if ($reportType === 'daily_cash') {
    $filters = [
        'date'           => $_GET['daily_date'] ?? '',
        'start_date'     => $_GET['daily_start_date'] ?? '',
        'end_date'       => $_GET['daily_end_date'] ?? '',
        'payment_method' => $_GET['payment_method'] ?? 'all',
        'cashier_id'     => isset($_GET['cashier_id']) && $_GET['cashier_id'] !== '' ? (int)$_GET['cashier_id'] : null,
        'technology_id'  => isset($_GET['daily_technology_id']) ? (int)$_GET['daily_technology_id'] : 0,
        'shift'          => $_GET['daily_shift'] ?? 'all',
        'academic_year'  => $_GET['daily_academic_year'] ?? 'all',
        'search'         => trim($_GET['search'] ?? ''),
    ];

    $reportData = FeeService::getDailyCashCollectionReport($conn, $institution_id, $active_session_id ? (int)$active_session_id : null, $filters, $inst_tz);
    $reportTitle = 'DAILY CASH COLLECTION REGISTER & CASHIER AUDIT';
    $rows = $reportData['rows'] ?? [];
    $cashierBreakdown = $reportData['cashier_breakdown'] ?? [];
    $yearBreakdown = $reportData['year_breakdown'] ?? [];

    $datePeriodDisplay = formatDisplayDate($reportData['target_date'] ?? 'now');
    if (!empty($filters['start_date']) && !empty($filters['end_date']) && $filters['start_date'] !== $filters['end_date']) {
        $datePeriodDisplay = formatDisplayDate($filters['start_date'] ?? null) . ' to ' . formatDisplayDate($filters['end_date'] ?? null);
    }

    if (!empty($filters['payment_method']) && $filters['payment_method'] !== 'all') {
        $activeFiltersDisplay[] = 'Method: ' . ucfirst($filters['payment_method']);
    }
    if (!empty($filters['shift']) && $filters['shift'] !== 'all') {
        $activeFiltersDisplay[] = 'Shift: ' . $filters['shift'];
    }
    if (!empty($filters['academic_year']) && $filters['academic_year'] !== 'all') {
        $activeFiltersDisplay[] = 'Year: ' . $filters['academic_year'] . (is_numeric($filters['academic_year']) ? ' Year' : '');
    }
    if (!empty($filters['search'])) {
        $activeFiltersDisplay[] = 'Search: "' . htmlspecialchars($filters['search'], ENT_QUOTES, 'UTF-8') . '"';
    }

    $summaryTotals = [
        'total_amount' => (float)$reportData['total_collected'],
        'cash_amount'  => (float)$reportData['cash_total'],
        'bank_amount'  => (float)$reportData['bank_total'],
        'count'        => (int)$reportData['transaction_count'],
        'students'     => (int)$reportData['unique_students'],
    ];
} else {
    $filters = [
        'start_date'    => $_GET['challan_start_date'] ?? '',
        'source'        => $_GET['challan_source'] ?? 'all',
        'end_date'      => $_GET['challan_end_date'] ?? '',
        'months'        => $_GET['challan_months'] ?? [],
        'status'        => $_GET['challan_status'] ?? 'all',
        'technology_id' => isset($_GET['challan_technology_id']) ? (int)$_GET['challan_technology_id'] : 0,
        'shift'         => $_GET['challan_shift'] ?? 'all',
        'academic_year' => $_GET['challan_academic_year'] ?? 'all',
        'search'        => trim($_GET['challan_search'] ?? ''),
        'limit'         => 10000,
    ];

    $reportData = FeeService::getChallanRegisterReport($conn, $institution_id, $active_session_id ? (int)$active_session_id : null, $filters, $inst_tz);
    $reportTitle = 'INVOICE & ADMISSION PAYMENTS REPORT';
    $rows = $reportData['rows'] ?? [];

    $selectedMonths = $reportData['filters']['months'] ?? [];
    $datePeriodDisplay = $selectedMonths
        ? 'Issue months: ' . implode(', ', array_map(static fn($month) => DateTimeImmutable::createFromFormat('!Y-m', $month)->format('F Y'), $selectedMonths))
        : formatDisplayDate($reportData['filters']['start_date'] ?? null) . ' to ' . formatDisplayDate($reportData['filters']['end_date'] ?? null);

    if (!empty($filters['status']) && $filters['status'] !== 'all') {
        $activeFiltersDisplay[] = 'Status: ' . ucfirst($filters['status']);
    }
    if (!empty($filters['source']) && $filters['source'] !== 'all') {
        $activeFiltersDisplay[] = 'Source: ' . ($filters['source'] === 'admissions' ? 'Admissions only' : 'Raised invoices only');
    }
    if (!empty($filters['shift']) && $filters['shift'] !== 'all') {
        $activeFiltersDisplay[] = 'Shift: ' . $filters['shift'];
    }
    if (!empty($filters['academic_year']) && $filters['academic_year'] !== 'all') {
        $activeFiltersDisplay[] = 'Year: ' . $filters['academic_year'] . (is_numeric($filters['academic_year']) ? ' Year' : '');
    }
    if (!empty($filters['search'])) {
        $activeFiltersDisplay[] = 'Search: "' . htmlspecialchars($filters['search'], ENT_QUOTES, 'UTF-8') . '"';
    }

    $summaryTotals = [
        'total_amount'       => (float)$reportData['issued_value'],
        'discount_amount'    => (float)$reportData['discount_value'],
        'paid_amount'        => (float)$reportData['paid_value'],
        'outstanding_amount' => (float)$reportData['outstanding_value'],
        'count'              => (int)$reportData['total_challans'],
        'paid_count'         => (int)$reportData['paid_count'],
        'open_count'         => (int)$reportData['open_count'],
    ];
}

$printTimestamp = formatDisplayDateTime('now');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($reportTitle, ENT_QUOTES, 'UTF-8') ?> - <?= htmlspecialchars($institutionName, ENT_QUOTES, 'UTF-8') ?></title>
    <style nonce="<?= CSP_NONCE ?>">
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, Helvetica, sans-serif;
            font-size: 11px;
            color: #111827;
            background: #f1f5f9;
            line-height: 1.35;
        }
        .screen-toolbar {
            max-width: 960px;
            margin: 16px auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 16px;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        }
        .screen-toolbar .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 16px;
            font-size: 13px;
            font-weight: 600;
            border-radius: 6px;
            cursor: pointer;
            text-decoration: none;
            border: 1px solid transparent;
        }
        .btn-print {
            background: #0f172a;
            color: #ffffff;
        }
        .btn-print:hover {
            background: #334155;
        }
        .btn-close-window {
            background: #f8fafc;
            color: #475569;
            border-color: #cbd5e1;
        }
        .btn-close-window:hover {
            background: #e2e8f0;
        }
        .report-page-container {
            width: 100%;
            max-width: 960px;
            margin: 0 auto 32px;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
            padding: 24px 28px;
        }
        .report-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 12px;
            margin-bottom: 12px;
        }
        .header-logo img {
            max-height: 55px;
            max-width: 120px;
            object-fit: contain;
        }
        .header-text {
            text-align: center;
            flex-grow: 1;
        }
        .header-text h1 {
            font-size: 18px;
            font-weight: 800;
            color: #0f172a;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 2px;
        }
        .header-text .inst-sub {
            font-size: 11px;
            color: #475569;
            margin-bottom: 4px;
        }
        .header-text .report-title {
            font-size: 14px;
            font-weight: 700;
            color: #1e293b;
            text-transform: uppercase;
            letter-spacing: 0.25px;
        }
        .meta-strip {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            padding: 6px 10px;
            margin-bottom: 12px;
            font-size: 10.5px;
        }
        .meta-strip strong {
            color: #0f172a;
        }
        .filter-tags {
            font-size: 10px;
            color: #64748b;
            margin-top: 2px;
        }
        .report-table-wrapper {
            overflow-x: auto;
            margin-bottom: 16px;
        }
        table.report-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 10.5px;
        }
        table.report-table th {
            background: #f1f5f9;
            color: #0f172a;
            font-weight: 700;
            text-transform: uppercase;
            font-size: 9.5px;
            letter-spacing: 0.25px;
            padding: 6px 8px;
            border: 1px solid #cbd5e1;
            text-align: left;
        }
        table.report-table td {
            padding: 5px 8px;
            border: 1px solid #e2e8f0;
            color: #1e293b;
            vertical-align: middle;
        }
        table.report-table tr:nth-child(even) {
            background-color: #f8fafc;
        }
        table.report-table .num-col {
            text-align: right;
            font-family: Consolas, Monaco, "Courier New", monospace;
        }
        table.report-table .center-col {
            text-align: center;
        }
        table.report-table tfoot td {
            background: #f1f5f9;
            font-weight: 700;
            border-top: 2px solid #0f172a;
            border-bottom: 2px solid #0f172a;
            padding: 6px 8px;
        }
        .breakdown-section {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
            margin-bottom: 20px;
            font-size: 10.5px;
        }
        .breakdown-box {
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 8px 12px;
            background: #f8fafc;
        }
        .breakdown-box h4 {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            color: #0f172a;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 4px;
            margin-bottom: 6px;
        }
        .breakdown-row {
            display: flex;
            justify-content: space-between;
            padding: 2px 0;
        }
        .signature-block {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            gap: 24px;
            margin-top: 36px;
            padding-top: 28px;
            text-align: center;
        }
        .sig-col {
            border-top: 1px solid #0f172a;
            padding-top: 6px;
            font-weight: 600;
            font-size: 11px;
            color: #1e293b;
            text-transform: uppercase;
        }
        .report-footer {
            margin-top: 24px;
            padding-top: 8px;
            border-top: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            font-size: 9.5px;
            color: #64748b;
        }
        @media print {
            @page {
                size: A4 portrait;
                margin: 8mm 10mm 10mm 10mm;
            }
            body {
                background: #ffffff;
                color: #000000;
                font-size: 10px;
            }
            .screen-toolbar,
            .left-sidebar,
            .app-header,
            .top-loader,
            #page-loader {
                display: none !important;
            }
            #main-wrapper,
            .body-wrapper,
            .app-shell-content,
            .app-shell-module {
                width: 100% !important;
                min-height: 0 !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            .report-page-container {
                width: 100%;
                max-width: 100%;
                margin: 0;
                padding: 0;
                border: none;
                box-shadow: none;
            }
            table.report-table th {
                background-color: #f1f5f9 !important;
                color: #000000 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            table.report-table tr:nth-child(even) {
                background-color: #f9fafb !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .breakdown-box {
                background-color: #f9fafb !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .signature-block {
                page-break-inside: avoid;
                margin-top: 40px;
            }
        }
    </style>
</head>
<body>

    <!-- Screen Toolbar Controls -->
    <div class="screen-toolbar">
        <div>
            <strong><?= htmlspecialchars($institutionName, ENT_QUOTES, 'UTF-8') ?></strong> &bull;
            <span><?= htmlspecialchars($reportTitle, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <div style="display: flex; gap: 8px;">
            <button type="button" class="btn btn-print" id="printReportButton">
                &#128438; Print / Save as PDF
            </button>
            <button type="button" class="btn btn-close-window" id="closeReportButton">
                Close
            </button>
        </div>
    </div>

    <!-- Printable Report Container -->
    <div class="report-page-container">
        <!-- Institution & Report Header -->
        <header class="report-header">
            <?php if (!empty($logoUrl)): ?>
                <div class="header-logo">
                    <img src="<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="Logo">
                </div>
            <?php endif; ?>
            <div class="header-text">
                <h1><?= htmlspecialchars($institutionName, ENT_QUOTES, 'UTF-8') ?></h1>
                <?php if (!empty($institutionAddress) || !empty($institutionPhone)): ?>
                    <div class="inst-sub">
                        <?= htmlspecialchars(implode(' &bull; ', array_filter([$institutionAddress, $institutionPhone])), ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>
                <div class="report-title"><?= htmlspecialchars($reportTitle, ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <?php if (!empty($logoUrl)): ?>
                <div style="width: 60px;"></div>
            <?php endif; ?>
        </header>

        <!-- Meta Strip -->
        <div class="meta-strip">
            <div>
                <strong>Period / Date:</strong> <?= htmlspecialchars($datePeriodDisplay, ENT_QUOTES, 'UTF-8') ?>
                <?php if (!empty($activeFiltersDisplay)): ?>
                    <div class="filter-tags">
                        <strong>Filters:</strong> <?= htmlspecialchars(implode(' | ', $activeFiltersDisplay), ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>
            </div>
            <div style="text-align: right;">
                <strong>Printed On:</strong> <?= htmlspecialchars($printTimestamp, ENT_QUOTES, 'UTF-8') ?><br>
                <span><strong>Total Records:</strong> <?= count($rows) ?></span>
            </div>
        </div>

        <!-- Tabular Report Data -->
        <div class="report-table-wrapper">
            <?php if ($reportType === 'daily_cash'): ?>
                <table class="report-table">
                    <thead>
                        <tr>
                            <th style="width: 4%;">S#</th>
                            <th style="width: 10%;">Roll #</th>
                            <th style="width: 20%;">Student Name</th>
                            <th style="width: 15%;">Technology / Program</th>
                            <th style="width: 9%;">Year</th>
                            <th style="width: 8%;">Shift</th>
                            <th style="width: 14%;">Challan #</th>
                            <th style="width: 9%;">Date</th>
                            <th style="width: 11%; text-align: right;">Amount (<?= htmlspecialchars($currCode, ENT_QUOTES, 'UTF-8') ?>)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?>
                            <tr>
                                <td colspan="9" style="text-align: center; padding: 24px; color: #64748b;">
                                    No collection transactions recorded for this criteria.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php $serialNo = 1; foreach ($rows as $r): ?>
                                <tr>
                                    <td class="center-col"><?= $serialNo++ ?></td>
                                    <td><strong><?= htmlspecialchars($r['roll_no'] ?? 'N/A', ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars($r['student_name'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($r['program_name'] ?? 'General', ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($r['academic_year_label'] ?? $r['class_name'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($r['shift'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                                    <td style="font-family: Consolas, Monaco, monospace; font-size: 10px;">
                                        <?= htmlspecialchars($r['challan_number'] ?? $r['consumer_number'] ?? ('INV-' . $r['invoice_id']), ENT_QUOTES, 'UTF-8') ?>
                                        <div style="font-family: Arial, sans-serif; color: #64748b; font-size: 8.5px;"><?= htmlspecialchars($r['payment_source'] ?? 'Other invoice', ENT_QUOTES, 'UTF-8') ?></div>
                                        <?php if (!empty($r['payment_notes'])): ?><div style="font-family: Arial, sans-serif; color: #475569; font-size: 8.5px;"><?= htmlspecialchars($r['payment_notes'], ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars(formatDisplayDate($r['payment_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="num-col"><?= number_format((float)$r['amount'], 2) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                    <?php if (!empty($rows)): ?>
                        <tfoot>
                            <tr>
                                <td colspan="6">
                                    GRAND TOTAL COLLECTION (<?= count($rows) ?> TRANSACTIONS)
                                </td>
                                <td colspan="2" style="text-align: right; font-size: 10px;">
                                    Cash: <strong><?= number_format((float)($summaryTotals['cash_amount'] ?? 0), 2) ?></strong> | Bank: <strong><?= number_format((float)($summaryTotals['bank_amount'] ?? 0), 2) ?></strong>
                                </td>
                                <td class="num-col" style="font-size: 11.5px; font-weight: 800;">
                                    <?= number_format((float)($summaryTotals['total_amount'] ?? 0), 2) ?>
                                </td>
                            </tr>
                        </tfoot>
                    <?php endif; ?>
                </table>

            <?php else: ?>
                <!-- Challan Register Table -->
                <table class="report-table">
                    <thead>
                        <tr>
                            <th style="width: 4%;">S#</th>
                            <th style="width: 14%;">Challan #</th>
                            <th style="width: 10%;">Roll #</th>
                            <th style="width: 18%;">Student Name</th>
                            <th style="width: 14%;">Program / Year</th>
                            <th style="width: 8%;">Issue Date</th>
                            <th style="width: 8%;">Due Date</th>
                            <th style="width: 8%; text-align: center;">Status</th>
                            <th style="width: 8%; text-align: right;">Total</th>
                            <th style="width: 8%; text-align: right;">Paid</th>
                            <th style="width: 8%; text-align: right;">Balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?>
                            <tr>
                                <td colspan="11" style="text-align: center; padding: 24px; color: #64748b;">
                                    No challans found for this criteria.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php $serialNo = 1; foreach ($rows as $r): ?>
                                <tr>
                                    <td class="center-col"><?= $serialNo++ ?></td>
                                    <td style="font-family: Consolas, Monaco, monospace; font-size: 10px;">
                                        <?= htmlspecialchars($r['challan_number'] ?? $r['consumer_number'] ?? ('INV-' . $r['invoice_id']), ENT_QUOTES, 'UTF-8') ?><br>
                                        <span style="color: #64748b;"><?= htmlspecialchars($r['source_label'] ?? 'Raised invoice', ENT_QUOTES, 'UTF-8') ?></span>
                                    </td>
                                    <td><strong><?= htmlspecialchars($r['roll_no'] ?? 'N/A', ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars($r['student_name'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <?= htmlspecialchars($r['program_name'] !== 'N/A' ? $r['program_name'] : '', ENT_QUOTES, 'UTF-8') ?>
                                        <span style="color: #64748b;">(<?= htmlspecialchars($r['academic_year_label'] ?? $r['class_name'] ?? '—', ENT_QUOTES, 'UTF-8') ?>)</span>
                                    </td>
                                    <td><?= htmlspecialchars(formatDisplayDate($r['issue_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars(formatDisplayDate($r['due_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="center-col" style="font-size: 9.5px; font-weight: 700; text-transform: uppercase;">
                                        <?= htmlspecialchars($r['status'] ?? 'unpaid', ENT_QUOTES, 'UTF-8') ?>
                                    </td>
                                    <td class="num-col"><?= number_format((float)$r['total_amount'], 2) ?></td>
                                    <td class="num-col"><?= number_format((float)$r['paid_amount'], 2) ?></td>
                                    <td class="num-col" style="font-weight: 700;"><?= number_format((float)$r['balance'], 2) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                    <?php if (!empty($rows)): ?>
                        <tfoot>
                            <tr>
                                <td colspan="7">
                                    TOTAL CHALLANS ISSUED: <?= (int)($summaryTotals['count'] ?? 0) ?> (<?= (int)($summaryTotals['paid_count'] ?? 0) ?> Paid / <?= (int)($summaryTotals['open_count'] ?? 0) ?> Open)
                                </td>
                                <td style="text-align: right; font-size: 10px;">Totals</td>
                                <td class="num-col"><?= number_format((float)($summaryTotals['total_amount'] ?? 0), 2) ?></td>
                                <td class="num-col"><?= number_format((float)($summaryTotals['paid_amount'] ?? 0), 2) ?></td>
                                <td class="num-col" style="font-weight: 800;"><?= number_format((float)($summaryTotals['outstanding_amount'] ?? 0), 2) ?></td>
                            </tr>
                        </tfoot>
                    <?php endif; ?>
                </table>
            <?php endif; ?>
        </div>

        <?php if ($reportType === 'challans' && !empty($reportData['monthly_summary'])): ?>
            <h3 style="font-size: 12px; margin: 16px 0 6px;">Issue month summary</h3>
            <table class="report-table">
                <thead><tr><th>Month</th><th class="num-col">Charges</th><th class="num-col">Paid in full</th><th class="num-col">Issued</th><th class="num-col">Paid</th><th class="num-col">Outstanding</th></tr></thead>
                <tbody>
                <?php foreach ($reportData['monthly_summary'] as $monthRow): ?>
                    <tr><td><?= htmlspecialchars(DateTimeImmutable::createFromFormat('!Y-m', $monthRow['issue_month'])->format('F Y'), ENT_QUOTES, 'UTF-8') ?></td><td class="num-col"><?= (int)$monthRow['invoice_count'] ?></td><td class="num-col"><?= (int)$monthRow['paid_count'] ?></td><td class="num-col"><?= number_format((float)$monthRow['issued_value'], 2) ?></td><td class="num-col"><?= number_format((float)$monthRow['paid_value'], 2) ?></td><td class="num-col"><?= number_format((float)$monthRow['outstanding_value'], 2) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p style="font-size: 9px; margin-top: 5px;">Payments reflect the current ledger when this report was generated.</p>
        <?php endif; ?>

        <!-- Subtotals & Breakdown (FoxPro FRX Parity) -->
        <?php if ($reportType === 'daily_cash' && (!empty($yearBreakdown) || !empty($cashierBreakdown))): ?>
            <div class="breakdown-section">
                <?php if (!empty($yearBreakdown)): ?>
                    <div class="breakdown-box">
                        <h4>Academic Year Subtotals (FoxPro Parity)</h4>
                        <?php foreach ($yearBreakdown as $yb): ?>
                            <div class="breakdown-row">
                                <span><strong><?= htmlspecialchars($yb['year_label'], ENT_QUOTES, 'UTF-8') ?></strong> (<?= (int)$yb['count'] ?> receipts):</span>
                                <span class="num-col"><?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$yb['total_amount'], 2) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($cashierBreakdown)): ?>
                    <div class="breakdown-box">
                        <h4>Cashier / Operator Audit Breakdown</h4>
                        <?php foreach ($cashierBreakdown as $cb): ?>
                            <div class="breakdown-row">
                                <span><strong><?= htmlspecialchars($cb['cashier_name'], ENT_QUOTES, 'UTF-8') ?></strong> (<?= (int)$cb['count'] ?> txns):</span>
                                <span class="num-col"><?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$cb['total_amount'], 2) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Audit Signature Blocks -->
        <div class="signature-block">
            <div class="sig-col">
                Prepared By (Cashier / Operator)
            </div>
            <div class="sig-col">
                Checked By (Accountant / Incharge)
            </div>
            <div class="sig-col">
                Authorized Officer (Principal / Director)
            </div>
        </div>

        <!-- Document Footer -->
        <footer class="report-footer">
            <span>ScholarAIMS ERP &bull; Official Accounts Register &bull; Strictly Confidential</span>
            <span>Printed on <?= htmlspecialchars($printTimestamp, ENT_QUOTES, 'UTF-8') ?> &bull; System Generated</span>
        </footer>
    </div>

    <script nonce="<?= CSP_NONCE ?>">
        document.getElementById('printReportButton').addEventListener('click', function () {
            window.print();
        });
        document.getElementById('closeReportButton').addEventListener('click', function () {
            window.close();
        });
    </script>

</body>
</html>
<?php
ob_end_flush();
