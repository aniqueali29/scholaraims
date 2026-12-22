<?php
/**
 * ScholarAIMS - Staff Payroll & EOBI Presentation Layout Shell
 * View Partial
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Staff Payroll &amp; EOBI — ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/ui_typography.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/ui_components.css?v=<?= getAssetVersion() ?>">
    <?php include __DIR__ . '/../layout/direct_entry_tour_head.php'; ?>
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time() ?>">
    <link rel="stylesheet" href="assets/css/fees.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/payroll.css?v=<?= getAssetVersion() ?>">
</head>
<body>

<?php include('../includes/layout/nav.php'); ?>

<link rel="stylesheet" href="assets/css/finance_workspace.css?v=<?= filemtime(__DIR__ . '/../../assets/css/finance_workspace.css') ?>">
<div class="sa-module-page finance-workspace finance-container" data-tour="payroll-container" data-can-print-slips="<?= checkPermission('payroll_print') ? '1' : '0' ?>">

    <?php
    require_once __DIR__ . '/../layout/page_header.php';
    ob_start();
    ?>
    <button type="button" class="btn btn-primary rounded-pill px-4 shadow-sm fw-bold" data-bs-toggle="modal" data-bs-target="#compilePayrollModal" data-tour="payroll-btn-run">
        <i class="fas fa-calculator me-2"></i>Run Monthly Payroll
    </button>
    <?php
    $payrollHeaderActions = ob_get_clean();
    renderPageHeader([
        'icon' => 'fas fa-money-check-alt',
        'title' => 'Staff payroll',
        'subtitle' => 'Manage salaries, allowances, EOBI contributions and bank transfers.',
        'actions' => $payrollHeaderActions,
    ]);
    ?>

    <!-- Overview Metrics Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card payroll-card p-3" data-tour="payroll-kpi-net">
                <div class="text-uppercase fw-bold mb-1 payroll-metric-label">Latest net payroll</div>
                <div class="fw-bold text-primary mb-1 payroll-metric-val">
                    <?= INST_CURRENCY_SYMBOL ?> <?= number_format($total_payroll_volume, 2) ?>
                </div>
                <div class="small text-muted payroll-metric-sub"><i class="fas fa-check-circle me-1 text-success"></i> Disbursed / Net Payable</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card payroll-card p-3" data-tour="payroll-kpi-staff">
                <div class="text-uppercase fw-bold mb-1 payroll-metric-label">Configured staff</div>
                <div class="fw-bold text-success mb-1 payroll-metric-val">
                    <?= $total_configured_staff ?> <small class="text-muted fw-normal">/ <?= count($staff_users) ?> staff</small>
                </div>
                <div class="small text-muted payroll-metric-sub"><i class="fas fa-users me-1"></i> Active salary structures</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card payroll-card p-3" data-tour="payroll-kpi-eobi">
                <div class="text-uppercase fw-bold mb-1 payroll-metric-label">Monthly EOBI</div>
                <div class="fw-bold text-warning mb-1 payroll-metric-val">
                    <?= INST_CURRENCY_SYMBOL ?> <?= number_format($total_eobi_remittance, 2) ?>
                </div>
                <div class="small text-muted payroll-metric-sub"><i class="fas fa-university me-1 text-warning"></i> Employee + employer share</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card payroll-card p-3" data-tour="payroll-kpi-wage">
                <div class="text-uppercase fw-bold mb-1 payroll-metric-label">Wage ceiling</div>
                <div class="fw-bold text-info mb-1 payroll-metric-val">
                    Configured
                </div>
                <div class="small text-muted payroll-metric-sub"><i class="fas fa-shield-alt me-1 text-info"></i> Active institution policy</div>
            </div>
        </div>
    </div>

    <!-- Navigation Pills -->
    <ul class="nav nav-pills mb-4 payroll-tabbar" id="payrollTabs" role="tablist" data-tour="payroll-tabs">
        <li class="nav-item">
            <button class="nav-link <?= $active_tab == 'runs' ? 'active' : '' ?> rounded-pill" data-bs-toggle="tab" data-bs-target="#tab-runs" data-payroll-tab="runs" data-tour="payroll-tab-runs">
                <i class="fas fa-calendar-alt me-2"></i>Monthly Compilation Runs
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab == 'structures' ? 'active' : '' ?> rounded-pill" data-bs-toggle="tab" data-bs-target="#tab-structures" data-payroll-tab="structures" data-tour="payroll-tab-structures">
                <i class="fas fa-sliders-h me-2"></i>Structures
            </button>
        </li>
        <li class="nav-item">
            <a class="nav-link rounded-pill" href="finance_settings.php?tab=salary_policy" data-module="finance_settings?tab=salary_policy">
                <i class="fas fa-gear me-2"></i>Salary Policy
            </a>
        </li>

        <li class="nav-item">
            <button class="nav-link <?= $active_tab == 'loans' ? 'active' : '' ?> rounded-pill" data-bs-toggle="tab" data-bs-target="#tab-loans" data-payroll-tab="loans" data-tour="payroll-tab-loans">
                <i class="fas fa-hand-holding-dollar me-2"></i>Loans
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab == 'bank' ? 'active' : '' ?> rounded-pill" data-bs-toggle="tab" data-bs-target="#tab-bank" data-payroll-tab="bank" data-tour="payroll-tab-bank">
                <i class="fas fa-university me-2"></i>Bank Transfer Schedule
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab == 'eobi' ? 'active' : '' ?> rounded-pill" data-bs-toggle="tab" data-bs-target="#tab-eobi" data-payroll-tab="eobi" data-tour="payroll-tab-eobi">
                <i class="fas fa-receipt me-2"></i>EOBI Statutory Schedule
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab == 'reports' ? 'active' : '' ?> rounded-pill" data-bs-toggle="tab" data-bs-target="#tab-reports" data-payroll-tab="reports" data-tour="payroll-tab-reports">
                <i class="fas fa-chart-pie me-2"></i>Payroll &amp; Statutory Reports
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab == 'annual' ? 'active' : '' ?> rounded-pill" data-bs-toggle="tab" data-bs-target="#tab-annual" data-payroll-tab="annual" data-tour="payroll-tab-annual">
                <i class="fas fa-file-invoice-dollar me-2"></i>Annual Returns &amp; Certificates
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab == 'pf' ? 'active' : '' ?> rounded-pill" data-bs-toggle="tab" data-bs-target="#tab-pf" data-payroll-tab="pf">
                <i class="fas fa-piggy-bank me-2"></i>Provident Fund
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab == 'bank_letters' ? 'active' : '' ?> rounded-pill" data-bs-toggle="tab" data-bs-target="#tab-bank-letters" data-payroll-tab="bank_letters">
                <i class="fas fa-envelope-open-text me-2"></i>Bank Letters
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab == 'advances' ? 'active' : '' ?> rounded-pill" data-bs-toggle="tab" data-bs-target="#tab-advances" data-payroll-tab="advances">
                <i class="fas fa-hand-holding-dollar me-2"></i>Advances &amp; Loans
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab == 'historical' ? 'active' : '' ?> rounded-pill" data-bs-toggle="tab" data-bs-target="#tab-historical" data-payroll-tab="historical">
                <i class="fas fa-database me-2"></i>Historical DBF
            </button>
        </li>
    </ul>

    <!-- Tab Contents -->
    <div class="tab-content">

        <!-- TAB 1: Monthly Compilation Runs -->
        <div class="tab-pane fade <?= $active_tab == 'runs' ? 'show active' : '' ?>" id="tab-runs">
            <div class="card payroll-card p-4">
                <div class="d-flex flex-wrap gap-3 justify-content-between align-items-center mb-4">
                    <h5 class="fw-bold mb-0 text-dark">Monthly payroll registers</h5>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" id="btnOpenMonthAdjustmentsModal" data-bs-toggle="modal" data-bs-target="#monthAdjustmentsModal" data-tour="payroll-btn-adjustments">
                            <i class="fas fa-calendar-check me-1"></i>Leave &amp; Adjustments
                        </button>
                        <?php if ($canExportPayroll): ?>
                            <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3" id="btnExportPayroll" data-payroll-action="preview-payroll-report" data-tour="payroll-btn-export">
                                <i class="fas fa-file-excel me-1"></i>Export Payroll
                            </button>
                        <?php endif; ?>
                        <span class="badge bg-light text-dark px-3 py-2 rounded-pill border">Showing Last 12 Cycles</span>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 payroll-runs-table" data-tour="payroll-runs-table">
                        <thead class="bg-light">
                            <tr>
                                <th class="py-3 px-3">RUN PERIOD</th>
                                <th class="py-3 px-3">STAFF COUNT</th>
                                <th class="py-3 px-3">TOTAL GROSS</th>
                                <th class="py-3 px-3">DEDUCTIONS</th>
                                <th class="py-3 px-3">NET PAYABLE</th>
                                <th class="py-3 px-3">EOBI TOTAL</th>
                                <th class="py-3 px-3">SESSI TOTAL</th>
                                <th class="py-3 px-3">STATUS</th>
                                <th class="py-3 px-3 text-end">ACTIONS</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($payroll_runs)): ?>
                                <tr>
                                    <td colspan="9" class="text-center py-5 text-muted">
                                        <i class="fas fa-receipt fs-1 d-block mb-3 opacity-25"></i>
                                        No monthly payroll runs found. Click "Run Monthly Payroll" above to compile.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($payroll_runs as $run): ?>
                                    <tr>
                                        <td class="px-3 fw-bold text-dark">
                                             <?= htmlspecialchars($run['payroll_month'] . ' ' . $run['payroll_year']) ?>
                                            <div class="small text-muted fw-normal">Run Date: <?= htmlspecialchars(formatDisplayDate($run['run_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></div>
                                        </td>
                                        <td class="px-3 fw-bold"><?= (int)$run['total_staff_count'] ?></td>
                                        <td class="px-3 fw-bold text-primary"><?= INST_CURRENCY_SYMBOL ?> <?= number_format($run['total_gross_amount'], 2) ?></td>
                                        <td class="px-3 text-danger"><?= INST_CURRENCY_SYMBOL ?> <?= number_format($run['total_deductions_amount'], 2) ?></td>
                                        <td class="px-3 fw-bold text-success fs-6"><?= INST_CURRENCY_SYMBOL ?> <?= number_format($run['total_net_payable'], 2) ?></td>
                                        <td class="px-3 fw-bold text-warning"><?= INST_CURRENCY_SYMBOL ?> <?= number_format($run['total_eobi_employee'] + $run['total_eobi_employer'], 2) ?></td>
                                        <td class="px-3 fw-bold text-info"><?= INST_CURRENCY_SYMBOL ?> <?= number_format(($run['total_sessi_employee'] ?? 0) + ($run['total_sessi_employer'] ?? 0), 2) ?></td>
                                        <td class="px-3">
                                            <?php if ($run['status'] === 'finalized'): ?>
                                                <span class="badge bg-success px-3 py-1.5 rounded-pill"><i class="fas fa-lock me-1"></i>Finalized</span>
                                            <?php else: ?>
                                                <span class="badge bg-warning text-dark px-3 py-1.5 rounded-pill"><i class="fas fa-edit me-1"></i>Draft</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 text-end payroll-run-actions-cell" data-tour="payroll-run-actions">
                                            <div class="dropdown payroll-run-actions">
                                                <button type="button"
                                                        class="btn btn-sm payroll-action-menu-btn"
                                                        data-bs-toggle="dropdown"
                                                        data-bs-boundary="viewport"
                                                        data-bs-popper-config='{"strategy":"fixed"}'
                                                        aria-expanded="false"
                                                        aria-label="Payroll run actions">
                                                    <i class="fas fa-ellipsis-v"></i>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end payroll-action-menu shadow border-0">
                                                    <li>
                                                        <button type="button" class="dropdown-item btn-view-summary" data-run-id="<?= (int)$run['id'] ?>">
                                                            <i class="fas fa-eye text-primary"></i>
                                                            <span>Summary</span>
                                                        </button>
                                                    </li>
                                                    <li>
                                                        <button type="button" class="dropdown-item btn-view-eobi" data-run-id="<?= (int)$run['id'] ?>">
                                                            <i class="fas fa-receipt text-info"></i>
                                                            <span>EOBI Statutory Schedule</span>
                                                        </button>
                                                    </li>
                                                    <li>
                                                        <button type="button" class="dropdown-item btn-view-sessi" data-run-id="<?= (int)$run['id'] ?>">
                                                            <i class="fas fa-shield-alt text-success"></i>
                                                            <span>SESSI Schedule</span>
                                                        </button>
                                                    </li>
                                                    <li>
                                                        <button type="button" class="dropdown-item btn-view-cheque" data-run-id="<?= (int)$run['id'] ?>">
                                                            <i class="fas fa-money-check-alt text-success"></i>
                                                            <span>Cheque Register</span>
                                                        </button>
                                                    </li>
                                                    <?php if ($run['status'] === 'draft'): ?>
                                                        <li><hr class="dropdown-divider"></li>
                                                        <li>
                                                            <button type="button" class="dropdown-item text-success fw-semibold btn-finalize-run" data-run-id="<?= (int)$run['id'] ?>">
                                                                <i class="fas fa-check"></i>
                                                                <span>Lock Payroll</span>
                                                            </button>
                                                        </li>
                                                    <?php endif; ?>
                                                </ul>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TAB 2: Structures Setup -->
        <div class="tab-pane fade <?= $active_tab == 'structures' ? 'show active' : '' ?>" id="tab-structures">
            <div class="row g-4">
                <!-- Configuration Form -->
                <div class="col-lg-5">
                    <div class="card payroll-card p-4" data-tour="payroll-struct-card">
                        <h5 class="fw-bold mb-3 text-dark d-flex align-items-center">
                            <i class="fas fa-sliders-h me-2 text-primary"></i>Configure Staff Salary
                        </h5>
                        <p class="text-muted small mb-4">Enter the gross salary. Allowances are dynamically allocated using the institution payroll formula.</p>

                        <form id="salaryStructureForm" method="POST" data-ajax-self="true" data-tour="payroll-struct-form">
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-dark">Staff Member *</label>
                                <select class="form-select rounded-3 bg-light border-0" name="staff_id" id="structStaffSelect" required>
                                    <option value="">Choose Staff Member...</option>
                                    <?php foreach ($staff_users as $su): ?>
                                        <?php $hasProfile = in_array((int)$su['id'], $configured_staff_ids ?? [], true); ?>
                                        <option value="<?= (int)$su['id'] ?>">
                                            <?= htmlspecialchars($su['name']) ?> (<?= htmlspecialchars($su['designation'] ?: ucfirst($su['role'])) ?>)<?= !$hasProfile ? ' — Needs Setup' : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-dark">Employee Code</label>
                                    <input type="text" class="form-control rounded-3 bg-light border-0" name="employee_code" placeholder="e.g. EMP-101">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-dark">Monthly Gross Pay (PKR) *</label>
                                    <input type="number" step="0.01" class="form-control rounded-3 bg-light border-0 fw-bold text-primary" name="gross_salary" id="grossSalaryInput" placeholder="100,000" required data-tour="payroll-gross-input">
                                </div>
                            </div>

                            <!-- Dynamic Allocation Preview -->
                            <div class="p-3 bg-light rounded-4 mb-3 border" data-tour="payroll-breakdown-preview">
                                <div class="small fw-bold text-muted mb-2 text-uppercase payroll-preview-label">Live Allocation Preview</div>
                                <div class="d-flex flex-wrap gap-1">
                                    <span class="breakdown-badge bg-basic">Basic: <strong id="lblBasic">Rs. 0</strong></span>
                                    <span class="breakdown-badge bg-house">House: <strong id="lblHouse">Rs. 0</strong></span>
                                    <span class="breakdown-badge bg-medical">Medical: <strong id="lblMedical">Rs. 0</strong></span>
                                    <span class="breakdown-badge bg-conv">Conv: <strong id="lblConv">Rs. 0</strong></span>
                                    <span class="breakdown-badge bg-utility">Utility: <strong id="lblUtility">Rs. 0</strong></span>
                                </div>
                            </div>

                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-dark">Evening Shift Allowance</label>
                                    <input type="number" step="0.01" class="form-control rounded-3 bg-light border-0" name="evening_allowance" value="0.00">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-dark">Special Allowance</label>
                                    <input type="number" step="0.01" class="form-control rounded-3 bg-light border-0" name="special_allowance" value="0.00">
                                </div>
                            </div>

                            <div class="row g-2 mb-3">
                                <div class="col-7">
                                    <label class="form-label small fw-bold text-dark">EOBI Statutory Slab</label>
                                    <select class="form-select rounded-3 bg-light border-0" name="eobi_slab_id">
                                        <option value="">Default active EOBI policy</option>
                                        <?php foreach ($eobi_slabs as $sl): ?>
                                            <option value="<?= (int)$sl['id'] ?>">
                                                <?= htmlspecialchars($sl['slab_name']) ?> (Rs. <?= (int)$sl['employee_fixed_amount'] ?> / <?= (int)$sl['employer_fixed_amount'] ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-5">
                                    <label class="form-label small fw-bold text-dark">EOBI Status</label>
                                    <select class="form-select rounded-3 bg-light border-0" name="is_eobi_exempt">
                                        <option value="0">Enrolled (Deduct 1%)</option>
                                        <option value="1">Exempt / Age 60+</option>
                                    </select>
                                </div>
                            </div>

                            <div class="row g-2 mb-4">
                                <div class="col-4">
                                    <label class="form-label small fw-bold text-dark">Disbursement</label>
                                    <select class="form-select rounded-3 bg-light border-0" name="disbursement_mode">
                                        <option value="Bank" selected>Bank</option>
                                        <option value="Cash">Cash</option>
                                        <option value="Cheque">Cheque</option>
                                    </select>
                                </div>
                                <div class="col-8">
                                    <label class="form-label small fw-bold text-dark">Bank Account #</label>
                                    <input type="text" class="form-control rounded-3 bg-light border-0" name="bank_account_no" placeholder="PK12ALFH0000000000">
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary w-100 rounded-pill py-2.5 fw-bold shadow-sm">
                                <i class="fas fa-save me-2"></i>Save Salary Structure
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Configured Structures List -->
                <div class="col-lg-7">
                    <div class="card payroll-card p-4">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                            <h5 class="fw-bold mb-0 text-dark">Configured staff Salary Profiles</h5>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <?php if (!empty($missing_salary_count) && $missing_salary_count > 0): ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2.5 py-1.5 rounded-pill fw-semibold" id="missingSalaryIndicator" title="Active staff members without a configured salary structure">
                                        <i class="fas fa-exclamation-circle me-1"></i><?= (int)$missing_salary_count ?> active staff <?= $missing_salary_count === 1 ? 'needs' : 'need' ?> salary setup
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2.5 py-1.5 rounded-pill fw-semibold" id="missingSalaryIndicator">
                                        <i class="fas fa-check-circle me-1"></i>All active staff configured
                                    </span>
                                <?php endif; ?>
                                <span class="badge bg-light text-primary px-3 py-1.5 rounded-pill border fw-bold" id="totalActiveProfilesBadge">
                                    <span id="activeProfilesCountVal"><?= count($salary_structures) ?></span> Active Profiles
                                </span>
                            </div>
                        </div>

                        <!-- Global Search Bar -->
                        <div class="row g-2 mb-3 align-items-center">
                            <div class="col-md-7 col-12">
                                <div class="input-group input-group-sm">
                                    <input type="text" class="form-control bg-light shadow-none" id="salaryProfileSearchInput" placeholder="Search by name, role, designation, mode..." autocomplete="off">
                                    <button class="btn btn-outline-secondary border d-none" type="button" id="btnClearSalarySearch" title="Clear search"><i class="fas fa-times"></i></button>
                                </div>
                            </div>
                            <div class="col-md-5 col-12 text-md-end text-muted small" id="salaryProfileCountSummary">
                                Showing 1 to <?= min(20, count($salary_structures)) ?> of <?= count($salary_structures) ?> profiles
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0" id="salaryProfilesTable">
                                <thead class="bg-light">
                                    <tr>
                                        <th class="py-3 px-3">STAFF MEMBER</th>
                                        <th class="py-3 px-3">GROSS PAY</th>
                                        <th class="py-3 px-3">BASIC</th>
                                        <th class="py-3 px-3">EOBI SLAB</th>
                                        <th class="py-3 px-3">MODE</th>
                                    </tr>
                                </thead>
                                <tbody id="salaryProfilesTableBody">
                                    <?php if (empty($salary_structures)): ?>
                                        <tr>
                                            <td colspan="5" class="text-center py-5 text-muted" id="salaryProfilesEmptyRow">
                                                No staff salary structures configured yet.
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php
                                            $initial_display_structures = array_slice($salary_structures, 0, 20);
                                            foreach ($initial_display_structures as $str):
                                        ?>
                                            <tr>
                                                <td class="px-3">
                                                    <div class="fw-bold text-dark"><?= htmlspecialchars($str['staff_name']) ?></div>
                                                    <div class="small text-muted"><?= htmlspecialchars($str['user_designation'] ?: ucfirst($str['staff_role'])) ?></div>
                                                </td>
                                                <td class="px-3 fw-bold text-primary"><?= INST_CURRENCY_SYMBOL ?> <?= number_format($str['gross_salary'], 2) ?></td>
                                                <td class="px-3 text-dark"><?= INST_CURRENCY_SYMBOL ?> <?= number_format($str['basic_salary'], 2) ?></td>
                                                <td class="px-3">
                                                    <?php if ($str['is_eobi_exempt']): ?>
                                                        <span class="badge bg-secondary">Exempt</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-info text-dark"><?= htmlspecialchars($str['slab_name'] ?: 'Tier 5 (Statutory)') ?></span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="px-3">
                                                    <span class="badge <?= $str['disbursement_mode'] === 'Bank' ? 'bg-success' : 'bg-warning text-dark' ?>">
                                                        <?= htmlspecialchars($str['disbursement_mode']) ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- Clean Pagination Footer -->
                        <div class="d-flex flex-wrap justify-content-between align-items-center pt-3 border-top mt-3" id="salaryProfilesPaginationWrapper" style="<?= count($salary_structures) <= 20 ? 'display:none;' : '' ?>">
                            <div class="text-muted small" id="salaryProfilesPaginationInfo">
                                Page 1 of <?= max(1, (int)ceil(count($salary_structures) / 20)) ?>
                            </div>
                            <nav aria-label="Salary profiles pagination">
                                <ul class="pagination pagination-sm m-0 border-0" id="salaryProfilesPaginationList">
                                    <!-- Rendered dynamically by JS -->
                                </ul>
                            </nav>
                        </div>
                    </div>
                </div>
            </div>
        </div>


        <!-- TAB 3: Staff Loans & Advances -->
        <div class="tab-pane fade <?= $active_tab == 'loans' ? 'show active' : '' ?>" id="tab-loans">
            <div class="row g-3 mb-4">
                <div class="col-md-3">
                    <div class="card payroll-card p-3">
                        <div class="text-uppercase fw-bold mb-1 payroll-metric-label">Active Accounts</div>
                        <div class="fw-bold text-primary mb-1 payroll-metric-val"><?= (int)($loan_summary['active_accounts'] ?? 0) ?></div>
                        <div class="small text-muted payroll-metric-sub"><i class="fas fa-user-check me-1 text-primary"></i>Recoverable loans/advances</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card payroll-card p-3">
                        <div class="text-uppercase fw-bold mb-1 payroll-metric-label">Principal Issued</div>
                        <div class="fw-bold text-dark mb-1 payroll-metric-val"><?= INST_CURRENCY_SYMBOL ?> <?= number_format((float)($loan_summary['principal_total'] ?? 0), 2) ?></div>
                        <div class="small text-muted payroll-metric-sub"><i class="fas fa-file-invoice-dollar me-1"></i>Total loan value</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card payroll-card p-3">
                        <div class="text-uppercase fw-bold mb-1 payroll-metric-label">Recovered</div>
                        <div class="fw-bold text-success mb-1 payroll-metric-val"><?= INST_CURRENCY_SYMBOL ?> <?= number_format((float)($loan_summary['recovered_total'] ?? 0), 2) ?></div>
                        <div class="small text-muted payroll-metric-sub"><i class="fas fa-check-circle me-1 text-success"></i>Posted recoveries</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card payroll-card p-3">
                        <div class="text-uppercase fw-bold mb-1 payroll-metric-label">Outstanding</div>
                        <div class="fw-bold text-danger mb-1 payroll-metric-val"><?= INST_CURRENCY_SYMBOL ?> <?= number_format((float)($loan_summary['outstanding_total'] ?? 0), 2) ?></div>
                        <div class="small text-muted payroll-metric-sub"><i class="fas fa-scale-balanced me-1 text-danger"></i>Balance to recover</div>
                    </div>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card payroll-card p-4">
                        <h5 class="fw-bold mb-3 text-dark d-flex align-items-center">
                            <i class="fas fa-hand-holding-dollar me-2 text-primary"></i>Create Loan / Advance
                        </h5>
                        <p class="text-muted small mb-4">Record staff loans and advances with monthly installment tracking. Active accounts are automatically deducted and recovered during payroll finalization.</p>
                        <form id="staffLoanForm" method="POST" data-ajax-self="true">
                            <input type="hidden" name="loan_id" id="staffLoanId" value="0">
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-dark">Staff Member *</label>
                                <select class="form-select rounded-3 bg-light border-0" name="staff_id" id="loanStaffSelect" required>
                                    <option value="">Choose Staff Member...</option>
                                    <?php foreach ($staff_users as $su): ?>
                                        <option value="<?= (int)$su['id'] ?>"><?= htmlspecialchars($su['name']) ?> (<?= htmlspecialchars($su['designation'] ?: ucfirst($su['role'])) ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-dark">Type *</label>
                                    <select class="form-select rounded-3 bg-light border-0" name="loan_type" id="staffLoanType">
                                        <option value="loan">Loan</option>
                                        <option value="advance">Advance</option>
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-dark">Reference</label>
                                    <input type="text" class="form-control rounded-3 bg-light border-0" name="reference_no" id="staffLoanReference" placeholder="LN-2026-001">
                                </div>
                            </div>
                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-dark">Principal *</label>
                                    <input type="number" step="0.01" min="0" class="form-control rounded-3 bg-light border-0" name="principal_amount" id="staffLoanPrincipal" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-dark">Monthly Recovery *</label>
                                    <input type="number" step="0.01" min="0" class="form-control rounded-3 bg-light border-0" name="monthly_installment" id="staffLoanInstallment" required>
                                </div>
                            </div>
                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-dark">Issued Date *</label>
                                    <input type="date" class="form-control rounded-3 bg-light border-0" name="issued_date" id="staffLoanIssuedDate" value="<?= date('Y-m-d') ?>" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-dark">Status</label>
                                    <select class="form-select rounded-3 bg-light border-0" name="status" id="staffLoanStatus">
                                        <option value="active">Active</option>
                                        <option value="paused">Paused</option>
                                        <option value="settled">Settled</option>
                                        <option value="cancelled">Cancelled</option>
                                    </select>
                                </div>
                            </div>
                            <div class="mb-4">
                                <label class="form-label small fw-bold text-dark">Notes</label>
                                <textarea class="form-control rounded-3 bg-light border-0" name="notes" id="staffLoanNotes" rows="2" placeholder="Optional approval or finance note"></textarea>
                            </div>
                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-primary rounded-pill py-2 fw-bold shadow-sm">
                                    <i class="fas fa-save me-2"></i>Save Loan Account
                                </button>
                                <button type="button" class="btn btn-light rounded-pill py-2" id="btnResetStaffLoanForm">Reset Form</button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="card payroll-card p-4">
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <div>
                                <h5 class="fw-bold mb-1 text-dark">Staff Loan &amp; Advance Ledger</h5>
                                <p class="text-muted small mb-0">Audit-safe staff recoveries with outstanding balance tracking. <span class="badge bg-light text-primary border rounded-pill px-2 py-0.5 ms-1"><i class="fas fa-magic me-1"></i>Auto-recovered on payroll finalization</span></p>
                            </div>
                            <span class="badge bg-light text-primary px-3 py-1.5 rounded-pill border fw-bold"><?= count($loan_accounts) ?> Accounts</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 payroll-loans-table">
                                <thead class="bg-light">
                                    <tr>
                                        <th class="py-3 px-3">STAFF</th>
                                        <th class="py-3 px-3">REFERENCE</th>
                                        <th class="py-3 px-3 text-end">PRINCIPAL</th>
                                        <th class="py-3 px-3 text-end">RECOVERED</th>
                                        <th class="py-3 px-3 text-end">BALANCE</th>
                                        <th class="py-3 px-3">STATUS</th>
                                        <th class="py-3 px-3 text-end">ACTION</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($loan_accounts)): ?>
                                        <tr>
                                            <td colspan="7" class="text-center py-5 text-muted">
                                                <i class="fas fa-hand-holding-dollar fs-1 d-block mb-3 opacity-25"></i>
                                                No staff loan or advance accounts recorded yet.
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($loan_accounts as $loan): ?>
                                            <?php
                                            $loanStatus = $loan['status'] ?? 'active';
                                            $loanBadge = [
                                                'active' => 'bg-success',
                                                'paused' => 'bg-warning text-dark',
                                                'settled' => 'bg-info text-dark',
                                                'cancelled' => 'bg-secondary',
                                            ][$loanStatus] ?? 'bg-secondary';
                                            ?>
                                            <tr>
                                                <td class="px-3">
                                                    <div class="fw-bold text-dark"><?= htmlspecialchars($loan['staff_name']) ?></div>
                                                    <div class="small text-muted"><?= htmlspecialchars($loan['designation'] ?: ucfirst($loan['staff_role'])) ?></div>
                                                </td>
                                                <td class="px-3">
                                                    <span class="badge bg-light text-primary border rounded-pill"><?= htmlspecialchars($loan['reference_no']) ?></span>
                                                    <div class="small text-muted text-capitalize"><?= htmlspecialchars($loan['loan_type']) ?> • <?= htmlspecialchars($loan['issued_date']) ?></div>
                                                </td>
                                                <td class="px-3 text-end fw-bold"><?= INST_CURRENCY_SYMBOL ?> <?= number_format((float)$loan['principal_amount'], 2) ?></td>
                                                <td class="px-3 text-end text-success"><?= INST_CURRENCY_SYMBOL ?> <?= number_format((float)$loan['recovered_amount'], 2) ?></td>
                                                <td class="px-3 text-end fw-bold text-danger"><?= INST_CURRENCY_SYMBOL ?> <?= number_format((float)$loan['balance_amount'], 2) ?></td>
                                                <td class="px-3"><span class="badge <?= $loanBadge ?> rounded-pill px-3 py-1 text-capitalize"><?= htmlspecialchars($loanStatus) ?></span></td>
                                                <td class="px-3 text-end payroll-run-actions-cell">
                                                    <div class="dropdown payroll-run-actions">
                                                        <button type="button" class="btn btn-sm payroll-action-menu-btn" data-bs-toggle="dropdown" data-bs-boundary="viewport" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" aria-label="Loan account actions">
                                                            <i class="fas fa-ellipsis-v"></i>
                                                        </button>
                                                        <ul class="dropdown-menu dropdown-menu-end payroll-action-menu shadow border-0">
                                                            <li>
                                                                <button type="button" class="dropdown-item btn-edit-staff-loan"
                                                                        data-loan-id="<?= (int)$loan['id'] ?>"
                                                                        data-staff-id="<?= (int)$loan['staff_id'] ?>"
                                                                        data-loan-type="<?= htmlspecialchars($loan['loan_type'], ENT_QUOTES, 'UTF-8') ?>"
                                                                        data-reference-no="<?= htmlspecialchars($loan['reference_no'], ENT_QUOTES, 'UTF-8') ?>"
                                                                        data-principal="<?= htmlspecialchars((string)$loan['principal_amount'], ENT_QUOTES, 'UTF-8') ?>"
                                                                        data-installment="<?= htmlspecialchars((string)$loan['monthly_installment'], ENT_QUOTES, 'UTF-8') ?>"
                                                                        data-issued-date="<?= htmlspecialchars($loan['issued_date'], ENT_QUOTES, 'UTF-8') ?>"
                                                                        data-status="<?= htmlspecialchars($loanStatus, ENT_QUOTES, 'UTF-8') ?>"
                                                                        data-notes="<?= htmlspecialchars($loan['notes'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                                                    <i class="fas fa-pen text-primary"></i><span>Edit</span>
                                                                </button>
                                                            </li>
                                                            <?php if (in_array($loanStatus, ['active', 'paused'], true) && (float)$loan['balance_amount'] > 0): ?>
                                                                <li>
                                                                    <button type="button" class="dropdown-item btn-record-loan-recovery" data-loan-id="<?= (int)$loan['id'] ?>" data-balance="<?= htmlspecialchars((string)$loan['balance_amount'], ENT_QUOTES, 'UTF-8') ?>" data-reference-no="<?= htmlspecialchars($loan['reference_no'], ENT_QUOTES, 'UTF-8') ?>">
                                                                        <i class="fas fa-money-bill-transfer text-success"></i><span>Record Recovery</span>
                                                                    </button>
                                                                </li>
                                                            <?php endif; ?>
                                                            <?php if ($loanStatus === 'active'): ?>
                                                                <li><button type="button" class="dropdown-item btn-loan-status" data-loan-id="<?= (int)$loan['id'] ?>" data-status="paused"><i class="fas fa-pause text-warning"></i><span>Pause</span></button></li>
                                                            <?php elseif ($loanStatus === 'paused'): ?>
                                                                <li><button type="button" class="dropdown-item btn-loan-status" data-loan-id="<?= (int)$loan['id'] ?>" data-status="active"><i class="fas fa-play text-success"></i><span>Resume</span></button></li>
                                                            <?php endif; ?>
                                                            <?php if ((float)$loan['recovered_amount'] <= 0 && $loanStatus !== 'cancelled'): ?>
                                                                <li><hr class="dropdown-divider"></li>
                                                                <li><button type="button" class="dropdown-item text-danger btn-loan-status" data-loan-id="<?= (int)$loan['id'] ?>" data-status="cancelled"><i class="fas fa-ban"></i><span>Cancel</span></button></li>
                                                            <?php endif; ?>
                                                        </ul>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 3: Bank Transfer Schedule & Cheque Register -->
        <div class="tab-pane fade <?= $active_tab == 'bank' ? 'show active' : '' ?>" id="tab-bank">
            <div class="card payroll-card p-4">
                <div class="payroll-disbursement-header">
                    <div>
                        <h5 class="fw-bold mb-1 text-dark d-flex align-items-center">
                            <i class="fas fa-university me-2 text-primary"></i>Disbursement Schedules (Bank &amp; Cheque)
                        </h5>
                        <p class="text-muted small mb-0">Bank transfer advice sheets and cheque disbursement registers</p>
                    </div>
                    <div class="payroll-disbursement-actions">
                        <?php if ($canExportPayroll): ?>
                            <div class="dropdown">
                                <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3 dropdown-toggle" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-expanded="false">
                                    <i class="fas fa-file-export me-1"></i>Export
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end payroll-action-menu shadow border-0">
                                    <li>
                                        <button type="button" class="dropdown-item" data-payroll-action="export-bank-csv">
                                            <i class="fas fa-file-csv text-success"></i>
                                            <span>Bank CSV</span>
                                        </button>
                                    </li>
                                    <li>
                                        <button type="button" class="dropdown-item" data-payroll-action="export-cheque-csv">
                                            <i class="fas fa-money-check text-success"></i>
                                            <span>Cheque CSV</span>
                                        </button>
                                    </li>
                                </ul>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <ul class="nav nav-pills mb-3 disbursement-subtabs" id="disbursementSubTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active rounded-pill px-3" id="subtab-bank-btn" data-bs-toggle="pill" data-bs-target="#disbursement-bank-pane" type="button" role="tab">
                            <i class="fas fa-university me-1 text-primary"></i>Bank Transfer Advice
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link rounded-pill px-3" id="subtab-cheque-btn" data-bs-toggle="pill" data-bs-target="#disbursement-cheque-pane" type="button" role="tab">
                            <i class="fas fa-money-check-alt me-1 text-success"></i>Cheque Payment Register
                        </button>
                    </li>
                </ul>

                <div class="tab-content" id="disbursementSubTabContent">
                    <div class="tab-pane fade show active" id="disbursement-bank-pane" role="tabpanel">
                        <div id="bankScheduleContent">
                            <div class="alert alert-info border-0 rounded-4 p-3 mb-4">
                                <i class="fas fa-info-circle me-2"></i>
                                Select a compiled monthly payroll run above or click "Summary" to populate the active bank disbursement schedule.
                            </div>
                        </div>
                    </div>
                    <div class="tab-pane fade" id="disbursement-cheque-pane" role="tabpanel">
                        <div id="chequeScheduleContent">
                            <div class="alert alert-info border-0 rounded-4 p-3 mb-4">
                                <i class="fas fa-info-circle me-2"></i>
                                Select a compiled monthly payroll run above or click "Cheque Register" in the run actions to populate the cheque disbursement register.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 4: Statutory Schedules (EOBI & SESSI) -->
        <div class="tab-pane fade <?= $active_tab == 'eobi' ? 'show active' : '' ?>" id="tab-eobi">
            <div class="card payroll-card p-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h5 class="fw-bold mb-1 text-dark d-flex align-items-center">
                            <i class="fas fa-receipt me-2 text-warning"></i>Statutory Remittance Schedules
                        </h5>
                        <p class="text-muted small mb-0">Institution-managed EOBI &amp; SESSI statutory schedules, compatible with provincial social security and pension formats</p>
                    </div>
                    <div class="d-flex gap-2">
                        <?php if ($canExportPayroll): ?>
                            <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3" data-payroll-action="export-statutory-csv">
                                <i class="fas fa-file-csv me-1"></i>Export CSV
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" data-payroll-action="print-page">
                                <i class="fas fa-print me-1"></i>Print Schedule
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Sub Pills for EOBI vs SESSI -->
                <ul class="nav nav-pills mb-3 gap-2" id="statutorySubTabs" role="tablist">
                    <li class="nav-item">
                        <button class="nav-link active rounded-pill px-3" id="subtab-eobi-btn" data-bs-toggle="pill" data-bs-target="#statutory-eobi-pane" type="button" role="tab">
                            <i class="fas fa-receipt me-1"></i>EOBI Statutory Schedule
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link rounded-pill px-3" id="subtab-sessi-btn" data-bs-toggle="pill" data-bs-target="#statutory-sessi-pane" type="button" role="tab">
                            <i class="fas fa-shield-alt me-1"></i>SESSI Schedule
                        </button>
                    </li>
                </ul>

                <div class="tab-content" id="statutorySubTabContent">
                    <div class="tab-pane fade show active" id="statutory-eobi-pane" role="tabpanel">
                        <div id="eobiScheduleContent">
                            <div class="alert alert-warning border-0 rounded-4 p-3 mb-4">
                                <i class="fas fa-exclamation-circle me-2"></i>
                                Select a compiled monthly payroll run from Tab 1 and click "EOBI Statutory Schedule" to inspect the official statutory schedule.
                            </div>
                        </div>
                    </div>
                    <div class="tab-pane fade" id="statutory-sessi-pane" role="tabpanel">
                        <div id="sessiScheduleContent">
                            <div class="alert alert-info border-0 rounded-4 p-3 mb-4">
                                <i class="fas fa-exclamation-circle me-2"></i>
                                Select a compiled monthly payroll run from Tab 1 and click "SESSI Schedule" to inspect the official provincial social security schedule.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 6: Payroll & Statutory Reports -->
        <div class="tab-pane fade <?= $active_tab == 'reports' ? 'show active' : '' ?>" id="tab-reports">
            <?php include __DIR__ . '/tab_reports.php'; ?>
        </div>

        <!-- TAB 7: Annual Statutory Returns & Tax Certificates -->
        <div class="tab-pane fade <?= $active_tab == 'annual' ? 'show active' : '' ?>" id="tab-annual">
            <?php include __DIR__ . '/tab_annual.php'; ?>
        </div>

        <!-- TAB 8: Provident Fund -->
        <div class="tab-pane fade <?= $active_tab == 'pf' ? 'show active' : '' ?>" id="tab-pf">
            <?php include __DIR__ . '/tab_pf.php'; ?>
        </div>

        <!-- TAB 9: Bank Advice Letters Register -->
        <div class="tab-pane fade <?= $active_tab == 'bank_letters' ? 'show active' : '' ?>" id="tab-bank-letters">
            <?php include __DIR__ . '/tab_bank_letters.php'; ?>
        </div>

        <!-- TAB 10: Loans & Expense Advances Ledger -->
        <div class="tab-pane fade <?= $active_tab == 'advances' ? 'show active' : '' ?>" id="tab-advances">
            <?php include __DIR__ . '/tab_advances.php'; ?>
        </div>

        <!-- TAB 11: Historical Legacy DBF Archive -->
        <div class="tab-pane fade <?= $active_tab == 'historical' ? 'show active' : '' ?>" id="tab-historical">
            <?php include __DIR__ . '/tab_historical.php'; ?>
        </div>

        <!-- TAB 5: Settings -->
        <div class="tab-pane fade <?= $active_tab == 'settings' ? 'show active' : '' ?>" id="tab-settings">
            <div class="row g-4">
                <div class="col-lg-5">
                    <div class="card payroll-card p-4">
                        <h5 class="fw-bold mb-3 text-dark d-flex align-items-center">
                            <i class="fas fa-percent me-2 text-primary"></i>Salary Allocation &amp; Deduction Policy
                        </h5>
                        <form id="payrollSettingsForm" method="POST" data-ajax-self="true">
                            <input type="hidden" name="deduction_policy_submitted" value="1">
                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-dark">Basic %</label>
                                    <input type="number" step="0.01" min="0" max="100" class="form-control rounded-3 bg-light border-0" name="basic_rate_percent" value="<?= htmlspecialchars((string)$payroll_settings['basic_rate_percent']) ?>">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-dark">House %</label>
                                    <input type="number" step="0.01" min="0" max="100" class="form-control rounded-3 bg-light border-0" name="house_rate_percent" value="<?= htmlspecialchars((string)$payroll_settings['house_rate_percent']) ?>">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-dark">Medical %</label>
                                    <input type="number" step="0.01" min="0" max="100" class="form-control rounded-3 bg-light border-0" name="medical_rate_percent" value="<?= htmlspecialchars((string)$payroll_settings['medical_rate_percent']) ?>">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-dark">Conveyance %</label>
                                    <input type="number" step="0.01" min="0" max="100" class="form-control rounded-3 bg-light border-0" name="conveyance_rate_percent" value="<?= htmlspecialchars((string)$payroll_settings['conveyance_rate_percent']) ?>">
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-dark">Default Bank Name</label>
                                <input type="text" class="form-control rounded-3 bg-light border-0" name="default_bank_name" value="<?= htmlspecialchars($payroll_settings['default_bank_name'] ?? '') ?>" placeholder="e.g. Meezan Bank Limited">
                            </div>

                            <hr class="my-3 text-muted">

                            <h6 class="fw-bold mb-3 text-dark d-flex align-items-center">
                                <i class="fas fa-calendar-minus me-2 text-danger"></i>Attendance &amp; Leave Deduction Policy
                            </h6>

                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-dark">Salary Day Divisor</label>
                                    <input type="number" step="1" min="1" max="365" class="form-control rounded-3 bg-light border-0" name="salary_day_divisor" value="<?= htmlspecialchars((string)($payroll_settings['salary_day_divisor'] ?? 30)) ?>" title="Number of days to divide monthly salary by to get per-day rate">
                                    <div class="form-text small">Default: 30 days</div>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-dark">Paid Leave Allowance / Mo</label>
                                    <input type="number" step="0.5" min="0" max="31" class="form-control rounded-3 bg-light border-0" name="paid_leave_allowance_per_month" value="<?= htmlspecialchars((string)($payroll_settings['paid_leave_allowance_per_month'] ?? '0.00')) ?>" title="Days of paid leave allowed per month before deduction">
                                    <div class="form-text small">Default: 0 days</div>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-bold text-dark">Deduction Basis</label>
                                <select class="form-select rounded-3 bg-light border-0" name="deduction_basis">
                                    <option value="gross_salary" <?= ($payroll_settings['deduction_basis'] ?? 'gross_salary') === 'gross_salary' ? 'selected' : '' ?>>Gross Salary (Gross / Divisor)</option>
                                    <option value="basic_salary" <?= ($payroll_settings['deduction_basis'] ?? '') === 'basic_salary' ? 'selected' : '' ?>>Basic Salary (Basic / Divisor)</option>
                                </select>
                            </div>

                            <div class="bg-light p-3 rounded-3 mb-3">
                                <div class="form-check form-switch mb-2">
                                    <input class="form-check-input" type="checkbox" role="switch" id="switchExcessLeave" name="enable_excess_leave_deduction" value="1" <?= !empty($payroll_settings['enable_excess_leave_deduction']) ? 'checked' : '' ?>>
                                    <label class="form-check-label small fw-bold text-dark" for="switchExcessLeave">Enable Excess Leave Deduction</label>
                                </div>
                                <div class="form-check form-switch mb-2">
                                    <input class="form-check-input" type="checkbox" role="switch" id="switchLateJoining" name="enable_late_joining_deduction" value="1" <?= !empty($payroll_settings['enable_late_joining_deduction']) ? 'checked' : '' ?>>
                                    <label class="form-check-label small fw-bold text-dark" for="switchLateJoining">Enable Late Joining Deduction</label>
                                </div>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="switchManualOverride" name="allow_manual_override" value="1" <?= !empty($payroll_settings['allow_manual_override']) ? 'checked' : '' ?>>
                                    <label class="form-check-label small fw-bold text-dark" for="switchManualOverride">Allow Manual Deduction Overrides</label>
                                </div>
                            </div>

                            <hr class="my-3 text-muted">

                            <?php if (checkPermission('payroll_statutory')): ?>
                            <h6 class="fw-bold mb-3 text-dark d-flex align-items-center">
                                <i class="fas fa-file-invoice-dollar me-2 text-primary"></i>Income Tax Withholding Policy
                            </h6>

                            <input type="hidden" name="tax_policy_submitted" value="1">

                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-dark">Tax Calculation Basis</label>
                                    <select class="form-select rounded-3 bg-light border-0" name="tax_calculation_basis">
                                        <option value="taxable_gross" <?= ($payroll_settings['tax_calculation_basis'] ?? 'taxable_gross') === 'taxable_gross' ? 'selected' : '' ?>>Taxable Gross</option>
                                        <option value="basic_salary" <?= ($payroll_settings['tax_calculation_basis'] ?? '') === 'basic_salary' ? 'selected' : '' ?>>Basic Salary</option>
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-dark">Annualization Mode</label>
                                    <select class="form-select rounded-3 bg-light border-0" name="annualization_mode">
                                        <option value="monthly_x12" selected>Monthly &times; 12</option>
                                    </select>
                                </div>
                            </div>

                            <div class="bg-light p-3 rounded-3 mb-3">
                                <div class="form-check form-switch mb-2">
                                    <input class="form-check-input" type="checkbox" role="switch" id="switchEnableTaxWithholding" name="enable_income_tax_withholding" value="1" <?= !empty($payroll_settings['enable_income_tax_withholding']) ? 'checked' : '' ?>>
                                    <label class="form-check-label small fw-bold text-dark" for="switchEnableTaxWithholding">Enable Income Tax Withholding</label>
                                </div>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="switchAllowTaxManualOverride" name="allow_tax_manual_override" value="1" <?= !empty($payroll_settings['allow_tax_manual_override']) ? 'checked' : '' ?>>
                                    <label class="form-check-label small fw-bold text-dark" for="switchAllowTaxManualOverride">Allow Manual Tax Overrides</label>
                                </div>
                            </div>

                            <hr class="my-3 text-muted">

                            <h6 class="fw-bold mb-3 text-dark d-flex align-items-center">
                                <i class="fas fa-shield-alt me-2 text-success"></i>SESSI Statutory Policy
                            </h6>

                            <input type="hidden" name="sessi_policy_submitted" value="1">
                            <div class="bg-light p-3 rounded-3 mb-3">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="switchEnableSessi" name="enable_sessi" value="1" <?= !empty($payroll_settings['enable_sessi']) ? 'checked' : '' ?>>
                                    <label class="form-check-label small fw-bold text-dark" for="switchEnableSessi">Enable Global SESSI Deduction</label>
                                </div>
                            </div>

                            <?php endif; ?>
                            <button type="submit" class="btn btn-primary w-100 rounded-pill py-2.5 fw-bold shadow-sm">
                                <i class="fas fa-save me-2"></i>Save Settings
                            </button>
                        </form>
                    </div>
                </div>

                <div class="col-lg-7">
                    <div class="card payroll-card p-4">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="fw-bold mb-0 text-dark d-flex align-items-center">
                                <i class="fas fa-receipt me-2 text-warning"></i>EOBI Policies
                            </h5>
                            <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 fw-bold shadow-sm" id="btnAddNewEobi" data-bs-toggle="modal" data-bs-target="#eobiPolicyModal">
                                <i class="fas fa-plus me-1"></i>Add Policy
                            </button>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="bg-light">
                                    <tr>
                                        <th class="py-3 px-3">POLICY</th>
                                        <th class="py-3 px-3 text-end">WAGE CEILING</th>
                                        <th class="py-3 px-3">BASIS</th>
                                        <th class="py-3 px-3 text-end">EMPLOYEE</th>
                                        <th class="py-3 px-3 text-end">EMPLOYER</th>
                                        <th class="py-3 px-3">EFFECTIVE</th>
                                        <th class="py-3 px-3">STATUS</th>
                                        <th class="py-3 px-3 text-end">ACTION</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($eobi_slabs as $sl): ?>
                                        <tr>
                                            <td class="px-3 fw-bold"><?= htmlspecialchars($sl['slab_name']) ?></td>
                                            <td class="px-3 text-end"><?= INST_CURRENCY_SYMBOL ?> <?= number_format($sl['minimum_wage'], 2) ?></td>
                                            <td class="px-3"><?= htmlspecialchars(str_replace('_', ' ', ucfirst($sl['contribution_basis'] ?? 'fixed'))) ?></td>
                                            <td class="px-3 text-end"><?= INST_CURRENCY_SYMBOL ?> <?= number_format($sl['employee_fixed_amount'], 2) ?></td>
                                            <td class="px-3 text-end"><?= INST_CURRENCY_SYMBOL ?> <?= number_format($sl['employer_fixed_amount'], 2) ?></td>
                                            <td class="px-3 small text-muted">
                                                <?= htmlspecialchars($sl['effective_from'] ?? '1970-01-01') ?>
                                                <?= !empty($sl['effective_to']) ? ' to ' . htmlspecialchars($sl['effective_to']) : ' onward' ?>
                                            </td>
                                            <td class="px-3"><span class="badge <?= $sl['is_active'] ? 'bg-success' : 'bg-secondary' ?>"><?= $sl['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                                            <td class="px-3 text-end">
                                                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 btn-edit-eobi"
                                                        data-id="<?= (int)$sl['id'] ?>"
                                                        data-name="<?= htmlspecialchars($sl['slab_name'], ENT_QUOTES, 'UTF-8') ?>"
                                                        data-wage="<?= htmlspecialchars((string)$sl['minimum_wage'], ENT_QUOTES, 'UTF-8') ?>"
                                                        data-basis="<?= htmlspecialchars($sl['contribution_basis'] ?? 'fixed', ENT_QUOTES, 'UTF-8') ?>"
                                                        data-employee="<?= htmlspecialchars((string)$sl['employee_fixed_amount'], ENT_QUOTES, 'UTF-8') ?>"
                                                        data-employer="<?= htmlspecialchars((string)$sl['employer_fixed_amount'], ENT_QUOTES, 'UTF-8') ?>"
                                                        data-employee-rate="<?= htmlspecialchars((string)($sl['employee_rate_percent'] ?? 0), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-employer-rate="<?= htmlspecialchars((string)($sl['employer_rate_percent'] ?? 0), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-effective-from="<?= htmlspecialchars($sl['effective_from'] ?? '1970-01-01', ENT_QUOTES, 'UTF-8') ?>"
                                                        data-effective-to="<?= htmlspecialchars($sl['effective_to'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                        data-active="<?= $sl['is_active'] ? '1' : '0' ?>">
                                                    Edit
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Income Tax Slabs Card -->
                    <div class="card payroll-card p-4 mt-4">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div>
                                <h5 class="fw-bold mb-0 text-dark d-flex align-items-center">
                                    <i class="fas fa-layer-group me-2 text-primary"></i>Income Tax Slabs &amp; Brackets
                                </h5>
                                <div class="text-muted small">Configurable annual tax brackets for monthly withholding</div>
                            </div>
                            <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 fw-bold shadow-sm" id="btnAddNewTaxSlab" data-bs-toggle="modal" data-bs-target="#taxSlabModal">
                                <i class="fas fa-plus me-1"></i>Add Tax Slab
                            </button>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="bg-light">
                                    <tr>
                                        <th class="py-3 px-3">SLAB / FY</th>
                                        <th class="py-3 px-3 text-end">INCOME FROM</th>
                                        <th class="py-3 px-3 text-end">INCOME TO</th>
                                        <th class="py-3 px-3 text-end">FIXED TAX</th>
                                        <th class="py-3 px-3 text-end">RATE %</th>
                                        <th class="py-3 px-3 text-end">EXCESS OVER</th>
                                        <th class="py-3 px-3">STATUS</th>
                                        <th class="py-3 px-3 text-end">ACTION</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($tax_slabs)): ?>
                                        <tr>
                                            <td colspan="8" class="text-center py-4 text-muted">
                                                <i class="fas fa-info-circle me-1"></i>No income tax slabs defined. Tax withholding will evaluate to 0.00.
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($tax_slabs as $ts): ?>
                                            <tr>
                                                <td class="px-3">
                                                    <div class="fw-bold text-dark"><?= htmlspecialchars($ts['slab_name']) ?></div>
                                                    <div class="small text-muted"><?= htmlspecialchars($ts['fiscal_year']) ?></div>
                                                </td>
                                                <td class="px-3 text-end"><?= INST_CURRENCY_SYMBOL ?> <?= number_format($ts['annual_income_from'], 2) ?></td>
                                                <td class="px-3 text-end">
                                                    <?= $ts['annual_income_to'] !== null && $ts['annual_income_to'] > 0
                                                        ? INST_CURRENCY_SYMBOL . ' ' . number_format($ts['annual_income_to'], 2)
                                                        : '<span class="badge bg-light text-dark border">Open-ended</span>' ?>
                                                </td>
                                                <td class="px-3 text-end"><?= INST_CURRENCY_SYMBOL ?> <?= number_format($ts['fixed_tax_amount'], 2) ?></td>
                                                <td class="px-3 text-end fw-bold text-primary"><?= number_format($ts['rate_percent'], 2) ?>%</td>
                                                <td class="px-3 text-end"><?= INST_CURRENCY_SYMBOL ?> <?= number_format($ts['excess_over_amount'], 2) ?></td>
                                                <td class="px-3">
                                                    <span class="badge <?= $ts['is_active'] ? 'bg-success' : 'bg-secondary' ?>"><?= $ts['is_active'] ? 'Active' : 'Inactive' ?></span>
                                                </td>
                                                <td class="px-3 text-end">
                                                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 btn-edit-tax-slab"
                                                            data-id="<?= (int)$ts['id'] ?>"
                                                            data-fiscal-year="<?= htmlspecialchars($ts['fiscal_year'], ENT_QUOTES, 'UTF-8') ?>"
                                                            data-name="<?= htmlspecialchars($ts['slab_name'], ENT_QUOTES, 'UTF-8') ?>"
                                                            data-income-from="<?= htmlspecialchars((string)$ts['annual_income_from'], ENT_QUOTES, 'UTF-8') ?>"
                                                            data-income-to="<?= htmlspecialchars((string)($ts['annual_income_to'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                            data-fixed-tax="<?= htmlspecialchars((string)$ts['fixed_tax_amount'], ENT_QUOTES, 'UTF-8') ?>"
                                                            data-rate-percent="<?= htmlspecialchars((string)$ts['rate_percent'], ENT_QUOTES, 'UTF-8') ?>"
                                                            data-excess-over="<?= htmlspecialchars((string)$ts['excess_over_amount'], ENT_QUOTES, 'UTF-8') ?>"
                                                            data-effective-from="<?= htmlspecialchars($ts['effective_from'] ?? '1970-01-01', ENT_QUOTES, 'UTF-8') ?>"
                                                            data-effective-to="<?= htmlspecialchars($ts['effective_to'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                            data-active="<?= $ts['is_active'] ? '1' : '0' ?>">
                                                        Edit
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Tax Preview Calculator Card -->
                    <div class="card payroll-card p-4 mt-4">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="fw-bold mb-0 text-dark d-flex align-items-center">
                                <i class="fas fa-calculator me-2 text-info"></i>Income Tax Live Preview
                            </h5>
                            <span class="badge bg-light text-primary border">Calculator</span>
                        </div>
                        <div class="row g-3 align-items-end">
                            <div class="col-md-5">
                                <label class="form-label small fw-bold text-dark">Monthly Taxable Amount (<?= INST_CURRENCY_SYMBOL ?>)</label>
                                <input type="number" step="100" min="0" class="form-control rounded-3 bg-light border-0" id="taxPreviewMonthlyInput" placeholder="e.g. 100000" value="100000">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-dark">Fiscal Year (Optional)</label>
                                <input type="text" class="form-control rounded-3 bg-light border-0" id="taxPreviewFyInput" placeholder="e.g. <?= date('Y') ?>-<?= date('Y')+1 ?>">
                            </div>
                            <div class="col-md-3">
                                <button type="button" class="btn btn-outline-primary w-100 rounded-pill py-2 fw-bold" id="btnRunTaxPreview">
                                    <i class="fas fa-bolt me-1"></i>Calculate
                                </button>
                            </div>
                        </div>
                        <div id="taxPreviewResultBox" class="mt-3 p-3 bg-light rounded-4 d-none">
                            <div class="row text-center g-2">
                                <div class="col-sm-3">
                                    <div class="small text-muted">Annualized Taxable</div>
                                    <div class="fw-bold text-dark fs-6" id="previewAnnualTaxable">-</div>
                                </div>
                                <div class="col-sm-3">
                                    <div class="small text-muted">Matching Slab</div>
                                    <div class="fw-bold text-primary fs-6" id="previewMatchingSlab">-</div>
                                </div>
                                <div class="col-sm-3">
                                    <div class="small text-muted">Annual Tax Liability</div>
                                    <div class="fw-bold text-danger fs-6" id="previewAnnualTax">-</div>
                                </div>
                                <div class="col-sm-3">
                                    <div class="small text-muted">Monthly Withholding</div>
                                    <div class="fw-bold text-success fs-5" id="previewMonthlyTax">-</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- SESSI Policies Card -->
                    <div class="card payroll-card p-4 mt-4">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div>
                                <h5 class="fw-bold mb-0 text-dark d-flex align-items-center">
                                    <i class="fas fa-shield-alt me-2 text-success"></i>SESSI Statutory Policies
                                </h5>
                                <div class="small text-muted">Provincial Social Security institution compliance policies &amp; contribution rates</div>
                            </div>
                            <button type="button" class="btn btn-sm btn-success rounded-pill px-3 fw-bold shadow-sm" id="btnAddNewSessi" data-bs-toggle="modal" data-bs-target="#sessiPolicyModal">
                                <i class="fas fa-plus me-1"></i>Add Policy
                            </button>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="bg-light">
                                    <tr>
                                        <th class="py-3 px-3">POLICY</th>
                                        <th class="py-3 px-3">BASIS</th>
                                        <th class="py-3 px-3 text-end">WAGE CEILING</th>
                                        <th class="py-3 px-3 text-end">EMPLOYEE</th>
                                        <th class="py-3 px-3 text-end">EMPLOYER</th>
                                        <th class="py-3 px-3">EFFECTIVE</th>
                                        <th class="py-3 px-3">STATUS</th>
                                        <th class="py-3 px-3 text-end">ACTION</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($sessi_policies)): ?>
                                        <tr>
                                            <td colspan="8" class="text-center py-4 text-muted">No SESSI statutory policies configured yet. Click "Add Policy" to define one.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($sessi_policies as $sp): ?>
                                            <tr>
                                                <td class="px-3 fw-bold"><?= htmlspecialchars($sp['policy_name']) ?></td>
                                                <td class="px-3"><span class="badge bg-light text-dark border"><?= htmlspecialchars(str_replace('_', ' ', ucfirst($sp['contribution_basis']))) ?></span></td>
                                                <td class="px-3 text-end">
                                                    <?= $sp['wage_ceiling'] !== null ? INST_CURRENCY_SYMBOL . ' ' . number_format($sp['wage_ceiling'], 2) : '<span class="text-muted">None</span>' ?>
                                                </td>
                                                <td class="px-3 text-end">
                                                    <?php if ($sp['contribution_basis'] === 'fixed'): ?>
                                                        <?= INST_CURRENCY_SYMBOL ?> <?= number_format($sp['employee_fixed_amount'], 2) ?>
                                                    <?php else: ?>
                                                        <?= number_format($sp['employee_rate_percent'], 2) ?>%
                                                    <?php endif; ?>
                                                </td>
                                                <td class="px-3 text-end">
                                                    <?php if ($sp['contribution_basis'] === 'fixed'): ?>
                                                        <?= INST_CURRENCY_SYMBOL ?> <?= number_format($sp['employer_fixed_amount'], 2) ?>
                                                    <?php else: ?>
                                                        <?= number_format($sp['employer_rate_percent'], 2) ?>%
                                                    <?php endif; ?>
                                                </td>
                                                <td class="px-3 small text-muted">
                                                    <?= htmlspecialchars($sp['effective_from'] ?? '1970-01-01') ?>
                                                    <?= !empty($sp['effective_to']) ? ' to ' . htmlspecialchars($sp['effective_to']) : ' onward' ?>
                                                </td>
                                                <td class="px-3"><span class="badge <?= $sp['is_active'] ? 'bg-success' : 'bg-secondary' ?>"><?= $sp['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                                                <td class="px-3 text-end">
                                                    <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3 btn-edit-sessi"
                                                            data-id="<?= (int)$sp['id'] ?>"
                                                            data-name="<?= htmlspecialchars($sp['policy_name'], ENT_QUOTES, 'UTF-8') ?>"
                                                            data-basis="<?= htmlspecialchars($sp['contribution_basis'], ENT_QUOTES, 'UTF-8') ?>"
                                                            data-employee-fixed="<?= htmlspecialchars((string)$sp['employee_fixed_amount'], ENT_QUOTES, 'UTF-8') ?>"
                                                            data-employer-fixed="<?= htmlspecialchars((string)$sp['employer_fixed_amount'], ENT_QUOTES, 'UTF-8') ?>"
                                                            data-employee-rate="<?= htmlspecialchars((string)$sp['employee_rate_percent'], ENT_QUOTES, 'UTF-8') ?>"
                                                            data-employer-rate="<?= htmlspecialchars((string)$sp['employer_rate_percent'], ENT_QUOTES, 'UTF-8') ?>"
                                                            data-wage-ceiling="<?= htmlspecialchars((string)($sp['wage_ceiling'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                            data-effective-from="<?= htmlspecialchars($sp['effective_from'] ?? '1970-01-01', ENT_QUOTES, 'UTF-8') ?>"
                                                            data-effective-to="<?= htmlspecialchars($sp['effective_to'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                            data-active="<?= $sp['is_active'] ? '1' : '0' ?>">
                                                        Edit
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- EOBI Policy Modal -->
            <div class="modal fade" id="eobiPolicyModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered">
                    <div class="modal-content rounded-4 border-0 shadow">
                        <div class="modal-header border-0 pb-0">
                            <h5 class="fw-bold text-dark mb-0" id="eobiModalTitle">
                                <i class="fas fa-shield-alt me-2 text-primary"></i>Add New EOBI Policy
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body p-4">
                            <form id="eobiSlabForm" method="POST" data-ajax-self="true">
                                <input type="hidden" name="id" id="eobiPolicyId" value="0">
                                <div class="row g-3 mb-3">
                                    <div class="col-md-8">
                                        <label class="form-label small fw-bold text-dark">Policy Name *</label>
                                        <input type="text" class="form-control rounded-3 bg-light border-0" name="slab_name" id="eobiPolicyName" placeholder="e.g. Tier 5 - Statutory Ceiling" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold text-dark">Contribution Basis</label>
                                        <select class="form-select rounded-3 bg-light border-0" name="contribution_basis" id="eobiContributionBasis">
                                            <option value="fixed">Fixed Amount</option>
                                            <option value="minimum_wage">Wage %</option>
                                            <option value="gross_salary">Gross %</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="row g-3 mb-3">
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold text-dark">Wage Ceiling (PKR) *</label>
                                        <input type="number" step="0.01" min="0" class="form-control rounded-3 bg-light border-0" name="minimum_wage" id="eobiMinimumWage" placeholder="e.g. 40700" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold text-dark">Employee Amount (PKR) *</label>
                                        <input type="number" step="0.01" min="0" class="form-control rounded-3 bg-light border-0" name="employee_fixed_amount" id="eobiEmployeeAmount" placeholder="e.g. 407" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold text-dark">Employer Amount (PKR) *</label>
                                        <input type="number" step="0.01" min="0" class="form-control rounded-3 bg-light border-0" name="employer_fixed_amount" id="eobiEmployerAmount" placeholder="e.g. 2035" required>
                                    </div>
                                </div>
                                <div class="row g-3 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold text-dark">Employee Rate (%)</label>
                                        <input type="number" step="0.01" min="0" max="100" class="form-control rounded-3 bg-light border-0" name="employee_rate_percent" id="eobiEmployeeRate" value="1.00">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold text-dark">Employer Rate (%)</label>
                                        <input type="number" step="0.01" min="0" max="100" class="form-control rounded-3 bg-light border-0" name="employer_rate_percent" id="eobiEmployerRate" value="5.00">
                                    </div>
                                </div>
                                <div class="row g-3 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold text-dark">Effective From *</label>
                                        <input type="date" class="form-control rounded-3 bg-light border-0" name="effective_from" id="eobiEffectiveFrom" value="1970-01-01" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold text-dark">Effective To (Optional)</label>
                                        <input type="date" class="form-control rounded-3 bg-light border-0" name="effective_to" id="eobiEffectiveTo">
                                    </div>
                                </div>
                                <div class="mb-4">
                                    <div class="form-check form-switch">
                                        <input type="checkbox" class="form-check-input" name="is_active" id="eobiIsActive" value="1" checked>
                                        <label class="form-check-label small fw-bold text-dark" for="eobiIsActive">Active Statutory Policy</label>
                                    </div>
                                </div>
                                <div class="d-flex justify-content-end gap-2">
                                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold" id="btnSubmitEobi">
                                        <i class="fas fa-save me-2"></i>Save EOBI Policy
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Income Tax Slab Modal -->
            <div class="modal fade" id="taxSlabModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered">
                    <div class="modal-content rounded-4 border-0 shadow">
                        <div class="modal-header border-0 pb-0">
                            <h5 class="fw-bold text-dark mb-0" id="taxSlabModalTitle">
                                <i class="fas fa-layer-group me-2 text-primary"></i>Add Income Tax Slab
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body p-4">
                            <form id="taxSlabForm" method="POST" data-ajax-self="true">
                                <input type="hidden" name="id" id="taxSlabId" value="0">
                                <div class="row g-3 mb-3">
                                    <div class="col-md-7">
                                        <label class="form-label small fw-bold text-dark">Slab Name *</label>
                                        <input type="text" class="form-control rounded-3 bg-light border-0" name="slab_name" id="taxSlabName" placeholder="e.g. Slab 2 (600k to 1.2M)" required>
                                    </div>
                                    <div class="col-md-5">
                                        <label class="form-label small fw-bold text-dark">Fiscal Year *</label>
                                        <input type="text" class="form-control rounded-3 bg-light border-0" name="fiscal_year" id="taxSlabFiscalYear" placeholder="e.g. 2026-2027" value="<?= date('Y') ?>-<?= date('Y')+1 ?>" required>
                                    </div>
                                </div>
                                <div class="row g-3 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold text-dark">Annual Income From (PKR) *</label>
                                        <input type="number" step="0.01" min="0" class="form-control rounded-3 bg-light border-0" name="annual_income_from" id="taxSlabIncomeFrom" placeholder="0" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold text-dark">Annual Income To (PKR)</label>
                                        <input type="number" step="0.01" min="0" class="form-control rounded-3 bg-light border-0" name="annual_income_to" id="taxSlabIncomeTo" placeholder="Leave blank for top open-ended bracket">
                                        <div class="form-text small">Leave blank or 0 for top open-ended bracket.</div>
                                    </div>
                                </div>
                                <div class="row g-3 mb-3">
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold text-dark">Fixed Tax Amount (PKR)</label>
                                        <input type="number" step="0.01" min="0" class="form-control rounded-3 bg-light border-0" name="fixed_tax_amount" id="taxSlabFixedTax" value="0.00">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold text-dark">Rate Percent (%)</label>
                                        <input type="number" step="0.01" min="0" max="100" class="form-control rounded-3 bg-light border-0" name="rate_percent" id="taxSlabRatePercent" value="0.00">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold text-dark">Excess Over Amount (PKR)</label>
                                        <input type="number" step="0.01" min="0" class="form-control rounded-3 bg-light border-0" name="excess_over_amount" id="taxSlabExcessOver" value="0.00">
                                    </div>
                                </div>
                                <div class="row g-3 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold text-dark">Effective From *</label>
                                        <input type="date" class="form-control rounded-3 bg-light border-0" name="effective_from" id="taxSlabEffectiveFrom" value="1970-01-01" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold text-dark">Effective To (Optional)</label>
                                        <input type="date" class="form-control rounded-3 bg-light border-0" name="effective_to" id="taxSlabEffectiveTo">
                                    </div>
                                </div>
                                <div class="mb-4">
                                    <div class="form-check form-switch">
                                        <input type="checkbox" class="form-check-input" name="is_active" id="taxSlabIsActive" value="1" checked>
                                        <label class="form-check-label small fw-bold text-dark" for="taxSlabIsActive">Active Tax Slab</label>
                                    </div>
                                </div>
                                <div class="d-flex justify-content-end gap-2">
                                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold" id="btnSubmitTaxSlab">
                                        <i class="fas fa-save me-2"></i>Save Tax Slab
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SESSI Policy Modal -->
            <div class="modal fade" id="sessiPolicyModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered">
                    <div class="modal-content rounded-4 border-0 shadow">
                        <div class="modal-header border-0 pb-0">
                            <h5 class="fw-bold text-dark mb-0" id="sessiModalTitle">
                                <i class="fas fa-shield-alt me-2 text-success"></i>Add New SESSI Policy
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body p-4">
                            <form id="sessiPolicyForm" method="POST" data-ajax-self="true">
                                <input type="hidden" name="id" id="sessiPolicyId" value="0">
                                <div class="row g-3 mb-3">
                                    <div class="col-md-7">
                                        <label class="form-label small fw-bold text-dark">Policy Name *</label>
                                        <input type="text" class="form-control rounded-3 bg-light border-0" name="policy_name" id="sessiPolicyName" placeholder="e.g. Standard Sindh SESSI Policy" required>
                                    </div>
                                    <div class="col-md-5">
                                        <label class="form-label small fw-bold text-dark">Contribution Basis</label>
                                        <select class="form-select rounded-3 bg-light border-0" name="contribution_basis" id="sessiContributionBasis">
                                            <option value="fixed">Fixed Amount</option>
                                            <option value="gross_salary">Gross Salary %</option>
                                            <option value="basic_salary">Basic Salary %</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="row g-3 mb-3">
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold text-dark">Wage Ceiling (PKR, optional)</label>
                                        <input type="number" step="0.01" min="0" class="form-control rounded-3 bg-light border-0" name="wage_ceiling" id="sessiWageCeiling" placeholder="e.g. 45000">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold text-dark">Employee Fixed (PKR)</label>
                                        <input type="number" step="0.01" min="0" class="form-control rounded-3 bg-light border-0" name="employee_fixed_amount" id="sessiEmployeeFixed" placeholder="e.g. 0.00" value="0.00">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold text-dark">Employer Fixed (PKR)</label>
                                        <input type="number" step="0.01" min="0" class="form-control rounded-3 bg-light border-0" name="employer_fixed_amount" id="sessiEmployerFixed" placeholder="e.g. 0.00" value="0.00">
                                    </div>
                                </div>
                                <div class="row g-3 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold text-dark">Employee Rate (%)</label>
                                        <input type="number" step="0.01" min="0" max="100" class="form-control rounded-3 bg-light border-0" name="employee_rate_percent" id="sessiEmployeeRate" value="0.00">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold text-dark">Employer Rate (%)</label>
                                        <input type="number" step="0.01" min="0" max="100" class="form-control rounded-3 bg-light border-0" name="employer_rate_percent" id="sessiEmployerRate" value="0.00">
                                    </div>
                                </div>
                                <div class="row g-3 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold text-dark">Effective From *</label>
                                        <input type="date" class="form-control rounded-3 bg-light border-0" name="effective_from" id="sessiEffectiveFrom" value="1970-01-01" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold text-dark">Effective To (Optional)</label>
                                        <input type="date" class="form-control rounded-3 bg-light border-0" name="effective_to" id="sessiEffectiveTo">
                                    </div>
                                </div>
                                <div class="mb-4">
                                    <div class="form-check form-switch">
                                        <input type="checkbox" class="form-check-input" name="is_active" id="sessiIsActive" value="1" checked>
                                        <label class="form-check-label small fw-bold text-dark" for="sessiIsActive">Active Statutory Policy</label>
                                    </div>
                                </div>
                                <div class="d-flex justify-content-end gap-2">
                                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-success rounded-pill px-4 fw-bold" id="btnSubmitSessi">
                                        <i class="fas fa-save me-2"></i>Save SESSI Policy
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>

</div>


<!-- Staff Loan Recovery Modal -->
<div class="modal fade" id="staffLoanRecoveryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <h5 class="fw-bold text-dark mb-0"><i class="fas fa-money-bill-transfer me-2 text-success"></i>Record Loan Recovery</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <form id="staffLoanRecoveryForm" method="POST" data-ajax-self="true">
                    <input type="hidden" name="loan_id" id="recoveryLoanId" value="0">
                    <div class="alert alert-info border-0 rounded-4 small mb-3" id="recoveryLoanHint">Enter recovered amount for the selected staff loan.</div>
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-bold text-dark">Recovery Date *</label>
                            <input type="date" class="form-control rounded-3 bg-light border-0" name="recovery_date" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold text-dark">Amount *</label>
                            <input type="number" step="0.01" min="0" class="form-control rounded-3 bg-light border-0" name="amount" id="recoveryAmount" required>
                        </div>
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-bold text-dark">Notes</label>
                        <textarea class="form-control rounded-3 bg-light border-0" name="notes" rows="2" placeholder="Optional receipt or approval note"></textarea>
                    </div>
                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success rounded-pill px-4 fw-bold"><i class="fas fa-check me-2"></i>Post Recovery</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Compile Monthly Payroll Modal -->
<div class="modal fade" id="compilePayrollModal" tabindex="-1" aria-hidden="true" data-tour="payroll-modal-compile">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <h5 class="fw-bold text-dark mb-0"><i class="fas fa-calculator me-2 text-primary"></i>Compile Monthly Payroll</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close" data-tour="payroll-modal-compile-close"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-muted small mb-4">Executes the compilation pipeline across all active staff salary structures. Applies gross allowances, statutory EOBI deductions, and net pay calculations.</p>

                <form id="compilePayrollForm" method="POST" data-ajax-self="true">
                    <div class="row g-3 mb-4">
                        <div class="col-6">
                            <label class="form-label small fw-bold">Select Month</label>
                            <select class="form-select rounded-3 bg-light border-0" name="month" required data-tour="payroll-compile-month">
                                <?php for ($m = 1; $m <= 12; $m++): ?>
                                    <option value="<?= date('F', mktime(0, 0, 0, $m, 1)) ?>" <?= $m == date('n') ? 'selected' : '' ?>>
                                        <?= date('F', mktime(0, 0, 0, $m, 1)) ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold">Select Year</label>
                            <input type="number" class="form-control rounded-3 bg-light border-0" name="year" min="2000" max="<?= date('Y') + 1 ?>" value="<?= date('Y') ?>" required data-tour="payroll-compile-year">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 rounded-pill py-2.5 fw-bold shadow-sm" data-tour="payroll-compile-submit">
                        <i class="fas fa-play me-2"></i>Compile &amp; Generate Run
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Pay Slip Modal -->
<div class="modal fade" id="paySlipModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-0 pb-0 no-print">
                <h5 class="fw-bold text-dark mb-0"><i class="fas fa-file-invoice-dollar me-2 text-primary"></i>Staff Pay Slip</h5>
                <div class="d-flex gap-2">
                    <?php if (checkPermission('payroll_print')): ?>
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" data-payroll-action="print-page">
                            <i class="fas fa-print me-1"></i>Print Slip
                        </button>
                    <?php endif; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>
            <div class="modal-body p-4" id="paySlipPrintArea">
                <div id="paySlipModalBody">
                    <!-- Populated dynamically via JS -->
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Staff Monthly Attendance & Leave Adjustments Modal -->
<div class="modal fade" id="monthAdjustmentsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <h5 class="fw-bold text-dark mb-0">
                    <i class="fas fa-user-clock me-2 text-primary"></i>Staff Leave &amp; Attendance Adjustments
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-muted small mb-3">Record excess unpaid leave days or manual deduction overrides for a specific payroll cycle prior to compilation.</p>

                <div class="row g-3 mb-3 bg-light p-3 rounded-3 align-items-end">
                    <div class="col-md-5">
                        <label class="form-label small fw-bold">Select Cycle Month</label>
                        <select class="form-select rounded-3 border-0" id="adjFilterMonth">
                            <?php for ($m = 1; $m <= 12; $m++): ?>
                                <option value="<?= date('F', mktime(0, 0, 0, $m, 1)) ?>" <?= $m == date('n') ? 'selected' : '' ?>>
                                    <?= date('F', mktime(0, 0, 0, $m, 1)) ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">Select Cycle Year</label>
                        <input type="number" class="form-control rounded-3 border-0" id="adjFilterYear" min="2000" max="<?= date('Y') + 1 ?>" value="<?= date('Y') ?>">
                    </div>
                    <div class="col-md-3">
                        <button type="button" class="btn btn-outline-secondary w-100 rounded-pill py-2 fw-bold" id="btnRefreshAdjustments">
                            <i class="fas fa-sync-alt me-1"></i>Load Cycle
                        </button>
                    </div>
                </div>

                <form id="monthAdjustmentForm" method="POST" data-ajax-self="true" class="border p-3 rounded-3 mb-4">
                    <input type="hidden" name="payroll_month" id="adjFormMonth" value="<?= date('F') ?>">
                    <input type="hidden" name="payroll_year" id="adjFormYear" value="<?= date('Y') ?>">
                    <h6 class="fw-bold text-dark mb-3"><i class="fas fa-plus-circle me-1 text-success"></i>Set Adjustment for Staff Member</h6>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Staff Member *</label>
                            <select class="form-select rounded-3 bg-light border-0" name="staff_id" id="adjStaffId" required>
                                <option value="">-- Select Staff --</option>
                                <?php foreach ($staff_users as $su): ?>
                                    <option value="<?= (int)$su['id'] ?>">
                                        <?= htmlspecialchars($su['name']) ?> (<?= htmlspecialchars($su['role'] ?? 'Staff') ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-danger">Shift Morning Excess (Days)</label>
                            <input type="number" step="0.5" min="0" max="31" class="form-control rounded-3 bg-light border-0" name="morning_excess_days" id="adjMorningExcess" value="0">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-danger">Shift Evening Excess (Days)</label>
                            <input type="number" step="0.5" min="0" max="31" class="form-control rounded-3 bg-light border-0" name="evening_excess_days" id="adjEveningExcess" value="0">
                        </div>

                        <!-- Itemized Leave Classification (FoxPro leave_loan_100 parity) -->
                        <div class="col-md-2">
                            <label class="form-label small text-muted">Casual Leave</label>
                            <input type="number" step="0.5" min="0" max="31" class="form-control form-control-sm rounded-3 bg-light border-0" name="casual_leave_days" id="adjCasualLeave" value="0">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small text-muted">Medical Leave</label>
                            <input type="number" step="0.5" min="0" max="31" class="form-control form-control-sm rounded-3 bg-light border-0" name="medical_leave_days" id="adjMedicalLeave" value="0">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small text-muted">Earned Leave</label>
                            <input type="number" step="0.5" min="0" max="31" class="form-control form-control-sm rounded-3 bg-light border-0" name="earned_leave_days" id="adjEarnedLeave" value="0">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small text-danger fw-bold">Absent Days</label>
                            <input type="number" step="0.5" min="0" max="31" class="form-control form-control-sm rounded-3 bg-light border-0" name="absent_days" id="adjAbsentDays" value="0">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small text-warning fw-bold">Late Joining (Days)</label>
                            <input type="number" step="1" min="0" max="31" class="form-control form-control-sm rounded-3 bg-light border-0" name="late_joining_days" id="adjLateJoiningDays" value="0" title="Days of month elapsed before joining date">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small text-dark fw-bold">Total Unpaid Days</label>
                            <input type="number" step="0.5" min="0" max="31" class="form-control form-control-sm rounded-3 bg-light border-0" name="excess_leave_days" id="adjExcessDays" value="0">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Manual Override (Rs.)</label>
                            <input type="number" step="0.01" min="0" class="form-control rounded-3 bg-light border-0" name="manual_excess_leave_deduction" id="adjManualDeduction" placeholder="Optional fixed deduction override">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Reason / Notes</label>
                            <input type="text" class="form-control rounded-3 bg-light border-0" name="notes" id="adjNotes" placeholder="e.g. 3 unexcused leave days in Sep 2026">
                        </div>
                    </div>
                    <div class="d-flex justify-content-end">
                        <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold shadow-sm" id="btnSaveAdjustment">
                            <i class="fas fa-save me-1"></i>Save Adjustment
                        </button>
                    </div>
                </form>

                <h6 class="fw-bold text-dark mb-2">Adjustments for Selected Cycle</h6>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0" id="tableMonthAdjustments">
                        <thead class="bg-light">
                            <tr>
                                <th class="py-2 px-3">STAFF MEMBER</th>
                                <th class="py-2 px-2 text-center">SHIFT M / E</th>
                                <th class="py-2 px-2 text-center">LATE JOIN</th>
                                <th class="py-2 px-2 text-center">UNPAID DAYS</th>
                                <th class="py-2 px-3 text-end">OVERRIDE</th>
                                <th class="py-2 px-3">NOTES</th>
                                <th class="py-2 px-3 text-end">ACTION</th>
                            </tr>
                        </thead>
                        <tbody id="monthAdjustmentsTableBody">
                            <tr>
                                <td colspan="5" class="text-center py-3 text-muted">Click "Load Cycle" to inspect recorded adjustments.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Global JS Token Initializers -->
<script id="salaryStructuresData" type="application/json">
<?= json_encode($salary_structures, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
</script>
<script nonce="<?= CSP_NONCE ?>">
window.csrfToken = <?= json_encode($_SESSION['csrf_token'] ?? '') ?>;
window.currencySymbol = <?= json_encode(INST_CURRENCY_SYMBOL) ?>;
window.payrollSettings = <?= json_encode($payroll_settings) ?>;
</script>
<script nonce="<?= CSP_NONCE ?>" src="assets/js/payroll.js?v=<?= time() ?>"></script>

<?php if (empty($isAjax)): ?>
<?php include __DIR__ . '/../layout/direct_entry_tour_footer.php'; ?>
</body>
</html>
<?php endif; ?>
