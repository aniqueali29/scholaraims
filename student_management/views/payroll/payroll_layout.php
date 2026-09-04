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
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time() ?>">
    <link rel="stylesheet" href="assets/css/fees.css?v=<?= getAssetVersion() ?>">
    <style nonce="<?= CSP_NONCE ?>">
        .breakdown-badge { font-size: 0.8rem; padding: 6px 12px; border-radius: 8px; font-weight: 600; display: inline-block; margin-bottom: 4px; }
        .bg-basic { background-color: #e0f2fe; color: #0284c7; }
        .bg-house { background-color: #fef3c7; color: #d97706; }
        .bg-medical { background-color: #dcfce7; color: #16a34a; }
        .bg-conv { background-color: #f3e8ff; color: #7e22ce; }
        .bg-utility { background-color: #f1f5f9; color: #475569; }
        .payroll-card { border: 1px solid #f1f5f9 !important; border-radius: 16px !important; background: #ffffff; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); }
        .pay-slip-paper { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 30px; font-family: 'Inter', sans-serif; }
        @media print {
            body * { visibility: hidden; }
            #paySlipPrintArea, #paySlipPrintArea * { visibility: visible; }
            #paySlipPrintArea { position: absolute; left: 0; top: 0; width: 100%; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>

<?php include('../includes/layout/nav.php'); ?>

<div class="sa-module-page finance-container">

    <!-- Canonical Page Header -->
    <div class="head-header d-flex justify-content-between align-items-center mb-4">
        <div class="d-flex align-items-center gap-3">
            <div class="page-title-icon bg-primary text-white d-flex align-items-center justify-content-center rounded-3" style="width: 48px; height: 48px;">
                <i class="fas fa-money-check-alt fs-4"></i>
            </div>
            <div>
                <h4 class="fw-bold mb-0 text-dark">Staff Payroll &amp; EOBI Compliance</h4>
                <p class="text-muted small mb-0">63/17/10/5/5 Gross Allowance Allocation, Dual-Contribution EOBI Engine &amp; Bank Alfalah Schedules</p>
            </div>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-primary rounded-pill px-4 shadow-sm fw-bold" data-bs-toggle="modal" data-bs-target="#compilePayrollModal">
                <i class="fas fa-calculator me-2"></i>Run Monthly Payroll
            </button>
        </div>
    </div>

    <!-- Overview Metrics Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card payroll-card p-3">
                <div class="text-uppercase fw-bold mb-1" style="color: #0284c7; font-size: 0.72rem; letter-spacing: 0.5px;">Latest Payroll Net Volume</div>
                <div class="fw-bold text-primary mb-1" style="font-size: 1.35rem; color: #2563eb !important; font-weight: 700;">
                    <?= INST_CURRENCY_SYMBOL ?> <?= number_format($total_payroll_volume, 2) ?>
                </div>
                <div class="small text-muted" style="font-size: 0.75rem;"><i class="fas fa-check-circle me-1 text-success"></i> Disbursed / Net Payable</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card payroll-card p-3">
                <div class="text-uppercase fw-bold mb-1" style="color: #0284c7; font-size: 0.72rem; letter-spacing: 0.5px;">Configured Staff</div>
                <div class="fw-bold text-success mb-1" style="font-size: 1.35rem; color: #16a34a !important; font-weight: 700;">
                    <?= $total_configured_staff ?> <small class="text-muted fw-normal" style="font-size: 0.85rem;">/ <?= count($staff_users) ?> staff</small>
                </div>
                <div class="small text-muted" style="font-size: 0.75rem;"><i class="fas fa-users me-1"></i> Active salary structures</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card payroll-card p-3">
                <div class="text-uppercase fw-bold mb-1" style="color: #0284c7; font-size: 0.72rem; letter-spacing: 0.5px;">Monthly EOBI Remittance</div>
                <div class="fw-bold mb-1" style="font-size: 1.35rem; color: #d97706 !important; font-weight: 700;">
                    <?= INST_CURRENCY_SYMBOL ?> <?= number_format($total_eobi_remittance, 2) ?>
                </div>
                <div class="small text-muted" style="font-size: 0.75rem;"><i class="fas fa-university me-1 text-warning"></i> 1% Emp + 5% College Share</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card payroll-card p-3">
                <div class="text-uppercase fw-bold mb-1" style="color: #0284c7; font-size: 0.72rem; letter-spacing: 0.5px;">Statutory Wage Ceiling</div>
                <div class="fw-bold mb-1" style="font-size: 1.35rem; color: #7e22ce !important; font-weight: 700;">
                    Rs. 40,700
                </div>
                <div class="small text-muted" style="font-size: 0.75rem;"><i class="fas fa-shield-alt me-1 text-info"></i> Tier 5 Official Baseline</div>
            </div>
        </div>
    </div>

    <!-- Navigation Pills -->
    <ul class="nav nav-pills mb-4 gap-2" id="payrollTabs" role="tablist">
        <li class="nav-item">
            <button class="nav-link <?= $active_tab == 'runs' ? 'active' : '' ?> rounded-pill px-4" data-bs-toggle="tab" data-bs-target="#tab-runs">
                <i class="fas fa-calendar-alt me-2"></i>Monthly Compilation Runs
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab == 'structures' ? 'active' : '' ?> rounded-pill px-4" data-bs-toggle="tab" data-bs-target="#tab-structures">
                <i class="fas fa-sliders-h me-2"></i>Salary Structures (63/17/10/5/5)
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab == 'bank' ? 'active' : '' ?> rounded-pill px-4" data-bs-toggle="tab" data-bs-target="#tab-bank">
                <i class="fas fa-university me-2"></i>Bank Alfalah Transfer Schedule
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab == 'eobi' ? 'active' : '' ?> rounded-pill px-4" data-bs-toggle="tab" data-bs-target="#tab-eobi">
                <i class="fas fa-receipt me-2"></i>EOBI Statutory Schedule
            </button>
        </li>
    </ul>

    <!-- Tab Contents -->
    <div class="tab-content">

        <!-- TAB 1: Monthly Compilation Runs -->
        <div class="tab-pane fade <?= $active_tab == 'runs' ? 'show active' : '' ?>" id="tab-runs">
            <div class="card payroll-card p-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h5 class="fw-bold mb-0 text-dark">Compiled Monthly Payroll Registers</h5>
                    <span class="badge bg-light text-dark px-3 py-2 rounded-pill border">Showing Last 12 Cycles</span>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-light">
                            <tr>
                                <th class="py-3 px-3">RUN PERIOD</th>
                                <th class="py-3 px-3">STAFF COUNT</th>
                                <th class="py-3 px-3">TOTAL GROSS</th>
                                <th class="py-3 px-3">DEDUCTIONS</th>
                                <th class="py-3 px-3">NET PAYABLE</th>
                                <th class="py-3 px-3">EOBI TOTAL (6%)</th>
                                <th class="py-3 px-3">STATUS</th>
                                <th class="py-3 px-3 text-end">ACTIONS</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($payroll_runs)): ?>
                                <tr>
                                    <td colspan="8" class="text-center py-5 text-muted">
                                        <i class="fas fa-receipt fs-1 d-block mb-3 opacity-25"></i>
                                        No monthly payroll runs found. Click "Run Monthly Payroll" above to compile.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($payroll_runs as $run): ?>
                                    <tr>
                                        <td class="px-3 fw-bold text-dark">
                                            <?= htmlspecialchars($run['payroll_month'] . ' ' . $run['payroll_year']) ?>
                                            <div class="small text-muted fw-normal">Run Date: <?= date('d M, Y', strtotime($run['run_date'])) ?></div>
                                        </td>
                                        <td class="px-3 fw-bold"><?= (int)$run['total_staff_count'] ?></td>
                                        <td class="px-3 fw-bold text-primary"><?= INST_CURRENCY_SYMBOL ?> <?= number_format($run['total_gross_amount'], 2) ?></td>
                                        <td class="px-3 text-danger"><?= INST_CURRENCY_SYMBOL ?> <?= number_format($run['total_deductions_amount'], 2) ?></td>
                                        <td class="px-3 fw-bold text-success fs-6"><?= INST_CURRENCY_SYMBOL ?> <?= number_format($run['total_net_payable'], 2) ?></td>
                                        <td class="px-3 fw-bold text-warning"><?= INST_CURRENCY_SYMBOL ?> <?= number_format($run['total_eobi_employee'] + $run['total_eobi_employer'], 2) ?></td>
                                        <td class="px-3">
                                            <?php if ($run['status'] === 'finalized'): ?>
                                                <span class="badge bg-success px-3 py-1.5 rounded-pill"><i class="fas fa-lock me-1"></i>Finalized</span>
                                            <?php else: ?>
                                                <span class="badge bg-warning text-dark px-3 py-1.5 rounded-pill"><i class="fas fa-edit me-1"></i>Draft</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 text-end">
                                            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 me-1" onclick="viewPayrollSummary(<?= (int)$run['id'] ?>)">
                                                <i class="fas fa-eye me-1"></i>Summary
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-info rounded-pill px-3 me-1" onclick="viewEobiSchedule(<?= (int)$run['id'] ?>)">
                                                <i class="fas fa-receipt me-1"></i>EOBI
                                            </button>
                                            <?php if ($run['status'] === 'draft'): ?>
                                                <button type="button" class="btn btn-sm btn-success rounded-pill px-3" onclick="finalizePayrollRun(<?= (int)$run['id'] ?>)">
                                                    <i class="fas fa-check me-1"></i>Lock
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TAB 2: Salary Structures Setup -->
        <div class="tab-pane fade <?= $active_tab == 'structures' ? 'show active' : '' ?>" id="tab-structures">
            <div class="row g-4">
                <!-- Configuration Form -->
                <div class="col-lg-5">
                    <div class="card payroll-card p-4">
                        <h5 class="fw-bold mb-3 text-dark d-flex align-items-center">
                            <i class="fas fa-sliders-h me-2 text-primary"></i>Configure Staff Salary
                        </h5>
                        <p class="text-muted small mb-4">Enter the gross salary. Allowances are dynamically allocated using the FoxPro $63/17/10/5/5$ statutory institutional formula.</p>

                        <form id="salaryStructureForm">
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-dark">Staff Member *</label>
                                <select class="form-select rounded-3 bg-light border-0" name="staff_id" id="structStaffSelect" required>
                                    <option value="">Choose Staff Member...</option>
                                    <?php foreach ($staff_users as $su): ?>
                                        <option value="<?= (int)$su['id'] ?>">
                                            <?= htmlspecialchars($su['name']) ?> (<?= htmlspecialchars($su['designation'] ?: ucfirst($su['role'])) ?>)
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
                                    <input type="number" step="0.01" class="form-control rounded-3 bg-light border-0 fw-bold text-primary" name="gross_salary" id="grossSalaryInput" placeholder="100,000" required>
                                </div>
                            </div>

                            <!-- Dynamic 63/17/10/5/5 Breakdown Preview -->
                            <div class="p-3 bg-light rounded-4 mb-3 border">
                                <div class="small fw-bold text-muted mb-2 text-uppercase" style="letter-spacing: 0.5px;">Live 63/17/10/5/5 Allocation Preview</div>
                                <div class="d-flex flex-wrap gap-1">
                                    <span class="breakdown-badge bg-basic">Basic (63%): <strong id="lblBasic">Rs. 0</strong></span>
                                    <span class="breakdown-badge bg-house">House (17%): <strong id="lblHouse">Rs. 0</strong></span>
                                    <span class="breakdown-badge bg-medical">Medical (10%): <strong id="lblMedical">Rs. 0</strong></span>
                                    <span class="breakdown-badge bg-conv">Conv (5%): <strong id="lblConv">Rs. 0</strong></span>
                                    <span class="breakdown-badge bg-utility">Utility (5%): <strong id="lblUtility">Rs. 0</strong></span>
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
                                        <option value="">Default Statutory (Tier 5 - Rs. 407/2035)</option>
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
                                    <label class="form-label small fw-bold text-dark">Bank Alfalah Account #</label>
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
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <h5 class="fw-bold mb-0 text-dark">Configured Staff Salary Profiles</h5>
                            <span class="badge bg-light text-primary px-3 py-1.5 rounded-pill border fw-bold">
                                <?= count($salary_structures) ?> Active Profiles
                            </span>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="bg-light">
                                    <tr>
                                        <th class="py-3 px-3">STAFF MEMBER</th>
                                        <th class="py-3 px-3">GROSS PAY</th>
                                        <th class="py-3 px-3">BASIC (63%)</th>
                                        <th class="py-3 px-3">EOBI SLAB</th>
                                        <th class="py-3 px-3">MODE</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($salary_structures)): ?>
                                        <tr>
                                            <td colspan="5" class="text-center py-5 text-muted">
                                                No staff salary structures configured yet.
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($salary_structures as $str): ?>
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
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 3: Bank Alfalah Transfer Schedule -->
        <div class="tab-pane fade <?= $active_tab == 'bank' ? 'show active' : '' ?>" id="tab-bank">
            <div class="card payroll-card p-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h5 class="fw-bold mb-1 text-dark d-flex align-items-center">
                            <i class="fas fa-university me-2 text-primary"></i>Bank Alfalah Direct Account Credit Schedule
                        </h5>
                        <p class="text-muted small mb-0">Parity with legacy `salary60.frx` bank advice sheet for direct branch salary upload</p>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3" onclick="exportBankScheduleCsv()">
                            <i class="fas fa-file-csv me-1"></i>Export Bank CSV
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" onclick="window.print()">
                            <i class="fas fa-print me-1"></i>Print Bank Advice
                        </button>
                    </div>
                </div>

                <div id="bankScheduleContent">
                    <div class="alert alert-info border-0 rounded-4 p-3 mb-4">
                        <i class="fas fa-info-circle me-2"></i>
                        Select a compiled monthly payroll run above or click "Summary" to populate the active Bank Alfalah disbursement schedule.
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 4: EOBI Statutory Schedule -->
        <div class="tab-pane fade <?= $active_tab == 'eobi' ? 'show active' : '' ?>" id="tab-eobi">
            <div class="card payroll-card p-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h5 class="fw-bold mb-1 text-dark d-flex align-items-center">
                            <i class="fas fa-receipt me-2 text-warning"></i>Monthly EOBI Statutory Remittance Schedule
                        </h5>
                        <p class="text-muted small mb-0">Parity with legacy `eobi.frx` institutional deposit form for National Bank of Pakistan (NBP)</p>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" onclick="window.print()">
                        <i class="fas fa-print me-1"></i>Print EOBI Schedule
                    </button>
                </div>

                <div id="eobiScheduleContent">
                    <div class="alert alert-warning border-0 rounded-4 p-3 mb-4">
                        <i class="fas fa-exclamation-circle me-2"></i>
                        Select a compiled monthly payroll run from Tab 1 and click "EOBI" to inspect the official statutory schedule.
                    </div>
                </div>
            </div>
        </div>

    </div>

</div>

<!-- Compile Monthly Payroll Modal -->
<div class="modal fade" id="compilePayrollModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <h5 class="fw-bold text-dark mb-0"><i class="fas fa-calculator me-2 text-primary"></i>Compile Monthly Payroll</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-muted small mb-4">Executes the compilation pipeline across all active staff salary structures. Applies gross allowances, statutory EOBI deductions, and net pay calculations.</p>

                <form id="compilePayrollForm">
                    <div class="row g-3 mb-4">
                        <div class="col-6">
                            <label class="form-label small fw-bold">Select Month</label>
                            <select class="form-select rounded-3 bg-light border-0" name="month" required>
                                <?php for ($m = 1; $m <= 12; $m++): ?>
                                    <option value="<?= date('F', mktime(0, 0, 0, $m, 1)) ?>" <?= $m == date('n') ? 'selected' : '' ?>>
                                        <?= date('F', mktime(0, 0, 0, $m, 1)) ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold">Select Year</label>
                            <input type="number" class="form-control rounded-3 bg-light border-0" name="year" value="<?= date('Y') ?>" required>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 rounded-pill py-2.5 fw-bold shadow-sm">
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
                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" onclick="window.print()">
                        <i class="fas fa-print me-1"></i>Print Slip
                    </button>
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

<!-- Global JS Token Initializers -->
<script nonce="<?= CSP_NONCE ?>">
window.csrfToken = <?= json_encode($_SESSION['csrf_token'] ?? '') ?>;
window.currencySymbol = <?= json_encode(INST_CURRENCY_SYMBOL) ?>;
</script>
<script nonce="<?= CSP_NONCE ?>" src="assets/js/payroll.js?v=<?= time() ?>"></script>

</body>
</html>
