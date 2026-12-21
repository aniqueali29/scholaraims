<?php
/**
 * ScholarAIMS - Annual Statutory Returns & Staff Tax Certificates View Partial
 * Parity: annual_eobi.frx, sessi.frx, and staff withholding certificates (Section 149 Income Tax Ordinance, 2001).
 *
 * Variables expected:
 * @var array $annual_statutory_report Data returned by PayrollService::getAnnualStatutoryReport()
 * @var array $staff_tax_certificate Data returned by PayrollService::getStaffAnnualTaxCertificate()
 * @var int $selected_staff_id Currently selected staff ID for withholding certificate
 * @var string $active_tab Current active tab name
 */

$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$selectedYear = (int)($annual_statutory_report['selected_year'] ?? date('Y'));
$yearsList = $annual_statutory_report['years'] ?? [$selectedYear];
$kpis = $annual_statutory_report['kpis'] ?? [];
$monthly = $annual_statutory_report['monthly_schedule'] ?? [];
$draftWarnings = $annual_statutory_report['draft_warnings'] ?? [];
$staffEobi = $annual_statutory_report['staff_eobi_schedule'] ?? [];
$staffSessi = $annual_statutory_report['staff_sessi_schedule'] ?? [];
$staffTax = $annual_statutory_report['staff_tax_schedule'] ?? [];
$allStaff = $annual_statutory_report['all_staff_summaries'] ?? [];

$statutoryView = trim($_GET['statutory_view'] ?? 'combined');
if (!in_array($statutoryView, ['combined', 'eobi', 'sessi', 'tax', 'certificate'], true)) {
    $statutoryView = 'combined';
}

$periodType = trim($_GET['period_type'] ?? ($annual_statutory_report['period_type'] ?? 'calendar'));
if (!in_array($periodType, ['calendar', 'fiscal'], true)) {
    $periodType = 'calendar';
}

$exportAllUrl = 'payroll.php?' . http_build_query([
    'action'         => 'export_annual_statutory_csv',
    'year'           => $selectedYear,
    'period_type'    => $periodType,
    'statutory_type' => 'all',
]);
$exportEobiUrl = 'payroll.php?' . http_build_query([
    'action'         => 'export_annual_statutory_csv',
    'year'           => $selectedYear,
    'period_type'    => $periodType,
    'statutory_type' => 'eobi',
]);
$exportSessiUrl = 'payroll.php?' . http_build_query([
    'action'         => 'export_annual_statutory_csv',
    'year'           => $selectedYear,
    'period_type'    => $periodType,
    'statutory_type' => 'sessi',
]);
$exportTaxUrl = 'payroll.php?' . http_build_query([
    'action'         => 'export_annual_statutory_csv',
    'year'           => $selectedYear,
    'period_type'    => $periodType,
    'statutory_type' => 'tax',
]);
$exportCertUrl = 'payroll.php?' . http_build_query([
    'action'      => 'export_tax_certificate_csv',
    'year'        => $selectedYear,
    'period_type' => $periodType,
    'staff_id'    => $selected_staff_id,
]);
?>

<div class="card payroll-card p-4 mb-4">
    <!-- Filter Toolbar -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 pb-3 border-bottom">
        <div>
            <h5 class="fw-bold mb-1 text-dark d-flex align-items-center">
                <i class="fas fa-file-invoice-dollar me-2 text-primary"></i>Annual Statutory Returns &amp; Tax Certificates
            </h5>
            <p class="text-muted small mb-0">Annual compliance schedules for EOBI, SESSI, Income Tax Withholding, and Staff Certificates</p>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <form method="GET" action="payroll.php" class="d-flex flex-wrap align-items-center gap-2" id="annualFilterForm">
                <input type="hidden" name="tab" value="annual">
                <input type="hidden" name="statutory_view" id="annualStatutoryViewInput" value="<?= htmlspecialchars($statutoryView) ?>">

                <div class="input-group input-group-sm payroll-report-filter-group">
                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="fas fa-calendar-alt"></i></span>
                    <select name="year" class="form-select form-select-sm border-start-0 payroll-report-year-select" id="annualYearSelect">
                        <?php foreach ($yearsList as $yr): ?>
                            <option value="<?= (int)$yr ?>" <?= ($selectedYear === (int)$yr) ? 'selected' : '' ?>>
                                Tax Year <?= (int)$yr ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="input-group input-group-sm payroll-report-filter-group">
                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="fas fa-clock"></i></span>
                    <select name="period_type" class="form-select form-select-sm border-start-0" id="annualPeriodTypeSelect">
                        <option value="calendar" <?= ($periodType === 'calendar') ? 'selected' : '' ?>>Calendar (Jan - Dec)</option>
                        <option value="fiscal" <?= ($periodType === 'fiscal') ? 'selected' : '' ?>>Fiscal (July - June)</option>
                    </select>
                </div>

                <button type="submit" class="btn btn-sm btn-primary rounded-pill px-3 shadow-sm">
                    <i class="fas fa-filter me-1"></i>Apply
                </button>
            </form>

            <?php if ($canExportPayroll): ?>
                <div class="dropdown">
                    <button class="btn btn-sm btn-outline-success rounded-pill px-3 shadow-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fas fa-file-csv me-1"></i>Export CSV
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow border-0 rounded-3">
                        <li>
                            <a class="dropdown-item py-2" href="<?= htmlspecialchars($exportAllUrl) ?>">
                                <i class="fas fa-table-cells me-2 text-primary"></i>Combined Annual Return (All)
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item py-2" href="<?= htmlspecialchars($exportEobiUrl) ?>">
                                <i class="fas fa-receipt me-2 text-warning"></i>Annual EOBI Return CSV
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item py-2" href="<?= htmlspecialchars($exportSessiUrl) ?>">
                                <i class="fas fa-shield-alt me-2 text-info"></i>Annual SESSI Return CSV
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item py-2" href="<?= htmlspecialchars($exportTaxUrl) ?>">
                                <i class="fas fa-coins me-2 text-purple"></i>Annual Income Tax Schedule CSV
                            </a>
                        </li>
                    </ul>
                </div>

                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 shadow-sm" data-payroll-action="print-annual">
                    <i class="fas fa-print me-1"></i>Print Report
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Draft Warning Banner (Statutory Compliance Guard) -->
    <?php if (!empty($draftWarnings)): ?>
        <div class="alert alert-warning border-0 rounded-4 p-3 mb-4 shadow-sm d-flex align-items-start gap-3">
            <i class="fas fa-triangle-exclamation fs-4 text-warning flex-shrink-0 mt-1"></i>
            <div>
                <h6 class="fw-bold text-dark mb-1">Unfinalized Draft Cycles Excluded from Statutory Returns</h6>
                <p class="small text-muted mb-0">
                    <strong><?= count($draftWarnings) ?></strong> payroll cycle(s) in Tax Year <strong><?= $selectedYear ?></strong> are currently in <em>Draft</em> status.
                    To maintain strict statutory and audit integrity, draft cycles are excluded from the annual totals below until finalized and disbursed.
                </p>
            </div>
        </div>
    <?php endif; ?>

    <!-- Sub-navigation Pills -->
    <ul class="nav nav-pills mb-4 gap-2 flex-wrap" id="annualStatutoryPills" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link rounded-pill px-3 <?= $statutoryView === 'combined' ? 'active' : '' ?>" id="pills-combined-tab" data-bs-toggle="pill" data-bs-target="#pills-combined" type="button" role="tab" data-statutory-view="combined">
                <i class="fas fa-chart-line me-1"></i>Overview &amp; Annual Matrix
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link rounded-pill px-3 <?= $statutoryView === 'eobi' ? 'active' : '' ?>" id="pills-eobi-tab" data-bs-toggle="pill" data-bs-target="#pills-eobi" type="button" role="tab" data-statutory-view="eobi">
                <i class="fas fa-receipt me-1"></i>Annual EOBI Return
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link rounded-pill px-3 <?= $statutoryView === 'sessi' ? 'active' : '' ?>" id="pills-sessi-tab" data-bs-toggle="pill" data-bs-target="#pills-sessi" type="button" role="tab" data-statutory-view="sessi">
                <i class="fas fa-shield-alt me-1"></i>Annual SESSI Return
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link rounded-pill px-3 <?= $statutoryView === 'tax' ? 'active' : '' ?>" id="pills-tax-tab" data-bs-toggle="pill" data-bs-target="#pills-tax" type="button" role="tab" data-statutory-view="tax">
                <i class="fas fa-hand-holding-dollar me-1"></i>Income Tax Withholding
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link rounded-pill px-3 <?= $statutoryView === 'certificate' ? 'active' : '' ?>" id="pills-cert-tab" data-bs-toggle="pill" data-bs-target="#pills-cert" type="button" role="tab" data-statutory-view="certificate">
                <i class="fas fa-award me-1"></i>Staff Tax Withholding Certificate
            </button>
        </li>
    </ul>

    <!-- KPI Summary Cards (Applicable across annual views) -->
    <div class="row g-3 mb-4">
        <!-- Gross Payroll -->
        <div class="col-xl-2 col-md-4 col-sm-6">
            <div class="card h-100 p-3 border rounded-4 shadow-sm payroll-report-kpi payroll-report-kpi-gross">
                <div class="text-uppercase fw-bold text-muted small mb-1 payroll-report-kpi-label">Finalized Gross</div>
                <div class="fs-5 fw-bold text-dark mb-1">
                    <?= $currency ?> <?= number_format($kpis['total_gross_payroll'] ?? 0, 2) ?>
                </div>
                <div class="small text-muted payroll-report-kpi-sub">
                    <i class="fas fa-coins me-1 text-primary"></i> <?= (int)($kpis['total_runs_count'] ?? 0) ?> finalized cycles
                </div>
            </div>
        </div>

        <!-- Net Disbursed -->
        <div class="col-xl-2 col-md-4 col-sm-6">
            <div class="card h-100 p-3 border rounded-4 shadow-sm payroll-report-kpi payroll-report-kpi-net">
                <div class="text-uppercase fw-bold text-muted small mb-1 payroll-report-kpi-label">Net Disbursed</div>
                <div class="fs-5 fw-bold text-success mb-1">
                    <?= $currency ?> <?= number_format($kpis['total_net_payable'] ?? 0, 2) ?>
                </div>
                <div class="small text-muted payroll-report-kpi-sub">
                    <i class="fas fa-users me-1 text-success"></i> <?= (int)($kpis['unique_staff_count'] ?? 0) ?> staff covered
                </div>
            </div>
        </div>

        <!-- EOBI Remittance -->
        <div class="col-xl-3 col-md-4 col-sm-6">
            <div class="card h-100 p-3 border rounded-4 shadow-sm payroll-report-kpi payroll-report-kpi-eobi">
                <div class="text-uppercase fw-bold text-muted small mb-1 payroll-report-kpi-label">Annual EOBI Contribution</div>
                <div class="fs-5 fw-bold text-warning mb-1">
                    <?= $currency ?> <?= number_format($kpis['total_eobi'] ?? 0, 2) ?>
                </div>
                <div class="small text-muted payroll-report-kpi-sub payroll-report-kpi-sub-tight">
                    Emp: <?= $currency ?> <?= number_format($kpis['total_eobi_employee'] ?? 0, 0) ?> | Empr: <?= $currency ?> <?= number_format($kpis['total_eobi_employer'] ?? 0, 0) ?>
                </div>
            </div>
        </div>

        <!-- SESSI Remittance -->
        <div class="col-xl-3 col-md-6 col-sm-6">
            <div class="card h-100 p-3 border rounded-4 shadow-sm payroll-report-kpi payroll-report-kpi-sessi">
                <div class="text-uppercase fw-bold text-muted small mb-1 payroll-report-kpi-label">Annual SESSI Contribution</div>
                <div class="fs-5 fw-bold mb-1 payroll-text-teal">
                    <?= $currency ?> <?= number_format($kpis['total_sessi'] ?? 0, 2) ?>
                </div>
                <div class="small text-muted payroll-report-kpi-sub payroll-report-kpi-sub-tight">
                    Emp: <?= $currency ?> <?= number_format($kpis['total_sessi_employee'] ?? 0, 0) ?> | Empr: <?= $currency ?> <?= number_format($kpis['total_sessi_employer'] ?? 0, 0) ?>
                </div>
            </div>
        </div>

        <!-- Income Tax Withholding -->
        <div class="col-xl-2 col-md-6 col-sm-12">
            <div class="card h-100 p-3 border rounded-4 shadow-sm payroll-report-kpi payroll-report-kpi-tax">
                <div class="text-uppercase fw-bold text-muted small mb-1 payroll-report-kpi-label">Income Tax (Sec 149)</div>
                <div class="fs-5 fw-bold mb-1 payroll-text-purple">
                    <?= $currency ?> <?= number_format($kpis['total_income_tax'] ?? 0, 2) ?>
                </div>
                <div class="small text-muted payroll-report-kpi-sub">
                    <i class="fas fa-receipt me-1 payroll-text-purple"></i> <?= (int)($kpis['tax_staff_count'] ?? 0) ?> taxed staff
                </div>
            </div>
        </div>
    </div>

    <!-- Print Container Area (for Annual Report Printing) -->
    <div id="annualReportPrintArea">
        <!-- Sub-View Content Panes -->
        <div class="tab-content" id="annualStatutoryTabContent">

            <!-- SUB-VIEW 1: Combined 12-Month Matrix -->
            <div class="tab-pane fade <?= $statutoryView === 'combined' ? 'show active' : '' ?>" id="pills-combined" role="tabpanel">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0 text-dark d-flex align-items-center">
                        <i class="fas fa-calendar-days me-2 text-primary"></i>12-Month Statutory Remittance Matrix (Tax Year <?= $selectedYear ?>)
                    </h6>
                    <span class="text-muted small">All remittances based on finalized payroll records</span>
                </div>

                <div class="table-responsive rounded-3 border mb-4">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-light">
                            <tr>
                                <th class="py-3 px-3">MONTH</th>
                                <th class="py-3 px-2 text-center">CYCLES</th>
                                <th class="py-3 px-2 text-center">STAFF</th>
                                <th class="py-3 px-3 text-end">GROSS</th>
                                <th class="py-3 px-3 text-end">NET DISBURSED</th>
                                <th class="py-3 px-3 text-end text-warning">EOBI TOTAL</th>
                                <th class="py-3 px-3 text-end payroll-text-teal">SESSI TOTAL</th>
                                <th class="py-3 px-3 text-end payroll-text-purple">INCOME TAX</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($monthly as $m): ?>
                                <tr>
                                    <td class="px-3 fw-bold text-dark">
                                        <?= htmlspecialchars($m['payroll_month']) ?>
                                    </td>
                                    <td class="px-2 text-center">
                                        <span class="badge <?= $m['runs_count'] > 0 ? 'bg-primary-subtle text-primary' : 'bg-light text-muted' ?> rounded-pill px-2">
                                            <?= (int)$m['runs_count'] ?>
                                        </span>
                                    </td>
                                    <td class="px-2 text-center">
                                        <span class="badge <?= $m['staff_count'] > 0 ? 'bg-light text-dark border' : 'bg-light text-muted' ?> rounded-pill px-2">
                                            <?= (int)$m['staff_count'] ?>
                                        </span>
                                    </td>
                                    <td class="px-3 text-end fw-semibold text-dark">
                                        <?= number_format((float)$m['gross_amount'], 2) ?>
                                    </td>
                                    <td class="px-3 text-end fw-bold text-success">
                                        <?= number_format((float)$m['net_payable'], 2) ?>
                                    </td>
                                    <td class="px-3 text-end fw-semibold text-warning">
                                        <?= number_format((float)$m['total_eobi'], 2) ?>
                                    </td>
                                    <td class="px-3 text-end fw-semibold payroll-text-teal">
                                        <?= number_format((float)$m['total_sessi'], 2) ?>
                                    </td>
                                    <td class="px-3 text-end fw-semibold payroll-text-purple">
                                        <?= number_format((float)$m['income_tax'], 2) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td class="px-3">Grand Total (<?= $selectedYear ?>)</td>
                                <td class="px-2 text-center"><?= (int)($kpis['total_runs_count'] ?? 0) ?></td>
                                <td class="px-2 text-center"><?= (int)($kpis['unique_staff_count'] ?? 0) ?></td>
                                <td class="px-3 text-end text-dark"><?= $currency ?> <?= number_format($kpis['total_gross_payroll'] ?? 0, 2) ?></td>
                                <td class="px-3 text-end text-success"><?= $currency ?> <?= number_format($kpis['total_net_payable'] ?? 0, 2) ?></td>
                                <td class="px-3 text-end text-warning"><?= $currency ?> <?= number_format($kpis['total_eobi'] ?? 0, 2) ?></td>
                                <td class="px-3 text-end payroll-text-teal"><?= $currency ?> <?= number_format($kpis['total_sessi'] ?? 0, 2) ?></td>
                                <td class="px-3 text-end payroll-text-purple"><?= $currency ?> <?= number_format($kpis['total_income_tax'] ?? 0, 2) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <!-- SUB-VIEW 2: Annual EOBI Return -->
            <div class="tab-pane fade <?= $statutoryView === 'eobi' ? 'show active' : '' ?>" id="pills-eobi" role="tabpanel">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <h6 class="fw-bold mb-0 text-dark d-flex align-items-center">
                            <i class="fas fa-receipt me-2 text-warning"></i>Staff-Wise Annual EOBI Contribution Return (Tax Year <?= $selectedYear ?>)
                        </h6>
                        <span class="text-muted small">Statutory schedule of employee and employer EOBI deposits</span>
                    </div>
                    <?php if ($canExportPayroll): ?>
                        <a href="<?= htmlspecialchars($exportEobiUrl) ?>" class="btn btn-sm btn-outline-warning rounded-pill px-3 shadow-sm">
                            <i class="fas fa-file-csv me-1"></i>Export EOBI Return CSV
                        </a>
                    <?php endif; ?>
                </div>

                <div class="table-responsive rounded-3 border mb-4">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-light">
                            <tr>
                                <th class="py-3 px-3">EMPLOYEE</th>
                                <th class="py-3 px-3">CNIC NO</th>
                                <th class="py-3 px-3">DESIGNATION / DEPT</th>
                                <th class="py-3 px-2 text-center">MONTHS</th>
                                <th class="py-3 px-3 text-end">EMPLOYEE SHARE</th>
                                <th class="py-3 px-3 text-end">EMPLOYER SHARE</th>
                                <th class="py-3 px-3 text-end text-warning">TOTAL EOBI</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($staffEobi)): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-5 text-muted">
                                        <i class="fas fa-folder-open fs-1 d-block mb-3 opacity-25"></i>
                                        No EOBI contribution records found for Tax Year <?= $selectedYear ?>.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($staffEobi as $s): ?>
                                    <tr>
                                        <td class="px-3 fw-bold text-dark">
                                            <?= htmlspecialchars($s['staff_name']) ?>
                                            <div class="small text-muted fw-normal">Code: <?= htmlspecialchars($s['employee_code'] ?: '—') ?></div>
                                        </td>
                                        <td class="px-3 text-muted"><?= htmlspecialchars($s['cnic_no'] ?: '—') ?></td>
                                        <td class="px-3">
                                            <div class="text-dark fw-semibold"><?= htmlspecialchars($s['designation'] ?: '—') ?></div>
                                            <div class="small text-muted"><?= htmlspecialchars($s['department'] ?: '—') ?></div>
                                        </td>
                                        <td class="px-2 text-center">
                                            <span class="badge bg-light text-dark border rounded-pill px-2">
                                                <?= (int)$s['eobi_months'] ?> mo
                                            </span>
                                        </td>
                                        <td class="px-3 text-end fw-semibold text-dark"><?= number_format((float)$s['eobi_employee'], 2) ?></td>
                                        <td class="px-3 text-end fw-semibold text-dark"><?= number_format((float)$s['eobi_employer'], 2) ?></td>
                                        <td class="px-3 text-end fw-bold text-warning"><?= number_format((float)$s['total_eobi'], 2) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <?php if (!empty($staffEobi)): ?>
                            <tfoot class="table-light fw-bold">
                                <tr>
                                    <td colspan="3" class="px-3">Grand Total (<?= count($staffEobi) ?> Staff Members)</td>
                                    <td class="px-2 text-center">—</td>
                                    <td class="px-3 text-end"><?= $currency ?> <?= number_format($kpis['total_eobi_employee'] ?? 0, 2) ?></td>
                                    <td class="px-3 text-end"><?= $currency ?> <?= number_format($kpis['total_eobi_employer'] ?? 0, 2) ?></td>
                                    <td class="px-3 text-end text-warning"><?= $currency ?> <?= number_format($kpis['total_eobi'] ?? 0, 2) ?></td>
                                </tr>
                            </tfoot>
                        <?php endif; ?>
                    </table>
                </div>
            </div>

            <!-- SUB-VIEW 3: Annual SESSI Return -->
            <div class="tab-pane fade <?= $statutoryView === 'sessi' ? 'show active' : '' ?>" id="pills-sessi" role="tabpanel">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <h6 class="fw-bold mb-0 text-dark d-flex align-items-center">
                            <i class="fas fa-shield-alt me-2 text-info"></i>Staff-Wise Annual SESSI Contribution Return (Tax Year <?= $selectedYear ?>)
                        </h6>
                        <span class="text-muted small">Statutory schedule of provincial social security contributions</span>
                    </div>
                    <?php if ($canExportPayroll): ?>
                        <a href="<?= htmlspecialchars($exportSessiUrl) ?>" class="btn btn-sm btn-outline-info rounded-pill px-3 shadow-sm">
                            <i class="fas fa-file-csv me-1"></i>Export SESSI Return CSV
                        </a>
                    <?php endif; ?>
                </div>

                <div class="table-responsive rounded-3 border mb-4">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-light">
                            <tr>
                                <th class="py-3 px-3">EMPLOYEE</th>
                                <th class="py-3 px-3">CNIC NO</th>
                                <th class="py-3 px-3">DESIGNATION / DEPT</th>
                                <th class="py-3 px-2 text-center">MONTHS</th>
                                <th class="py-3 px-3 text-end">EMPLOYEE SHARE</th>
                                <th class="py-3 px-3 text-end">EMPLOYER SHARE</th>
                                <th class="py-3 px-3 text-end payroll-text-teal">TOTAL SESSI</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($staffSessi)): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-5 text-muted">
                                        <i class="fas fa-folder-open fs-1 d-block mb-3 opacity-25"></i>
                                        No SESSI contribution records found for Tax Year <?= $selectedYear ?>.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($staffSessi as $s): ?>
                                    <tr>
                                        <td class="px-3 fw-bold text-dark">
                                            <?= htmlspecialchars($s['staff_name']) ?>
                                            <div class="small text-muted fw-normal">Code: <?= htmlspecialchars($s['employee_code'] ?: '—') ?></div>
                                        </td>
                                        <td class="px-3 text-muted"><?= htmlspecialchars($s['cnic_no'] ?: '—') ?></td>
                                        <td class="px-3">
                                            <div class="text-dark fw-semibold"><?= htmlspecialchars($s['designation'] ?: '—') ?></div>
                                            <div class="small text-muted"><?= htmlspecialchars($s['department'] ?: '—') ?></div>
                                        </td>
                                        <td class="px-2 text-center">
                                            <span class="badge bg-light text-dark border rounded-pill px-2">
                                                <?= (int)$s['sessi_months'] ?> mo
                                            </span>
                                        </td>
                                        <td class="px-3 text-end fw-semibold text-dark"><?= number_format((float)$s['sessi_employee'], 2) ?></td>
                                        <td class="px-3 text-end fw-semibold text-dark"><?= number_format((float)$s['sessi_employer'], 2) ?></td>
                                        <td class="px-3 text-end fw-bold payroll-text-teal"><?= number_format((float)$s['total_sessi'], 2) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <?php if (!empty($staffSessi)): ?>
                            <tfoot class="table-light fw-bold">
                                <tr>
                                    <td colspan="3" class="px-3">Grand Total (<?= count($staffSessi) ?> Staff Members)</td>
                                    <td class="px-2 text-center">—</td>
                                    <td class="px-3 text-end"><?= $currency ?> <?= number_format($kpis['total_sessi_employee'] ?? 0, 2) ?></td>
                                    <td class="px-3 text-end"><?= $currency ?> <?= number_format($kpis['total_sessi_employer'] ?? 0, 2) ?></td>
                                    <td class="px-3 text-end payroll-text-teal"><?= $currency ?> <?= number_format($kpis['total_sessi'] ?? 0, 2) ?></td>
                                </tr>
                            </tfoot>
                        <?php endif; ?>
                    </table>
                </div>
            </div>

            <!-- SUB-VIEW 4: Income Tax Withholding Summary -->
            <div class="tab-pane fade <?= $statutoryView === 'tax' ? 'show active' : '' ?>" id="pills-tax" role="tabpanel">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <h6 class="fw-bold mb-0 text-dark d-flex align-items-center">
                            <i class="fas fa-hand-holding-dollar me-2 text-purple"></i>Staff-Wise Annual Income Tax Withholding Return (Tax Year <?= $selectedYear ?>)
                        </h6>
                        <span class="text-muted small">Statutory deductions made under Section 149 of the Income Tax Ordinance, 2001</span>
                    </div>
                    <?php if ($canExportPayroll): ?>
                        <a href="<?= htmlspecialchars($exportTaxUrl) ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3 shadow-sm">
                            <i class="fas fa-file-csv me-1"></i>Export Income Tax CSV
                        </a>
                    <?php endif; ?>
                </div>

                <div class="table-responsive rounded-3 border mb-4">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-light">
                            <tr>
                                <th class="py-3 px-3">EMPLOYEE</th>
                                <th class="py-3 px-3">CNIC NO</th>
                                <th class="py-3 px-3">DESIGNATION / DEPT</th>
                                <th class="py-3 px-2 text-center">MONTHS TAXED</th>
                                <th class="py-3 px-3 text-end">TOTAL GROSS</th>
                                <th class="py-3 px-3 text-end">NET SALARY</th>
                                <th class="py-3 px-3 text-end payroll-text-purple">TAX WITHHELD</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($staffTax)): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-5 text-muted">
                                        <i class="fas fa-folder-open fs-1 d-block mb-3 opacity-25"></i>
                                        No income tax withholding records found for Tax Year <?= $selectedYear ?>.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($staffTax as $s): ?>
                                    <tr>
                                        <td class="px-3 fw-bold text-dark">
                                            <?= htmlspecialchars($s['staff_name']) ?>
                                            <div class="small text-muted fw-normal">Code: <?= htmlspecialchars($s['employee_code'] ?: '—') ?></div>
                                        </td>
                                        <td class="px-3 text-muted"><?= htmlspecialchars($s['cnic_no'] ?: '—') ?></td>
                                        <td class="px-3">
                                            <div class="text-dark fw-semibold"><?= htmlspecialchars($s['designation'] ?: '—') ?></div>
                                            <div class="small text-muted"><?= htmlspecialchars($s['department'] ?: '—') ?></div>
                                        </td>
                                        <td class="px-2 text-center">
                                            <span class="badge <?= $s['tax_months'] > 0 ? 'bg-primary-subtle text-primary' : 'bg-light text-muted' ?> rounded-pill px-2">
                                                <?= (int)$s['tax_months'] ?> mo
                                            </span>
                                        </td>
                                        <td class="px-3 text-end fw-semibold text-dark"><?= number_format((float)$s['total_gross'], 2) ?></td>
                                        <td class="px-3 text-end fw-semibold text-success"><?= number_format((float)$s['net_salary'], 2) ?></td>
                                        <td class="px-3 text-end fw-bold payroll-text-purple"><?= number_format((float)$s['income_tax'], 2) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <?php if (!empty($staffTax)): ?>
                            <tfoot class="table-light fw-bold">
                                <tr>
                                    <td colspan="4" class="px-3">Grand Total (<?= count($staffTax) ?> Staff Members)</td>
                                    <td class="px-3 text-end text-dark"><?= $currency ?> <?= number_format($kpis['total_gross_payroll'] ?? 0, 2) ?></td>
                                    <td class="px-3 text-end text-success"><?= $currency ?> <?= number_format($kpis['total_net_payable'] ?? 0, 2) ?></td>
                                    <td class="px-3 text-end payroll-text-purple"><?= $currency ?> <?= number_format($kpis['total_income_tax'] ?? 0, 2) ?></td>
                                </tr>
                            </tfoot>
                        <?php endif; ?>
                    </table>
                </div>
            </div>

            <!-- SUB-VIEW 5: Staff Tax Withholding Certificate -->
            <div class="tab-pane fade <?= $statutoryView === 'certificate' ? 'show active' : '' ?>" id="pills-cert" role="tabpanel">
                <!-- Staff Selector Toolbar -->
                <div class="card p-3 border-0 bg-light rounded-4 mb-4 no-print">
                    <form method="GET" action="payroll.php" class="row g-3 align-items-center">
                        <input type="hidden" name="tab" value="annual">
                        <input type="hidden" name="statutory_view" value="certificate">
                        <input type="hidden" name="year" value="<?= $selectedYear ?>">
                        <input type="hidden" name="period_type" value="<?= htmlspecialchars($periodType) ?>">

                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-dark mb-1">Select Staff Member</label>
                            <select name="staff_id" class="form-select form-select-sm" id="certificateStaffSelect">
                                <?php foreach ($allStaff as $st): ?>
                                    <option value="<?= (int)$st['staff_id'] ?>" <?= ($selected_staff_id === (int)$st['staff_id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($st['staff_name']) ?> (<?= htmlspecialchars($st['employee_code'] ?: 'ID ' . $st['staff_id']) ?>) — <?= htmlspecialchars($st['designation'] ?: 'Staff') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-2 align-self-end">
                            <button type="submit" class="btn btn-sm btn-primary rounded-pill px-3 shadow-sm w-100">
                                <i class="fas fa-id-card me-1"></i>Generate
                            </button>
                        </div>

                        <div class="col-md-6 align-self-end text-md-end">
                            <?php if ($canExportPayroll && $staff_tax_certificate['has_records']): ?>
                                <a href="<?= htmlspecialchars($exportCertUrl) ?>" class="btn btn-sm btn-outline-success rounded-pill px-2 shadow-sm me-1">
                                    <i class="fas fa-file-csv me-1"></i>CSV
                                </a>
                                <a href="print_tax_certificate.php?type=tax&staff_id=<?= (int)$selected_staff_id ?>&year=<?= $selectedYear ?>&period_type=<?= $periodType ?>" target="_blank" class="btn btn-sm btn-primary rounded-pill px-2 shadow-sm me-1">
                                    <i class="fas fa-print me-1"></i>Tax Cert
                                </a>
                                <a href="print_tax_certificate.php?type=eobi&staff_id=<?= (int)$selected_staff_id ?>&year=<?= $selectedYear ?>&period_type=<?= $periodType ?>" target="_blank" class="btn btn-sm btn-outline-warning rounded-pill px-2 shadow-sm me-1">
                                    <i class="fas fa-receipt me-1"></i>EOBI Cert
                                </a>
                                <a href="print_tax_certificate.php?type=sessi&staff_id=<?= (int)$selected_staff_id ?>&year=<?= $selectedYear ?>&period_type=<?= $periodType ?>" target="_blank" class="btn btn-sm btn-outline-info rounded-pill px-2 shadow-sm">
                                    <i class="fas fa-shield-alt me-1"></i>SESSI Cert
                                </a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>

                <!-- Printable Certificate Card -->
                <?php if ($staff_tax_certificate['has_records']): ?>
                    <?php
                    $certStaff = $staff_tax_certificate['staff'];
                    $certInst = $staff_tax_certificate['institution'];
                    $certTotals = $staff_tax_certificate['totals'];
                    $certMonthly = $staff_tax_certificate['monthly_schedule'];
                    ?>
                    <div id="taxCertificatePrintArea">
                        <div class="annual-tax-certificate p-4 p-md-5 bg-white border rounded-4 shadow-sm mb-4">
                            <!-- Certificate Header -->
                            <div class="text-center pb-4 mb-4 border-bottom position-relative">
                                <div class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-3 py-1 mb-2 fw-semibold">
                                    Official Statutory Form — Section 149
                                </div>
                                <h4 class="fw-bold text-dark mb-1 text-uppercase">
                                    Certificate of Collection / Deduction of Income Tax
                                </h4>
                                <div class="text-muted small mb-2">
                                    Issued under Section 149 of the Income Tax Ordinance, 2001
                                </div>
                                <div class="fw-bold fs-6 text-dark">
                                    <?= htmlspecialchars($certInst['institution_name'] ?? 'Educational Institution') ?>
                                </div>
                                <div class="text-muted small">
                                    <?= htmlspecialchars($certInst['address'] ?? '') ?>
                                    <?= !empty($certInst['phone']) ? (' | Phone: ' . htmlspecialchars($certInst['phone'])) : '' ?>
                                </div>
                            </div>

                            <!-- Certificate Meta & Employee Info -->
                            <div class="row g-3 mb-4">
                                <div class="col-md-6">
                                    <div class="p-3 bg-light rounded-3 h-100">
                                        <div class="text-uppercase fw-bold small text-muted mb-2 border-bottom pb-1">Employee Particulars</div>
                                        <table class="table table-sm table-borderless mb-0 small">
                                            <tr>
                                                <td class="text-muted w-35 py-1">Name:</td>
                                                <td class="fw-bold text-dark py-1"><?= htmlspecialchars($certStaff['name'] ?? '—') ?></td>
                                            </tr>
                                            <tr>
                                                <td class="text-muted py-1">Employee Code:</td>
                                                <td class="fw-semibold text-dark py-1"><?= htmlspecialchars($certStaff['employee_code'] ?? '—') ?></td>
                                            </tr>
                                            <tr>
                                                <td class="text-muted py-1">CNIC No:</td>
                                                <td class="fw-semibold text-dark py-1"><?= htmlspecialchars($certStaff['cnic'] ?? '—') ?></td>
                                            </tr>
                                            <tr>
                                                <td class="text-muted py-1">Designation:</td>
                                                <td class="fw-semibold text-dark py-1"><?= htmlspecialchars($certStaff['designation'] ?? '—') ?></td>
                                            </tr>
                                            <tr>
                                                <td class="text-muted py-1">Program Group:</td>
                                                <td class="fw-semibold text-dark py-1"><?= htmlspecialchars($certStaff['department_name'] ?? '—') ?></td>
                                            </tr>
                                        </table>
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <div class="p-3 bg-light rounded-3 h-100">
                                        <div class="text-uppercase fw-bold small text-muted mb-2 border-bottom pb-1">Certificate Details</div>
                                        <table class="table table-sm table-borderless mb-0 small">
                                            <tr>
                                                <td class="text-muted w-40 py-1">Certificate Ref:</td>
                                                <td class="fw-bold text-primary py-1"><?= htmlspecialchars($staff_tax_certificate['certificate_number']) ?></td>
                                            </tr>
                                            <tr>
                                                <td class="text-muted py-1">Tax Year:</td>
                                                <td class="fw-bold text-dark py-1"><?= $selectedYear ?> (12-Month Period)</td>
                                            </tr>
                                            <tr>
                                                <td class="text-muted py-1">Date of Issue:</td>
                                                <td class="fw-semibold text-dark py-1"><?= htmlspecialchars(formatDisplayDate($staff_tax_certificate['issue_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></td>
                                            </tr>
                                            <tr>
                                                <td class="text-muted py-1">Months Disbursed:</td>
                                                <td class="fw-semibold text-dark py-1"><?= (int)$staff_tax_certificate['months_count'] ?> month(s)</td>
                                            </tr>
                                            <tr>
                                                <td class="text-muted py-1">Statutory Status:</td>
                                                <td class="py-1">
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2">
                                                        <i class="fas fa-check-circle me-1"></i>Verified &amp; Finalized
                                                    </span>
                                                </td>
                                            </tr>
                                        </table>
                                    </div>
                                </div>
                            </div>

                            <!-- Annual Summary Grid -->
                            <div class="row g-2 mb-4">
                                <div class="col-md-3 col-6">
                                    <div class="p-3 border rounded-3 bg-light text-center">
                                        <div class="small text-muted mb-1 text-uppercase fw-bold">Gross Emoluments</div>
                                        <div class="fw-bold fs-6 text-dark"><?= $currency ?> <?= number_format($certTotals['total_gross'], 2) ?></div>
                                    </div>
                                </div>
                                <div class="col-md-3 col-6">
                                    <div class="p-3 border rounded-3 bg-light text-center">
                                        <div class="small text-muted mb-1 text-uppercase fw-bold">Taxable Emoluments</div>
                                        <div class="fw-bold fs-6 text-dark"><?= $currency ?> <?= number_format($certTotals['total_taxable_income'], 2) ?></div>
                                    </div>
                                </div>
                                <div class="col-md-3 col-6">
                                    <div class="p-3 border rounded-3 bg-light text-center">
                                        <div class="small text-muted mb-1 text-uppercase fw-bold">Tax Withheld &amp; Paid</div>
                                        <div class="fw-bold fs-6 payroll-text-purple"><?= $currency ?> <?= number_format($certTotals['total_income_tax'], 2) ?></div>
                                    </div>
                                </div>
                                <div class="col-md-3 col-6">
                                    <div class="p-3 border rounded-3 bg-light text-center">
                                        <div class="small text-muted mb-1 text-uppercase fw-bold">Net Remuneration</div>
                                        <div class="fw-bold fs-6 text-success"><?= $currency ?> <?= number_format($certTotals['total_net_salary'], 2) ?></div>
                                    </div>
                                </div>
                            </div>

                            <!-- 12-Month Schedule Table -->
                            <div class="table-responsive rounded-3 border mb-4">
                                <table class="table table-sm table-hover align-middle mb-0 small">
                                    <thead class="bg-light">
                                        <tr>
                                            <th class="py-2 px-3">PERIOD</th>
                                            <th class="py-2 px-2">RUN DATE</th>
                                            <th class="py-2 px-3 text-end">GROSS SALARY</th>
                                            <th class="py-2 px-3 text-end">BASIC</th>
                                            <th class="py-2 px-3 text-end">ALLOWANCES</th>
                                            <th class="py-2 px-3 text-end">DEDUCTIONS</th>
                                            <th class="py-2 px-3 text-end payroll-text-purple">TAX WITHHELD</th>
                                            <th class="py-2 px-3 text-end text-success">NET DISBURSED</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($certMonthly as $row): ?>
                                            <tr>
                                                <td class="px-3 fw-bold text-dark"><?= htmlspecialchars($row['payroll_month']) ?></td>
                                                <td class="px-2 text-muted"><?= htmlspecialchars(formatDisplayDate($row['run_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></td>
                                                <td class="px-3 text-end text-dark"><?= number_format($row['gross_salary'], 2) ?></td>
                                                <td class="px-3 text-end text-muted"><?= number_format($row['basic_salary'], 2) ?></td>
                                                <td class="px-3 text-end text-muted"><?= number_format($row['total_allowances'], 2) ?></td>
                                                <td class="px-3 text-end text-danger"><?= number_format($row['total_deductions'], 2) ?></td>
                                                <td class="px-3 text-end fw-bold payroll-text-purple"><?= number_format($row['income_tax'], 2) ?></td>
                                                <td class="px-3 text-end fw-bold text-success"><?= number_format($row['net_salary'], 2) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                    <tfoot class="table-light fw-bold">
                                        <tr>
                                            <td colspan="2" class="px-3">Annual Total (<?= count($certMonthly) ?> Cycles)</td>
                                            <td class="px-3 text-end text-dark"><?= $currency ?> <?= number_format($certTotals['total_gross'], 2) ?></td>
                                            <td class="px-3 text-end"><?= number_format($certTotals['total_basic'], 2) ?></td>
                                            <td class="px-3 text-end"><?= number_format($certTotals['total_allowances'], 2) ?></td>
                                            <td class="px-3 text-end text-danger"><?= number_format($certTotals['total_deductions'], 2) ?></td>
                                            <td class="px-3 text-end payroll-text-purple"><?= $currency ?> <?= number_format($certTotals['total_income_tax'], 2) ?></td>
                                            <td class="px-3 text-end text-success"><?= $currency ?> <?= number_format($certTotals['total_net_salary'], 2) ?></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>

                            <!-- Statutory Certification Statement -->
                            <div class="alert alert-light border rounded-3 p-3 mb-5 small text-muted">
                                <i class="fas fa-stamp me-2 text-primary"></i>
                                <strong>Statutory Certification:</strong> It is certified that the sum of
                                <strong class="text-dark"><?= $currency ?> <?= number_format($certTotals['total_income_tax'], 2) ?></strong>
                                has been deducted at source under Section 149 of the Income Tax Ordinance, 2001 from the salary of the aforementioned employee during Tax Year <?= $selectedYear ?> and has been remitted to the credit of the Federal Government.
                            </div>

                            <!-- Signatory Blocks -->
                            <div class="row pt-4 text-center">
                                <div class="col-4">
                                    <div class="border-top pt-2 mx-3">
                                        <div class="fw-bold small text-dark">Prepared By</div>
                                        <div class="text-muted extra-small">Payroll Officer</div>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="border-top pt-2 mx-3">
                                        <div class="fw-bold small text-dark">Verified By</div>
                                        <div class="text-muted extra-small">Accounts / Finance Officer</div>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="border-top pt-2 mx-3">
                                        <div class="fw-bold small text-dark">Authorized Signatory</div>
                                        <div class="text-muted extra-small">Principal / Head of Institution</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="text-center py-5 text-muted border rounded-4 bg-light">
                        <i class="fas fa-user-slash fs-1 d-block mb-3 opacity-25"></i>
                        <h5>No Finalized Payroll Records Found</h5>
                        <p class="small mb-0">The selected staff member has no finalized or disbursed payroll cycles in Tax Year <?= $selectedYear ?>.</p>
                    </div>
                <?php endif; ?>
            </div>

        </div>
    </div>
</div>
