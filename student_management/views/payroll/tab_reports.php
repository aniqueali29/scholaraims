<?php
/**
 * ScholarAIMS - Payroll & Statutory Reports View Partial
 * Displays KPI cards, disbursement mode breakdown, statutory summaries, and compiled cycles table.
 *
 * Variables expected:
 * @var array $payroll_report Contains keys: years, available_runs, selected_year, selected_run_id, kpis, disbursement, runs
 * @var string $active_tab Current active tab name
 */

$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$kpis = $payroll_report['kpis'] ?? [];
$runs = $payroll_report['runs'] ?? [];
$disbursement = $payroll_report['disbursement'] ?? [];
$selectedYear = $payroll_report['selected_year'] ?? null;
$selectedRunId = $payroll_report['selected_run_id'] ?? null;
$yearsList = $payroll_report['years'] ?? [];
$availableRuns = $payroll_report['available_runs'] ?? [];

$exportQuery = http_build_query(array_filter([
    'action' => 'export_payroll_report',
    'year'   => $selectedYear,
    'run_id' => $selectedRunId,
]));
$exportUrl = 'payroll.php?' . $exportQuery;
?>

<div class="card payroll-card p-4 mb-4">
    <!-- Filter Toolbar -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 pb-3 border-bottom">
        <div>
            <h5 class="fw-bold mb-1 text-dark d-flex align-items-center">
                <i class="fas fa-chart-pie me-2 text-primary"></i>Payroll &amp; Statutory Compliance Reports
            </h5>
            <p class="text-muted small mb-0">Consolidated gross payroll, net disbursements, and statutory obligations (EOBI, SESSI, Income Tax)</p>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <form method="GET" action="payroll.php" class="d-flex flex-wrap align-items-center gap-2">
                <input type="hidden" name="tab" value="reports">

                <div class="input-group input-group-sm payroll-report-filter-group">
                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="fas fa-calendar-alt"></i></span>
                    <select name="year" class="form-select form-select-sm border-start-0 payroll-report-year-select">
                        <option value="">All Years</option>
                        <?php foreach ($yearsList as $yr): ?>
                            <option value="<?= (int)$yr ?>" <?= ($selectedYear === (int)$yr) ? 'selected' : '' ?>>
                                Year <?= (int)$yr ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="input-group input-group-sm payroll-report-filter-group">
                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="fas fa-receipt"></i></span>
                    <select name="run_id" class="form-select form-select-sm border-start-0 payroll-report-run-select">
                        <option value="">All Payroll Cycles</option>
                        <?php foreach ($availableRuns as $ar): ?>
                            <option value="<?= (int)$ar['id'] ?>" <?= ($selectedRunId === (int)$ar['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($ar['payroll_month'] . ' ' . $ar['payroll_year']) ?> (<?= ucfirst($ar['status']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button type="submit" class="btn btn-sm btn-primary rounded-pill px-3 shadow-sm">
                    <i class="fas fa-filter me-1"></i>Apply
                </button>

                <?php if ($selectedYear || $selectedRunId): ?>
                    <a href="payroll.php?tab=reports" class="btn btn-sm btn-outline-secondary rounded-pill px-3">
                        <i class="fas fa-times me-1"></i>Reset
                    </a>
                <?php endif; ?>
            </form>

            <a href="<?= htmlspecialchars($exportUrl) ?>" class="btn btn-sm btn-outline-success rounded-pill px-3 shadow-sm">
                <i class="fas fa-file-csv me-1"></i>Export CSV
            </a>
            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 shadow-sm" data-payroll-action="print-page">
                <i class="fas fa-print me-1"></i>Print
            </button>
            <a href="payroll.php?tab=annual<?= $selectedYear ? ('&year=' . (int)$selectedYear) : '' ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3 shadow-sm">
                <i class="fas fa-file-invoice-dollar me-1"></i>Annual Returns
            </a>
        </div>
    </div>

    <!-- Period Scope Badge -->
    <div class="d-flex align-items-center justify-content-between mb-3">
        <span class="badge bg-light text-dark border px-3 py-2 rounded-pill small">
            <i class="fas fa-info-circle me-1 text-primary"></i>
            Period Scope: <strong><?= $selectedRunId ? ('Run #' . (int)$selectedRunId) : ($selectedYear ? ('Calendar Year ' . (int)$selectedYear) : 'All Recorded Cycles') ?></strong>
            (<?= (int)($kpis['total_runs_count'] ?? 0) ?> cycles, <?= (int)($kpis['total_staff_disbursed'] ?? 0) ?> total staff disbursements)
        </span>
    </div>

    <!-- KPI Summary Cards -->
    <div class="row g-3 mb-4">
        <!-- Total Gross Payroll -->
        <div class="col-xl-2 col-md-4 col-sm-6">
            <div class="card h-100 p-3 border rounded-4 shadow-sm payroll-report-kpi payroll-report-kpi-gross">
                <div class="text-uppercase fw-bold text-muted small mb-1 payroll-report-kpi-label">Gross Payroll</div>
                <div class="fs-5 fw-bold text-dark mb-1">
                    <?= $currency ?> <?= number_format($kpis['total_gross_payroll'] ?? 0, 2) ?>
                </div>
                <div class="small text-muted payroll-report-kpi-sub">
                    <i class="fas fa-coins me-1 text-primary"></i> Total gross entitlement
                </div>
            </div>
        </div>

        <!-- Total Net Payable -->
        <div class="col-xl-2 col-md-4 col-sm-6">
            <div class="card h-100 p-3 border rounded-4 shadow-sm payroll-report-kpi payroll-report-kpi-net">
                <div class="text-uppercase fw-bold text-muted small mb-1 payroll-report-kpi-label">Net Disbursed</div>
                <div class="fs-5 fw-bold text-success mb-1">
                    <?= $currency ?> <?= number_format($kpis['total_net_payable'] ?? 0, 2) ?>
                </div>
                <div class="small text-muted payroll-report-kpi-sub">
                    <i class="fas fa-check-circle me-1 text-success"></i> Disbursed to staff
                </div>
            </div>
        </div>

        <!-- Total Deductions -->
        <div class="col-xl-2 col-md-4 col-sm-6">
            <div class="card h-100 p-3 border rounded-4 shadow-sm payroll-report-kpi payroll-report-kpi-deductions">
                <div class="text-uppercase fw-bold text-muted small mb-1 payroll-report-kpi-label">Total Deductions</div>
                <div class="fs-5 fw-bold text-danger mb-1">
                    <?= $currency ?> <?= number_format($kpis['total_deductions'] ?? 0, 2) ?>
                </div>
                <div class="small text-muted payroll-report-kpi-sub">
                    <i class="fas fa-minus-circle me-1 text-danger"></i> All withholdings
                </div>
            </div>
        </div>

        <!-- EOBI Total -->
        <div class="col-xl-2 col-md-4 col-sm-6">
            <div class="card h-100 p-3 border rounded-4 shadow-sm payroll-report-kpi payroll-report-kpi-eobi">
                <div class="text-uppercase fw-bold text-muted small mb-1 payroll-report-kpi-label">EOBI Remittance</div>
                <div class="fs-5 fw-bold text-warning mb-1">
                    <?= $currency ?> <?= number_format($kpis['total_eobi'] ?? 0, 2) ?>
                </div>
                <div class="small text-muted payroll-report-kpi-sub payroll-report-kpi-sub-tight">
                    Emp: <?= number_format($kpis['total_eobi_employee'] ?? 0, 0) ?> | Empr: <?= number_format($kpis['total_eobi_employer'] ?? 0, 0) ?>
                </div>
            </div>
        </div>

        <!-- SESSI Total -->
        <div class="col-xl-2 col-md-4 col-sm-6">
            <div class="card h-100 p-3 border rounded-4 shadow-sm payroll-report-kpi payroll-report-kpi-sessi">
                <div class="text-uppercase fw-bold text-muted small mb-1 payroll-report-kpi-label">SESSI Remittance</div>
                <div class="fs-5 fw-bold mb-1 payroll-text-teal">
                    <?= $currency ?> <?= number_format($kpis['total_sessi'] ?? 0, 2) ?>
                </div>
                <div class="small text-muted payroll-report-kpi-sub payroll-report-kpi-sub-tight">
                    Emp: <?= number_format($kpis['total_sessi_employee'] ?? 0, 0) ?> | Empr: <?= number_format($kpis['total_sessi_employer'] ?? 0, 0) ?>
                </div>
            </div>
        </div>

        <!-- Income Tax Total -->
        <div class="col-xl-2 col-md-4 col-sm-6">
            <div class="card h-100 p-3 border rounded-4 shadow-sm payroll-report-kpi payroll-report-kpi-tax">
                <div class="text-uppercase fw-bold text-muted small mb-1 payroll-report-kpi-label">Income Tax</div>
                <div class="fs-5 fw-bold mb-1 payroll-text-purple">
                    <?= $currency ?> <?= number_format($kpis['total_income_tax'] ?? 0, 2) ?>
                </div>
                <div class="small text-muted payroll-report-kpi-sub">
                    <i class="fas fa-receipt me-1 payroll-text-purple"></i> Withholding tax
                </div>
            </div>
        </div>
    </div>

    <!-- Disbursement Mode Breakdown -->
    <div class="card border rounded-4 p-3 mb-4 bg-light">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h6 class="fw-bold mb-0 text-dark d-flex align-items-center">
                <i class="fas fa-money-bill-transfer me-2 text-primary"></i>Disbursement Mode Distribution
            </h6>
            <span class="small text-muted">Disbursed net salary broken down by settlement channel</span>
        </div>

        <div class="row g-3">
            <!-- Bank Transfer -->
            <?php
            $bankData = $disbursement['Bank'] ?? ['staff_count' => 0, 'total_net' => 0.0, 'total_gross' => 0.0, 'total_deductions' => 0.0, 'percentage' => 0.0];
            $cashData = $disbursement['Cash'] ?? ['staff_count' => 0, 'total_net' => 0.0, 'total_gross' => 0.0, 'total_deductions' => 0.0, 'percentage' => 0.0];
            $chequeData = $disbursement['Cheque'] ?? ['staff_count' => 0, 'total_net' => 0.0, 'total_gross' => 0.0, 'total_deductions' => 0.0, 'percentage' => 0.0];
            ?>
            <div class="col-md-4">
                <div class="card p-3 border-0 rounded-3 shadow-sm bg-white h-100">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="badge bg-primary-subtle text-primary fw-bold px-2 py-1 rounded-pill">
                            <i class="fas fa-university me-1"></i>Bank Transfer
                        </span>
                        <span class="fw-bold text-dark"><?= number_format($bankData['percentage'], 1) ?>%</span>
                    </div>
                    <div class="fs-5 fw-bold text-dark mb-1">
                        <?= $currency ?> <?= number_format($bankData['total_net'], 2) ?>
                    </div>
                    <div class="progress mb-2 payroll-report-progress">
                        <div class="progress-bar bg-primary" role="progressbar" data-progress-percent="<?= min(100, max(0, $bankData['percentage'])) ?>"></div>
                    </div>
                    <div class="d-flex justify-content-between text-muted small payroll-report-mode-meta">
                        <span><i class="fas fa-users me-1"></i><?= (int)$bankData['staff_count'] ?> Staff</span>
                        <span>Gross: <?= $currency ?> <?= number_format($bankData['total_gross'], 0) ?></span>
                    </div>
                </div>
            </div>

            <!-- Cash Disbursement -->
            <div class="col-md-4">
                <div class="card p-3 border-0 rounded-3 shadow-sm bg-white h-100">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="badge bg-success-subtle text-success fw-bold px-2 py-1 rounded-pill">
                            <i class="fas fa-money-bill-wave me-1"></i>Cash Disbursement
                        </span>
                        <span class="fw-bold text-dark"><?= number_format($cashData['percentage'], 1) ?>%</span>
                    </div>
                    <div class="fs-5 fw-bold text-dark mb-1">
                        <?= $currency ?> <?= number_format($cashData['total_net'], 2) ?>
                    </div>
                    <div class="progress mb-2 payroll-report-progress">
                        <div class="progress-bar bg-success" role="progressbar" data-progress-percent="<?= min(100, max(0, $cashData['percentage'])) ?>"></div>
                    </div>
                    <div class="d-flex justify-content-between text-muted small payroll-report-mode-meta">
                        <span><i class="fas fa-users me-1"></i><?= (int)$cashData['staff_count'] ?> Staff</span>
                        <span>Gross: <?= $currency ?> <?= number_format($cashData['total_gross'], 0) ?></span>
                    </div>
                </div>
            </div>

            <!-- Cheque Register -->
            <div class="col-md-4">
                <div class="card p-3 border-0 rounded-3 shadow-sm bg-white h-100">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="badge bg-warning-subtle text-warning fw-bold px-2 py-1 rounded-pill">
                            <i class="fas fa-money-check-alt me-1"></i>Cheque Payment
                        </span>
                        <span class="fw-bold text-dark"><?= number_format($chequeData['percentage'], 1) ?>%</span>
                    </div>
                    <div class="fs-5 fw-bold text-dark mb-1">
                        <?= $currency ?> <?= number_format($chequeData['total_net'], 2) ?>
                    </div>
                    <div class="progress mb-2 payroll-report-progress">
                        <div class="progress-bar bg-warning" role="progressbar" data-progress-percent="<?= min(100, max(0, $chequeData['percentage'])) ?>"></div>
                    </div>
                    <div class="d-flex justify-content-between text-muted small payroll-report-mode-meta">
                        <span><i class="fas fa-users me-1"></i><?= (int)$chequeData['staff_count'] ?> Staff</span>
                        <span>Gross: <?= $currency ?> <?= number_format($chequeData['total_gross'], 0) ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Payroll Runs Register Table -->
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0 text-dark d-flex align-items-center">
            <i class="fas fa-list-check me-2 text-primary"></i>Compiled Payroll Cycles &amp; Statutory Schedule
        </h6>
        <span class="text-muted small">Showing <?= count($runs) ?> run cycle(s)</span>
    </div>

    <div class="table-responsive rounded-3 border">
        <table class="table table-hover align-middle mb-0">
            <thead class="bg-light">
                <tr>
                    <th class="py-3 px-3">RUN PERIOD</th>
                    <th class="py-3 px-3 text-center">STAFF</th>
                    <th class="py-3 px-3 text-end">GROSS</th>
                    <th class="py-3 px-3 text-end">DEDUCTIONS</th>
                    <th class="py-3 px-3 text-end">NET PAYABLE</th>
                    <th class="py-3 px-3 text-end">EOBI</th>
                    <th class="py-3 px-3 text-end">SESSI</th>
                    <th class="py-3 px-3 text-end">INCOME TAX</th>
                    <th class="py-3 px-3 text-center">STATUS</th>
                    <th class="py-3 px-3 text-end">ACTIONS</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($runs)): ?>
                    <tr>
                        <td colspan="10" class="text-center py-5 text-muted">
                            <i class="fas fa-folder-open fs-1 d-block mb-3 opacity-25"></i>
                            No payroll compilation runs match the selected filter criteria.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php
                    $totStaff = 0;
                    $totGross = 0.0;
                    $totDed = 0.0;
                    $totNet = 0.0;
                    $totEobi = 0.0;
                    $totSessi = 0.0;
                    $totTax = 0.0;
                    ?>
                    <?php foreach ($runs as $r): ?>
                        <?php
                        $totStaff += (int)$r['total_staff_count'];
                        $totGross += (float)$r['total_gross_amount'];
                        $totDed += (float)$r['total_deductions_amount'];
                        $totNet += (float)$r['total_net_payable'];
                        $totEobi += (float)$r['total_eobi'];
                        $totSessi += (float)$r['total_sessi'];
                        $totTax += (float)$r['total_income_tax'];
                        ?>
                        <tr>
                            <td class="px-3 fw-bold text-dark">
                                <?= htmlspecialchars($r['payroll_month'] . ' ' . $r['payroll_year']) ?>
                                <div class="small text-muted fw-normal">
                                    Run Date: <?= !empty($r['run_date']) ? date('d M, Y', strtotime($r['run_date'])) : '—' ?>
                                </div>
                            </td>
                            <td class="px-3 text-center fw-semibold">
                                <span class="badge bg-light text-dark border rounded-pill px-2.5 py-1">
                                    <i class="fas fa-users me-1 text-primary"></i><?= (int)$r['total_staff_count'] ?>
                                </span>
                            </td>
                            <td class="px-3 text-end fw-semibold text-dark">
                                <?= number_format((float)$r['total_gross_amount'], 2) ?>
                            </td>
                            <td class="px-3 text-end fw-semibold text-danger">
                                <?= number_format((float)$r['total_deductions_amount'], 2) ?>
                            </td>
                            <td class="px-3 text-end fw-bold text-success">
                                <?= number_format((float)$r['total_net_payable'], 2) ?>
                            </td>
                            <td class="px-3 text-end fw-semibold text-warning">
                                <?= number_format((float)$r['total_eobi'], 2) ?>
                            </td>
                            <td class="px-3 text-end fw-semibold payroll-text-teal">
                                <?= number_format((float)$r['total_sessi'], 2) ?>
                            </td>
                            <td class="px-3 text-end fw-semibold payroll-text-purple">
                                <?= number_format((float)$r['total_income_tax'], 2) ?>
                            </td>
                            <td class="px-3 text-center">
                                <?php if ($r['status'] === 'finalized' || $r['status'] === 'disbursed'): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5 py-1">
                                        <i class="fas fa-check-circle me-1"></i>Finalized
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill px-2.5 py-1">
                                        <i class="fas fa-clock me-1"></i>Draft
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="px-3 text-end">
                                <div class="dropdown">
                                    <button class="btn btn-sm btn-outline-secondary rounded-pill px-2 py-1 dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="fas fa-ellipsis-v"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow border-0 rounded-3">
                                        <li>
                                            <a class="dropdown-item py-2" href="payroll.php?tab=runs">
                                                <i class="fas fa-eye me-2 text-primary"></i>View Register
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item py-2" href="payroll.php?action=export_payroll_report&run_id=<?= (int)$r['id'] ?>">
                                                <i class="fas fa-file-csv me-2 text-success"></i>Export Run CSV
                                            </a>
                                        </li>
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <?php if (!empty($runs)): ?>
                <tfoot class="table-light fw-bold">
                    <tr>
                        <td class="px-3">Grand Total (<?= count($runs) ?> Cycles)</td>
                        <td class="px-3 text-center"><?= $totStaff ?></td>
                        <td class="px-3 text-end text-dark"><?= $currency ?> <?= number_format($totGross, 2) ?></td>
                        <td class="px-3 text-end text-danger"><?= $currency ?> <?= number_format($totDed, 2) ?></td>
                        <td class="px-3 text-end text-success"><?= $currency ?> <?= number_format($totNet, 2) ?></td>
                        <td class="px-3 text-end text-warning"><?= $currency ?> <?= number_format($totEobi, 2) ?></td>
                        <td class="px-3 text-end payroll-text-teal"><?= $currency ?> <?= number_format($totSessi, 2) ?></td>
                        <td class="px-3 text-end payroll-text-purple"><?= $currency ?> <?= number_format($totTax, 2) ?></td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>
