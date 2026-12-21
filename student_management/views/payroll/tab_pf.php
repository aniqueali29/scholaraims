<?php
/**
 * ScholarAIMS - Provident Fund Workflow & Reports View Partial
 * Parity: FoxPro pf_rate.dbf, pf_loan.scx, and monthly/annual PF contribution schedules
 *
 * Variables expected from payroll.php:
 * @var array $pf_policies
 * @var array $payroll_runs
 * @var int $institution_id
 */

$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$activePolicy = null;
foreach ($pf_policies as $pol) {
    if (!empty($pol['is_active'])) {
        $activePolicy = $pol;
        break;
    }
}
if (!$activePolicy && !empty($pf_policies)) {
    $activePolicy = $pf_policies[0];
}

$latestRunId = !empty($payroll_runs) ? (int)$payroll_runs[0]['id'] : 0;
$selectedRunId = !empty($_GET['pf_run_id']) && is_numeric($_GET['pf_run_id']) ? (int)$_GET['pf_run_id'] : $latestRunId;

$pfMonthlyData = [];
if ($selectedRunId > 0) {
    try {
        $pfMonthlyData = $payrollService->getMonthlyPfSchedule($institution_id, $selectedRunId);
    } catch (Throwable $e) {
        $pfMonthlyData = [];
    }
}
?>

<div class="card payroll-card p-4 mb-4">
    <!-- Header & Action Toolbar -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 pb-3 border-bottom">
        <div>
            <h5 class="fw-bold mb-1 text-dark d-flex align-items-center">
                <i class="fas fa-piggy-bank me-2 text-success"></i>Provident Fund Management &amp; Contribution Schedules
            </h5>
            <p class="text-muted small mb-0">Dual-matching employee &amp; employer contribution tracking</p>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 shadow-sm" data-bs-toggle="modal" data-bs-target="#pfPolicyModal">
                <i class="fas fa-sliders-h me-1"></i>Configure PF Rates
            </button>
            <?php if ($selectedRunId > 0): ?>
                <?php if ($canExportPayroll): ?>
                    <a href="payroll.php?action=export_pf_schedule_csv&run_id=<?= $selectedRunId ?>" class="btn btn-sm btn-outline-success rounded-pill px-3 shadow-sm">
                        <i class="fas fa-file-csv me-1"></i>Export Schedule CSV
                    </a>
                    <a href="print_payroll_sheet.php?type=pf&run_id=<?= $selectedRunId ?>" target="_blank" class="btn btn-sm btn-primary rounded-pill px-3 shadow-sm">
                        <i class="fas fa-print me-1"></i>Print PF Sheet
                    </a>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Active Policy Overview Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card p-3 border rounded-4 shadow-sm h-100 bg-light">
                <div class="text-uppercase fw-bold text-muted small mb-1">Employee Deduction Rate</div>
                <div class="fs-4 fw-bold text-primary mb-1">
                    <?= number_format((float)($activePolicy['employee_rate_percent'] ?? 10.0), 1) ?>%
                </div>
                <div class="small text-muted"><i class="fas fa-user-minus me-1 text-primary"></i> Deducted from Basic Pay</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card p-3 border rounded-4 shadow-sm h-100 bg-light">
                <div class="text-uppercase fw-bold text-muted small mb-1">Employer Matching Share</div>
                <div class="fs-4 fw-bold text-success mb-1">
                    <?= number_format((float)($activePolicy['employer_rate_percent'] ?? 10.0), 1) ?>%
                </div>
                <div class="small text-muted"><i class="fas fa-building me-1 text-success"></i> Matched by Institution</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card p-3 border rounded-4 shadow-sm h-100 bg-light">
                <div class="text-uppercase fw-bold text-muted small mb-1">Subscribing Staff (Cycle)</div>
                <div class="fs-4 fw-bold text-dark mb-1">
                    <?= !empty($pfMonthlyData['total_staff']) ? (int)$pfMonthlyData['total_staff'] : 0 ?>
                </div>
                <div class="small text-muted"><i class="fas fa-users me-1 text-info"></i> Active PF Contributors</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card p-3 border rounded-4 shadow-sm h-100 bg-light">
                <div class="text-uppercase fw-bold text-muted small mb-1">Total Monthly PF Remittance</div>
                <div class="fs-4 fw-bold text-warning mb-1">
                    <?= $currency ?> <?= number_format((float)($pfMonthlyData['grand_total_pf'] ?? 0.0), 2) ?>
                </div>
                <div class="small text-muted"><i class="fas fa-vault me-1 text-warning"></i> Emp + Employer Combined</div>
            </div>
        </div>
    </div>

    <!-- Cycle Selector Form -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
        <form method="GET" action="payroll.php" class="d-flex align-items-center gap-2">
            <input type="hidden" name="tab" value="pf">
            <label class="small text-muted fw-bold text-nowrap">Select Payroll Cycle:</label>
            <select name="pf_run_id" id="pfCycleSelect" class="form-select form-select-sm rounded-pill" style="min-width: 220px;">
                <?php if (empty($payroll_runs)): ?>
                    <option value="">No payroll cycles available</option>
                <?php else: ?>
                    <?php foreach ($payroll_runs as $pr): ?>
                        <option value="<?= (int)$pr['id'] ?>" <?= ($selectedRunId === (int)$pr['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($pr['payroll_month'] . ' ' . $pr['payroll_year']) ?> (<?= ucfirst($pr['status']) ?>)
                        </option>
                    <?php endforeach; ?>
                <?php endif; ?>
            </select>
        </form>

        <span class="badge bg-light text-dark border px-3 py-2 rounded-pill">
            <i class="fas fa-info-circle me-1 text-primary"></i>Formula: (Basic Salary × Rate %) with 1:1 Matching
        </span>
    </div>

    <!-- Staff Contribution Schedule Table -->
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="bg-light">
                <tr>
                    <th class="py-3 px-3">SR #</th>
                    <th class="py-3 px-3">EMPLOYEE</th>
                    <th class="py-3 px-3">DESIGNATION &amp; DEPT</th>
                    <th class="py-3 px-3 text-end">BASIC SALARY</th>
                    <th class="py-3 px-3 text-end">EMPLOYEE SHARE</th>
                    <th class="py-3 px-3 text-end">EMPLOYER SHARE</th>
                    <th class="py-3 px-3 text-end">TOTAL DEPOSIT</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($pfMonthlyData['items'])): ?>
                    <tr>
                        <td colspan="7" class="text-center py-5 text-muted">
                            <i class="fas fa-piggy-bank fs-1 d-block mb-3 opacity-25"></i>
                            No Provident Fund contributions found for the selected payroll cycle. Ensure staff salary structures have <em>is_pf_active</em> enabled.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php $sr = 1; foreach ($pfMonthlyData['items'] as $item): ?>
                        <tr>
                            <td class="px-3 text-muted"><?= $sr++ ?></td>
                            <td class="px-3">
                                <div class="fw-bold text-dark"><?= htmlspecialchars($item['staff_name']) ?></div>
                                <div class="small text-muted">Code: <?= htmlspecialchars($item['employee_code'] ?? '-') ?> | CNIC: <?= htmlspecialchars($item['cnic_no'] ?? '-') ?></div>
                            </td>
                            <td class="px-3">
                                <div><?= htmlspecialchars($item['designation'] ?? '-') ?></div>
                                <div class="small text-muted"><?= htmlspecialchars($item['department'] ?? '-') ?></div>
                            </td>
                            <td class="px-3 text-end fw-bold">
                                <?= $currency ?> <?= number_format((float)$item['basic_salary'], 2) ?>
                            </td>
                            <td class="px-3 text-end text-primary fw-bold">
                                <?= $currency ?> <?= number_format((float)$item['employee_share'], 2) ?>
                            </td>
                            <td class="px-3 text-end text-success fw-bold">
                                <?= $currency ?> <?= number_format((float)$item['employer_share'], 2) ?>
                            </td>
                            <td class="px-3 text-end text-dark fw-bold">
                                <?= $currency ?> <?= number_format((float)$item['total_contribution'], 2) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <?php if (!empty($pfMonthlyData['items'])): ?>
                <tfoot class="bg-light fw-bold border-top">
                    <tr>
                        <td colspan="3" class="px-3 py-3 text-uppercase">Cycle Totals</td>
                        <td class="px-3 py-3 text-end">-</td>
                        <td class="px-3 py-3 text-end text-primary">
                            <?= $currency ?> <?= number_format((float)($pfMonthlyData['total_employee_share'] ?? 0), 2) ?>
                        </td>
                        <td class="px-3 py-3 text-end text-success">
                            <?= $currency ?> <?= number_format((float)($pfMonthlyData['total_employer_share'] ?? 0), 2) ?>
                        </td>
                        <td class="px-3 py-3 text-end text-dark fs-6">
                            <?= $currency ?> <?= number_format((float)($pfMonthlyData['grand_total_pf'] ?? 0), 2) ?>
                        </td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<!-- Modal: Configure PF Policy -->
<div class="modal fade" id="pfPolicyModal" tabindex="-1" aria-labelledby="pfPolicyModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content rounded-4 border-0 shadow" id="pfPolicyForm">
            <input type="hidden" name="action" value="save_pf_policy">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
            <input type="hidden" name="id" value="<?= !empty($activePolicy['id']) ? (int)$activePolicy['id'] : '' ?>">

            <div class="modal-header border-bottom pb-3">
                <h5 class="modal-title fw-bold" id="pfPolicyModalLabel">
                    <i class="fas fa-piggy-bank me-2 text-success"></i>Configure Provident Fund Policy
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body py-4">
                <div class="mb-3">
                    <label class="form-label fw-bold small">Employee Deduction Rate (%) <span class="text-danger">*</span></label>
                    <input type="number" step="0.01" min="0" max="100" class="form-control rounded-3" name="employee_rate_percent" value="<?= htmlspecialchars($activePolicy['employee_rate_percent'] ?? '10.00') ?>" required>
                    <div class="form-text">Standard Pakistani school rate is 10% of basic pay.</div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold small">Employer Matching Share Rate (%) <span class="text-danger">*</span></label>
                    <input type="number" step="0.01" min="0" max="100" class="form-control rounded-3" name="employer_rate_percent" value="<?= htmlspecialchars($activePolicy['employer_rate_percent'] ?? '10.00') ?>" required>
                    <div class="form-text">Typically matches employee deduction 1:1 (10%).</div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold small">Annual Interest Rate (%) [Optional]</label>
                    <input type="number" step="0.01" min="0" max="100" class="form-control rounded-3" name="interest_rate_percent" value="<?= htmlspecialchars($activePolicy['interest_rate_percent'] ?? '0.00') ?>">
                    <div class="form-text">Applicable for annual PF balance interest crediting.</div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold small">Effective Date <span class="text-danger">*</span></label>
                    <input type="date" class="form-control rounded-3" name="effective_date" value="<?= htmlspecialchars($activePolicy['effective_date'] ?? date('Y-01-01')) ?>" required>
                </div>

                <div class="mb-3 form-check">
                    <input type="checkbox" class="form-check-input" id="pfIsActive" name="is_active" value="1" <?= (!empty($activePolicy['is_active']) || empty($pf_policies)) ? 'checked' : '' ?>>
                    <label class="form-check-label fw-bold small" for="pfIsActive">Set as Active Institution Policy</label>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold small">Notes / Regulatory Reference</label>
                    <textarea class="form-control rounded-3" name="notes" rows="2" placeholder="e.g., Adopted per Board of Governors Resolution..."><?= htmlspecialchars($activePolicy['notes'] ?? '') ?></textarea>
                </div>
            </div>

            <div class="modal-footer border-top pt-3">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success rounded-pill px-4 shadow-sm" id="btnSavePfPolicy">
                    <i class="fas fa-check me-1"></i>Save Policy
                </button>
            </div>
        </form>
    </div>
</div>
