<?php
/**
 * ScholarAIMS - Cross-Module Finance Rollup & Overview Tab View Partial
 * Phase 6.3 Finance Parity Architecture
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

$overview = $finance_overview ?? [];
$range = $overview['date_range'] ?? ['label' => 'Period', 'start' => '', 'end' => ''];
$fee = $overview['fee_collections'] ?? [];
$rec = $overview['receivables'] ?? [];
$exp = $overview['expenses'] ?? [];
$payroll = $overview['payroll'] ?? [];
$stat = $overview['statutory'] ?? [];
$daybook = $overview['daybook_summary'] ?? [];
$recon = $overview['reconciliation'] ?? ['status' => 'HEALTHY', 'warnings' => []];

$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';

$totalFeeCollected = (float)($fee['total_collected'] ?? 0);
$totalExpenses     = (float)($exp['total_expenses'] ?? 0);
$totalPayrollNet   = (float)($payroll['total_net_disbursed'] ?? 0);
$netOperatingSurplus = $totalFeeCollected - ($totalExpenses + $totalPayrollNet);

$reconStatus = $recon['status'] ?? 'HEALTHY';
$warnings = $recon['warnings'] ?? [];

$exportQuery = http_build_query([
    'action'     => 'export_rollup_csv',
    'filter'     => $filter_preset ?? 'this_month',
    'start_date' => $custom_start ?? '',
    'end_date'   => $custom_end ?? '',
]);
$directExportUrl = 'fee_reports.php?' . $exportQuery;
?>

<div class="card border-0 shadow-sm rounded-3 fee-report-main-card">
    <div class="card-body p-4">

        <!-- Executive Section Header -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-3 pb-3 border-bottom">
            <div>
                <h5 class="fw-bold text-dark mb-1 d-flex align-items-center">
                    <i class="fas fa-chart-pie text-info me-2"></i>Executive Finance Rollup &amp; Overview
                </h5>
                <p class="text-muted font-size-13 mb-0">
                    Consolidated cross-module financial position for <strong><?= htmlspecialchars($range['label']) ?></strong> (<?= htmlspecialchars($range['start']) ?> to <?= htmlspecialchars($range['end']) ?>).
                </p>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <?php if ($reconStatus === 'HEALTHY'): ?>
                    <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 rounded-pill font-size-12">
                        <i class="fas fa-check-circle me-1"></i> Posting Ledgers Reconciled
                    </span>
                <?php elseif ($reconStatus === 'WARNING'): ?>
                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning px-3 py-2 rounded-pill font-size-12">
                        <i class="fas fa-exclamation-triangle me-1"></i> Review Recommended
                    </span>
                <?php else: ?>
                    <span class="badge bg-danger-subtle text-danger border border-danger px-3 py-2 rounded-pill font-size-12">
                        <i class="fas fa-exclamation-circle me-1"></i> Needs Review
                    </span>
                <?php endif; ?>

                <a href="<?= htmlspecialchars($directExportUrl) ?>" class="btn btn-outline-secondary btn-sm rounded-pill px-3 font-size-13">
                    <i class="fas fa-download me-1 text-secondary"></i> Direct CSV
                </a>
                <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3 font-size-13" data-rollup-export="pdf">
                    <i class="fas fa-file-pdf me-1"></i> PDF Preview
                </button>
                <button type="button" class="btn btn-outline-success btn-sm rounded-pill px-3 font-size-13" data-rollup-export="csv">
                    <i class="fas fa-file-csv me-1"></i> CSV Preview
                </button>
            </div>
        </div>

        <?php
        $context_items = [
            [
                'icon' => 'fas fa-calendar-alt',
                'icon_color' => 'text-primary',
                'label' => 'Period',
                'value' => ($range['label'] ?? 'Period') . ' (' . ($range['start'] ?? '') . ' – ' . ($range['end'] ?? '') . ')',
            ],
            [
                'icon' => $reconStatus === 'HEALTHY' ? 'fas fa-check-circle' : 'fas fa-exclamation-triangle',
                'icon_color' => $reconStatus === 'HEALTHY' ? 'text-success' : 'text-warning',
                'label' => 'Ledgers Reconciled',
                'value' => $reconStatus === 'HEALTHY' ? 'Yes' : 'Review Recommended',
                'class' => $reconStatus === 'HEALTHY' ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-warning-subtle text-warning border border-warning-subtle',
            ],
            [
                'icon' => 'fas fa-layer-group',
                'icon_color' => 'text-info',
                'label' => 'Scope',
                'value' => 'Fees, Expenses, Payroll, Daybook',
            ],
        ];
        $context_note = 'Consolidated cross-module financial rollup for executive administration.';
        include __DIR__ . '/components/report_context.php';
        ?>

        <!-- Reconciliation Alerts (if any) -->
        <?php if (!empty($warnings)): ?>
            <div class="alert <?= $reconStatus === 'ACTION_REQUIRED' ? 'alert-danger-subtle text-danger border-danger' : 'alert-warning-subtle text-dark border-warning' ?> rounded-3 p-3 mb-4">
                <div class="d-flex align-items-start gap-3">
                    <div class="font-size-20 <?= $reconStatus === 'ACTION_REQUIRED' ? 'text-danger' : 'text-warning' ?>">
                        <i class="fas <?= $reconStatus === 'ACTION_REQUIRED' ? 'fa-exclamation-circle' : 'fa-exclamation-triangle' ?>"></i>
                    </div>
                    <div class="flex-grow-1">
                        <h6 class="fw-bold mb-1">Posting Reconciliation Notice</h6>
                        <ul class="mb-0 ps-3 font-size-13">
                            <?php foreach ($warnings as $warning): ?>
                                <li><?= htmlspecialchars($warning) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Executive 6-Card KPI Grid -->
        <div class="row g-3 mb-4">
            <!-- 1. Fee Collections -->
            <div class="col-12 col-sm-6 col-xl-4">
                <div class="p-3 rounded-2 border bg-white shadow-none h-100 rollup-stat-box">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="text-uppercase text-muted font-size-11 fw-bold tracking-wider">Fee Collections (Net Inflow)</span>
                        <div class="rollup-stat-icon bg-success-subtle text-success">
                            <i class="fas fa-receipt"></i>
                        </div>
                    </div>
                    <h3 class="fw-bold text-dark mb-1 rollup-stat-amount">
                        <?= $currency ?> <?= number_format($totalFeeCollected, 2) ?>
                    </h3>
                    <div class="d-flex justify-content-between align-items-center font-size-12 text-muted">
                        <span><i class="fas fa-check-double me-1 text-success"></i><?= (int)($fee['transaction_count'] ?? 0) ?> Payments</span>
                        <span>Billed: <?= $currency ?> <?= number_format((float)($fee['net_billed'] ?? 0), 2) ?></span>
                    </div>
                </div>
            </div>

            <!-- 2. Operating Expenses -->
            <div class="col-12 col-sm-6 col-xl-4">
                <div class="p-3 rounded-2 border bg-white shadow-none h-100 rollup-stat-box">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="text-uppercase text-muted font-size-11 fw-bold tracking-wider">Operating Expenses (Outflow)</span>
                        <div class="rollup-stat-icon bg-warning-subtle text-warning">
                            <i class="fas fa-file-invoice-dollar"></i>
                        </div>
                    </div>
                    <h3 class="fw-bold text-dark mb-1 rollup-stat-amount">
                        <?= $currency ?> <?= number_format($totalExpenses, 2) ?>
                    </h3>
                    <div class="d-flex justify-content-between align-items-center font-size-12 text-muted">
                        <span><i class="fas fa-receipt me-1 text-warning"></i><?= (int)($exp['expense_count'] ?? 0) ?> Recorded</span>
                        <span><?= count($exp['by_category'] ?? []) ?> Categories</span>
                    </div>
                </div>
            </div>

            <!-- 3. Payroll Disbursed -->
            <div class="col-12 col-sm-6 col-xl-4">
                <div class="p-3 rounded-2 border bg-white shadow-none h-100 rollup-stat-box">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="text-uppercase text-muted font-size-11 fw-bold tracking-wider">Net Payroll Disbursed</span>
                        <div class="rollup-stat-icon bg-info-subtle text-info">
                            <i class="fas fa-users-cog"></i>
                        </div>
                    </div>
                    <h3 class="fw-bold text-dark mb-1 rollup-stat-amount">
                        <?= $currency ?> <?= number_format($totalPayrollNet, 2) ?>
                    </h3>
                    <div class="d-flex justify-content-between align-items-center font-size-12 text-muted">
                        <span><i class="fas fa-calendar-check me-1 text-info"></i><?= (int)($payroll['disbursed_runs_count'] ?? 0) ?> Finalized Runs</span>
                        <span><?= (int)($payroll['total_staff_paid'] ?? 0) ?> Staff Disbursed</span>
                    </div>
                </div>
            </div>

            <!-- 4. Net Operating Cashflow -->
            <div class="col-12 col-sm-6 col-xl-4">
                <div class="p-3 rounded-2 border bg-white shadow-none h-100 rollup-stat-box">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="text-uppercase text-muted font-size-11 fw-bold tracking-wider">Net Operating Surplus</span>
                        <div class="rollup-stat-icon <?= $netOperatingSurplus >= 0 ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>">
                            <i class="fas fa-wallet"></i>
                        </div>
                    </div>
                    <h3 class="fw-bold mb-1 rollup-stat-amount <?= $netOperatingSurplus >= 0 ? 'text-success' : 'text-danger' ?>">
                        <?= $currency ?> <?= number_format($netOperatingSurplus, 2) ?>
                    </h3>
                    <div class="font-size-12 text-muted">
                        <span>Collections less (Expenses + Net Salaries)</span>
                    </div>
                </div>
            </div>

            <!-- 5. Pending Receivables -->
            <div class="col-12 col-sm-6 col-xl-4">
                <div class="p-3 rounded-2 border bg-white shadow-none h-100 rollup-stat-box">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="text-uppercase text-muted font-size-11 fw-bold tracking-wider">Student Receivables Balance</span>
                        <div class="rollup-stat-icon bg-danger-subtle text-danger">
                            <i class="fas fa-user-clock"></i>
                        </div>
                    </div>
                    <h3 class="fw-bold text-danger mb-1 rollup-stat-amount">
                        <?= $currency ?> <?= number_format((float)($rec['total_receivables'] ?? 0), 2) ?>
                    </h3>
                    <div class="d-flex justify-content-between align-items-center font-size-12 text-muted">
                        <span><i class="fas fa-exclamation-triangle me-1 text-danger"></i><?= (int)($rec['defaulters_count'] ?? 0) ?> Defaulters</span>
                        <span>Overdue: <?= $currency ?> <?= number_format((float)($rec['overdue_balance'] ?? 0), 2) ?></span>
                    </div>
                </div>
            </div>

            <!-- 6. Statutory Burden -->
            <div class="col-12 col-sm-6 col-xl-4">
                <div class="p-3 rounded-2 border bg-white shadow-none h-100 rollup-stat-box">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="text-uppercase text-muted font-size-11 fw-bold tracking-wider">Statutory Obligations</span>
                        <div class="rollup-stat-icon bg-secondary-subtle text-secondary">
                            <i class="fas fa-landmark"></i>
                        </div>
                    </div>
                    <h3 class="fw-bold text-dark mb-1 rollup-stat-amount">
                        <?= $currency ?> <?= number_format((float)($stat['total_statutory_liability'] ?? 0), 2) ?>
                    </h3>
                    <div class="d-flex justify-content-between align-items-center font-size-12 text-muted">
                        <span>EOBI: <?= $currency ?> <?= number_format((float)($stat['eobi_total'] ?? 0), 2) ?></span>
                        <span>Tax: <?= $currency ?> <?= number_format((float)($stat['income_tax_total'] ?? 0), 2) ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- In-Depth Financial Comparison & Movement Panels -->
        <div class="row g-4 mb-4">
            <!-- Daybook Cash & Bank Movement -->
            <div class="col-12 col-lg-6">
                <div class="p-3 rounded-2 border bg-white shadow-none h-100">
                    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                        <h6 class="fw-bold text-dark mb-0">
                            <i class="fas fa-book text-success me-2"></i>Daybook Movement Summary
                        </h6>
                        <span class="badge bg-light text-dark border font-size-11">
                            <?= (int)($daybook['voucher_count'] ?? 0) ?> Vouchers
                        </span>
                    </div>
                    <div class="rollup-table-responsive">
                        <table class="table table-sm table-borderless font-size-13 mb-0">
                            <tbody>
                                <tr>
                                    <td class="text-muted"><i class="fas fa-arrow-down text-success me-2"></i>Cash Receipts (CRV)</td>
                                    <td class="text-end fw-semibold text-dark"><?= $currency ?> <?= number_format((float)($daybook['cash_receipts'] ?? 0), 2) ?></td>
                                </tr>
                                <tr>
                                    <td class="text-muted"><i class="fas fa-arrow-down text-info me-2"></i>Bank Receipts (BRV)</td>
                                    <td class="text-end fw-semibold text-dark"><?= $currency ?> <?= number_format((float)($daybook['bank_receipts'] ?? 0), 2) ?></td>
                                </tr>
                                <tr class="border-top">
                                    <td class="fw-bold text-dark">Total Daybook Inflow</td>
                                    <td class="text-end fw-bold text-success"><?= $currency ?> <?= number_format((float)($daybook['total_inflow'] ?? 0), 2) ?></td>
                                </tr>
                                <tr>
                                    <td class="text-muted pt-2"><i class="fas fa-arrow-up text-warning me-2"></i>Cash Payments (CPV)</td>
                                    <td class="text-end fw-semibold text-dark pt-2"><?= $currency ?> <?= number_format((float)($daybook['cash_payments'] ?? 0), 2) ?></td>
                                </tr>
                                <tr>
                                    <td class="text-muted"><i class="fas fa-arrow-up text-danger me-2"></i>Bank Payments (BPV)</td>
                                    <td class="text-end fw-semibold text-dark"><?= $currency ?> <?= number_format((float)($daybook['bank_payments'] ?? 0), 2) ?></td>
                                </tr>
                                <tr class="border-top">
                                    <td class="fw-bold text-dark">Total Daybook Outflow</td>
                                    <td class="text-end fw-bold text-danger"><?= $currency ?> <?= number_format((float)($daybook['total_outflow'] ?? 0), 2) ?></td>
                                </tr>
                                <tr class="border-top border-2">
                                    <td class="fw-bold text-dark">Net Operating Cash Movement</td>
                                    <td class="text-end fw-bold <?= ((float)($daybook['net_operating_movement'] ?? 0)) >= 0 ? 'text-success' : 'text-danger' ?>">
                                        <?= $currency ?> <?= number_format((float)($daybook['net_operating_movement'] ?? 0), 2) ?>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Statutory Obligations Breakdown -->
            <div class="col-12 col-lg-6">
                <div class="p-3 rounded-2 border bg-white shadow-none h-100">
                    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                        <h6 class="fw-bold text-dark mb-0">
                            <i class="fas fa-file-invoice text-secondary me-2"></i>Statutory Liabilities Breakdown
                        </h6>
                        <span class="badge bg-light text-dark border font-size-11">
                            Disbursed Payroll Sourced
                        </span>
                    </div>
                    <div class="rollup-table-responsive">
                        <table class="table table-sm table-borderless font-size-13 mb-0">
                            <tbody>
                                <tr>
                                    <td class="text-muted">EOBI Employee Contribution</td>
                                    <td class="text-end fw-semibold text-dark"><?= $currency ?> <?= number_format((float)($stat['eobi_employee'] ?? 0), 2) ?></td>
                                </tr>
                                <tr>
                                    <td class="text-muted">EOBI Employer Contribution</td>
                                    <td class="text-end fw-semibold text-dark"><?= $currency ?> <?= number_format((float)($stat['eobi_employer'] ?? 0), 2) ?></td>
                                </tr>
                                <tr class="border-top">
                                    <td class="fw-semibold text-dark">Total EOBI Liability</td>
                                    <td class="text-end fw-bold text-dark"><?= $currency ?> <?= number_format((float)($stat['eobi_total'] ?? 0), 2) ?></td>
                                </tr>
                                <tr>
                                    <td class="text-muted pt-2">SESSI Employee Contribution</td>
                                    <td class="text-end fw-semibold text-dark pt-2"><?= $currency ?> <?= number_format((float)($stat['sessi_employee'] ?? 0), 2) ?></td>
                                </tr>
                                <tr>
                                    <td class="text-muted">SESSI Employer Contribution</td>
                                    <td class="text-end fw-semibold text-dark"><?= $currency ?> <?= number_format((float)($stat['sessi_employer'] ?? 0), 2) ?></td>
                                </tr>
                                <tr class="border-top">
                                    <td class="fw-semibold text-dark">Total SESSI Liability</td>
                                    <td class="text-end fw-bold text-dark"><?= $currency ?> <?= number_format((float)($stat['sessi_total'] ?? 0), 2) ?></td>
                                </tr>
                                <tr class="border-top">
                                    <td class="text-muted">Income Tax Withholding (Salary Tax)</td>
                                    <td class="text-end fw-semibold text-dark"><?= $currency ?> <?= number_format((float)($stat['income_tax_total'] ?? 0), 2) ?></td>
                                </tr>
                                <tr class="border-top border-2">
                                    <td class="fw-bold text-dark">Combined Statutory Obligations</td>
                                    <td class="text-end fw-bold text-danger"><?= $currency ?> <?= number_format((float)($stat['total_statutory_liability'] ?? 0), 2) ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Module Posting & Audit Health Matrix -->
        <div class="p-3 rounded-2 border bg-white shadow-none">
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 pb-2 border-bottom gap-2">
                <div>
                    <h6 class="fw-bold text-dark mb-0">
                        <i class="fas fa-balance-scale text-primary me-2"></i>Module Posting Audit
                    </h6>
                    <p class="text-muted font-size-12 mb-0">
                        Verifies that transactional modules have corresponding automated voucher entries in the Daybook.
                    </p>
                </div>
                <div>
                    <span class="badge bg-light text-dark border font-size-12">
                        Audit Date: <?= date('Y-m-d H:i') ?>
                    </span>
                </div>
            </div>
            <div class="table-responsive rollup-table-responsive">
                <table class="table table-hover align-middle font-size-13 mb-0" id="rollupReconTable">
                    <thead class="table-light">
                        <tr>
                            <th class="fw-semibold text-muted">Posting Ledger Module</th>
                            <th class="fw-semibold text-muted text-end">Captured Total</th>
                            <th class="fw-semibold text-muted text-end">Posted to Daybook</th>
                            <th class="fw-semibold text-muted text-end">Unposted Variance</th>
                            <th class="fw-semibold text-muted text-center">Audit Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <!-- Fee Collections row -->
                        <tr>
                            <td>
                                <div class="fw-semibold text-dark">Fee Collections (Student Billing)</div>
                                <div class="font-size-12 text-muted"><?= (int)($fee['transaction_count'] ?? 0) ?> recorded receipt(s)</div>
                            </td>
                            <td class="text-end fw-semibold text-dark">
                                <?= $currency ?> <?= number_format($totalFeeCollected, 2) ?>
                            </td>
                            <td class="text-end fw-semibold text-success">
                                <?= $currency ?> <?= number_format($totalFeeCollected - (float)($recon['unposted_fee_amount'] ?? 0), 2) ?>
                            </td>
                            <td class="text-end fw-semibold <?= ((float)($recon['unposted_fee_amount'] ?? 0)) > 0 ? 'text-danger' : 'text-muted' ?>">
                                <?= $currency ?> <?= number_format((float)($recon['unposted_fee_amount'] ?? 0), 2) ?>
                                <?php if (((int)($recon['unposted_fee_payments'] ?? 0)) > 0): ?>
                                    <div class="font-size-11 text-danger">(<?= (int)$recon['unposted_fee_payments'] ?> unposted)</div>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if (((int)($recon['unposted_fee_payments'] ?? 0)) === 0): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill font-size-11">
                                        <i class="fas fa-check-circle me-1"></i> Reconciled
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-danger-subtle text-danger border border-danger rounded-pill font-size-11">
                                        <i class="fas fa-exclamation-triangle me-1"></i> Unposted Vouchers
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>

                        <!-- Payroll Disbursed row -->
                        <tr>
                            <td>
                                <div class="fw-semibold text-dark">Staff Payroll (Disbursed Cycles)</div>
                                <div class="font-size-12 text-muted"><?= (int)($payroll['disbursed_runs_count'] ?? 0) ?> finalized run(s)</div>
                            </td>
                            <td class="text-end fw-semibold text-dark">
                                <?= $currency ?> <?= number_format($totalPayrollNet, 2) ?>
                            </td>
                            <td class="text-end fw-semibold text-success">
                                <?= $currency ?> <?= number_format($totalPayrollNet - (float)($recon['unposted_payroll_amount'] ?? 0), 2) ?>
                            </td>
                            <td class="text-end fw-semibold <?= ((float)($recon['unposted_payroll_amount'] ?? 0)) > 0 ? 'text-danger' : 'text-muted' ?>">
                                <?= $currency ?> <?= number_format((float)($recon['unposted_payroll_amount'] ?? 0), 2) ?>
                                <?php if (((int)($recon['unposted_payroll_runs'] ?? 0)) > 0): ?>
                                    <div class="font-size-11 text-danger">(<?= (int)$recon['unposted_payroll_runs'] ?> unposted run)</div>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if (((int)($recon['unposted_payroll_runs'] ?? 0)) === 0): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill font-size-11">
                                        <i class="fas fa-check-circle me-1"></i> Reconciled
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-danger-subtle text-danger border border-danger rounded-pill font-size-11">
                                        <i class="fas fa-exclamation-triangle me-1"></i> Unposted Vouchers
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>

                        <!-- Operating Expenses row -->
                        <tr>
                            <td>
                                <div class="fw-semibold text-dark">Operating Expenses</div>
                                <div class="font-size-12 text-muted"><?= (int)($exp['expense_count'] ?? 0) ?> recorded expense voucher(s)</div>
                            </td>
                            <td class="text-end fw-semibold text-dark">
                                <?= $currency ?> <?= number_format($totalExpenses, 2) ?>
                            </td>
                            <td class="text-end fw-semibold text-success">
                                <?= $currency ?> <?= number_format($totalExpenses, 2) ?>
                            </td>
                            <td class="text-end fw-semibold text-muted">
                                <?= $currency ?> 0.00
                            </td>
                            <td class="text-center">
                                <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill font-size-11">
                                    <i class="fas fa-check-circle me-1"></i> Reconciled
                                </span>
                            </td>
                        </tr>

                        <!-- Draft Payroll Runs alert if any -->
                        <?php if (((int)($recon['pending_draft_runs'] ?? 0)) > 0): ?>
                        <tr class="table-warning bg-opacity-25">
                            <td>
                                <div class="fw-semibold text-dark">Draft Payroll Runs (Pending Finalization)</div>
                                <div class="font-size-12 text-muted"><?= (int)$recon['pending_draft_runs'] ?> unfinalized run(s)</div>
                            </td>
                            <td class="text-end fw-semibold text-warning-emphasis">
                                <?= $currency ?> <?= number_format((float)($recon['pending_draft_amount'] ?? 0), 2) ?>
                            </td>
                            <td class="text-end text-muted">—</td>
                            <td class="text-end fw-semibold text-warning-emphasis">
                                <?= $currency ?> <?= number_format((float)($recon['pending_draft_amount'] ?? 0), 2) ?>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning rounded-pill font-size-11">
                                    <i class="fas fa-clock me-1"></i> Pending Finalization
                                </span>
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php
        $report_disclosures = [
            'Executive finance rollup joins fee billing, cashier collections, operating expenses, disbursed staff payroll, and Daybook postings.',
            'Net operating surplus reflects realized fee collections less recorded operational vouchers and finalized payroll runs in the selected period.',
            'Student receivables and statutory obligations reflect cumulative active session obligations.',
        ];
        include __DIR__ . '/components/report_disclosure.php';
        ?>

    </div>
</div>
