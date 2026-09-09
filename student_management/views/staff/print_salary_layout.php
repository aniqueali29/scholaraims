<?php
/**
 * ScholarAIMS - Print Salary Slip Presentation Layout Shell
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

$money = static fn($value): string => number_format((float)($value ?? 0), 0);
$text = static fn($value): string => htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
$period = trim((string)($pay['payroll_month'] ?? '') . ' ' . (string)($pay['payroll_year'] ?? ''));
if ($period === '') {
    $period = date('F Y', strtotime((string)($pay['run_date'] ?? $pay['created_at'] ?? 'now')));
}
$status = strtoupper((string)($pay['run_status'] ?? $pay['status'] ?? 'DRAFT'));
$gross = (float)($pay['total_gross'] ?? 0);
$deductions = (float)($pay['total_deductions'] ?? 0);
$net = (float)($pay['net_salary'] ?? 0);
$payments = [
    'Basic Salary' => $pay['basic_salary'] ?? 0,
    'House Rent Allowance' => $pay['house_rent'] ?? 0,
    'Medical Allowance' => $pay['medical_allowance'] ?? 0,
    'Conveyance Allowance' => $pay['conveyance_allowance'] ?? 0,
    'Utility Allowance' => $pay['utility_allowance'] ?? 0,
    'Evening Allowance' => $pay['evening_allowance'] ?? 0,
    'Special Allowance' => $pay['special_allowance'] ?? 0,
    'Arrears / Period Load' => (float)($pay['arrears'] ?? 0) + (float)($pay['period_load'] ?? 0),
    'Bonus' => $pay['bonus'] ?? 0,
];
$recoveries = [
    'EOBI' => $pay['eobi_employee'] ?? 0,
    'Loan / Advances' => $pay['loan_deduction'] ?? 0,
    'Income Tax' => $pay['income_tax'] ?? 0,
    'Excess Leave' => $pay['excess_leave_deduction'] ?? 0,
    'Provident Fund' => $pay['provident_fund'] ?? 0,
    'Other Deduction' => $pay['other_deductions'] ?? 0,
];
$logoUrl = '';
$appRoot = realpath(__DIR__ . '/../../../');
foreach (['voucher_logo_url', 'logo_small_path', 'logo_path'] as $logoField) {
    $rawLogo = trim((string)($pay[$logoField] ?? ''));
    if ($rawLogo === '' || !preg_match('/\.(png|jpe?g|gif|webp|svg)$/i', $rawLogo)) {
        continue;
    }
    $cleanLogo = ltrim(str_replace('\\', '/', $rawLogo), '/');
    $candidate = realpath(($appRoot ?: (__DIR__ . '/../../../')) . DIRECTORY_SEPARATOR . $cleanLogo);
    if ($candidate && $appRoot && str_starts_with($candidate, $appRoot . DIRECTORY_SEPARATOR)) {
        $logoUrl = rtrim($appRootUrl ?? getAppBaseUrl(), '/') . '/' . str_replace('%2F', '/', rawurlencode($cleanLogo));
        break;
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Pay Slip - <?= $text($pay['staff_name'] ?? '') ?></title>
    <base href="<?= $text($portalBaseUrl ?? (getAppBaseUrl() . 'student_management/')) ?>">
    <style nonce="<?= CSP_NONCE ?>">
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef3fb; color: #0f172a; font-family: Arial, Helvetica, sans-serif; font-size: 12px; }
        .toolbar { max-width: 980px; margin: 16px auto 0; text-align: right; }
        .print-btn { border: 0; border-radius: 999px; background: #0d6efd; color: #fff; font-weight: 650; padding: 10px 22px; cursor: pointer; }
        .slip { width: 920px; margin: 16px auto; background: #fff; border: 1px solid #b8c7dc; padding: 8px; box-shadow: 0 18px 45px rgba(15, 23, 42, 0.08); }
        .slip-shell { border: 1px solid #c8d5e8; display: grid; grid-template-columns: 52px 1fr; min-height: 640px; }
        .side-label { background: #eef6ff; color: #0d6efd; border-right: 1px solid #c8d5e8; display: flex; align-items: center; justify-content: center; font-size: 17px; font-weight: 750; letter-spacing: 0; writing-mode: vertical-rl; transform: rotate(180deg); text-align: center; }
        .content { padding: 0 8px 8px; }
        .top { position: relative; border-bottom: 1px solid #d7e1ef; text-align: center; min-height: 94px; padding: 4px 120px 6px; }
        .logo { position: absolute; left: 18px; top: 12px; width: 50px; height: 50px; object-fit: contain; }
        h1 { margin: 0; font-size: 29px; line-height: 1.05; font-weight: 700; letter-spacing: 0; }
        .subtitle { font-size: 15px; font-weight: 700; line-height: 1.25; color: #1e3a8a; }
        .period { font-size: 18px; font-weight: 700; }
        .status { position: absolute; right: 8px; top: 8px; border: 1px solid #b8c7dc; color: #475569; background: #f8fafc; padding: 4px 8px; font-size: 10px; font-weight: 650; }
        .grid { display: grid; grid-template-columns: 1fr 270px; gap: 12px; margin-top: 8px; }
        .box { border: 1px solid #c8d5e8; }
        .box-title { background: #eef4fb; border-bottom: 1px solid #c8d5e8; color: #0f172a; text-align: center; font-weight: 700; padding: 4px; text-transform: uppercase; }
        .employee { padding: 8px 12px; min-height: 150px; }
        .field { display: grid; grid-template-columns: 150px 1fr; gap: 8px; margin: 7px 0; }
        .label { font-weight: 650; text-transform: uppercase; }
        .value { font-weight: 650; color: #0f172a; text-decoration: underline; text-decoration-color: #b8c7dc; text-underline-offset: 2px; }
        .tables { display: grid; grid-template-columns: 1fr 1fr; margin-top: 12px; border: 1px solid #c8d5e8; }
        .tables .half:first-child { border-right: 1px solid #c8d5e8; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #eef4fb; border-bottom: 1px solid #c8d5e8; font-weight: 700; text-align: center; padding: 5px; text-transform: uppercase; }
        td { padding: 5px 8px; vertical-align: top; }
        td.amount { width: 96px; text-align: right; font-weight: 650; border-left: 1px solid #d7e1ef; }
        tr.total td { border-top: 1px solid #c8d5e8; background: #f8fafc; font-weight: 750; }
        .summary-row { display: grid; grid-template-columns: 1fr 150px; border: 1px solid #c8d5e8; border-top: 0; }
        .summary-row div { padding: 7px 10px; background: #f8fafc; font-weight: 750; }
        .summary-row div:last-child { border-left: 1px solid #d7e1ef; text-align: right; }
        .words { border: 1px solid #c8d5e8; border-top: 0; padding: 8px 10px; min-height: 54px; }
        .words strong { display: block; margin-bottom: 4px; }
        .right-stack { display: grid; gap: 10px; align-content: start; }
        .mini table th, .mini table td { border: 1px solid #c8d5e8; text-align: center; padding: 5px; }
        .mini table { border-style: hidden; }
        .footer { display: flex; justify-content: space-between; align-items: end; gap: 12px; margin-top: 16px; font-size: 10px; font-weight: 650; }
        .signature { min-width: 230px; text-align: right; }
        @media print {
            @page { size: A4 landscape; margin: 8mm; }
            body { background: #fff; }
            .toolbar { display: none; }
            .slip { width: 100%; margin: 0; border-width: 2px; page-break-inside: avoid; }
        }
    </style>
</head>
<body>
<div class="toolbar">
    <button type="button" id="btnPrintSalarySlip" class="print-btn">Print Slip</button>
</div>

<main class="slip">
    <div class="slip-shell">
        <aside class="side-label">CALCULATING YOUR CASH IN-HAND SALARY</aside>
        <section class="content">
            <header class="top">
                <?php if ($logoUrl !== ''): ?>
                    <img src="<?= $text($logoUrl) ?>" class="logo" alt="Institution logo">
                <?php endif; ?>
                <div class="status"><?= $text($status) ?></div>
                <h1><?= $text($pay['institution_name'] ?? 'Institution') ?></h1>
                <div class="subtitle">PAY SLIP</div>
                <div class="period">FOR THE MONTH OF <?= $text($period) ?></div>
            </header>

            <div class="grid">
                <div>
                    <div class="box employee">
                        <div class="field"><span class="label">Employee ID No.</span><span class="value"><?= $text($pay['employee_code'] ?: $pay['staff_id'] ?? '') ?></span></div>
                        <div class="field"><span class="label">Employee Name</span><span class="value"><?= $text($pay['staff_name'] ?? '') ?></span></div>
                        <div class="field"><span class="label">Department</span><span class="value"><?= $text($pay['department'] ?? '') ?></span></div>
                        <div class="field"><span class="label">Designation</span><span class="value"><?= $text($pay['designation'] ?? '') ?></span></div>
                        <div class="field"><span class="label">CNIC No</span><span class="value"><?= $text($pay['cnic_no'] ?? '') ?></span></div>
                        <div class="field"><span class="label">Bank Account No</span><span class="value"><?= $text($pay['bank_account_no'] ?? '') ?></span></div>
                    </div>

                    <div class="tables">
                        <div class="half">
                            <table>
                                <thead><tr><th colspan="2">Payments</th></tr></thead>
                                <tbody>
                                <?php foreach ($payments as $label => $amount): ?>
                                    <tr><td><?= $text($label) ?></td><td class="amount"><?= $money($amount) ?></td></tr>
                                <?php endforeach; ?>
                                    <tr class="total"><td>Total Gross Salary (A)</td><td class="amount"><?= $money($gross) ?></td></tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="half">
                            <table>
                                <thead><tr><th colspan="2">Deductions / Recoveries</th></tr></thead>
                                <tbody>
                                <?php foreach ($recoveries as $label => $amount): ?>
                                    <tr><td><?= $text($label) ?></td><td class="amount"><?= $money($amount) ?></td></tr>
                                <?php endforeach; ?>
                                    <tr class="total"><td>Gross Deduction (B)</td><td class="amount"><?= $money($deductions) ?></td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="summary-row">
                        <div>Net Salary Payable (A-B)</div>
                        <div><?= $money($net) ?></div>
                    </div>
                    <div class="words">
                        <strong>Net Salary Payable in Words:</strong>
                        <?= $text(strtoupper((string)($pay['net_salary_in_words'] ?? ''))) ?>
                    </div>
                </div>

                <aside class="right-stack">
                    <div class="box mini">
                        <div class="box-title">Loan Details</div>
                        <table><thead><tr><th>Allowed</th><th>Received</th><th>Outstanding</th></tr></thead>
                            <tbody><tr><td><?= $money($pay['loan_allowed'] ?? 0) ?></td><td><?= $money($pay['loan_received'] ?? 0) ?></td><td><?= $money($pay['loan_outstanding'] ?? 0) ?></td></tr></tbody></table>
                    </div>
                    <div class="box mini">
                        <div class="box-title">Excess Leaves Deduction</div>
                        <table><thead><tr><th>Days</th><th>Amount</th></tr></thead>
                            <tbody><tr><td><?= $text((float)($pay['excess_leave_days'] ?? 0)) ?></td><td><?= $money($pay['excess_leave_deduction'] ?? 0) ?></td></tr></tbody></table>
                    </div>
                    <?php foreach (['Casual Leaves', 'Medical Leaves', 'Earned Leaves'] as $leaveTitle): ?>
                        <div class="box mini">
                            <div class="box-title"><?= $text($leaveTitle) ?></div>
                            <table><thead><tr><th>Allowed</th><th>Availed</th><th>Balance</th></tr></thead>
                                <tbody><tr><td>0.0</td><td>0.0</td><td>0.0</td></tr></tbody></table>
                        </div>
                    <?php endforeach; ?>
                </aside>
            </div>

            <footer class="footer">
                <div>* Net Salary Payable Subject to Deduction As Per Income Tax Laws</div>
                <div class="signature">System Generated Slip. Signature Not Required.</div>
            </footer>
        </section>
    </div>
</main>

<script nonce="<?= defined('CSP_NONCE') ? CSP_NONCE : ''; ?>">
document.getElementById('btnPrintSalarySlip')?.addEventListener('click', () => window.print());
</script>
</body>
</html>
