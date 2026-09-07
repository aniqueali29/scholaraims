<?php
/**
 * Finance Settings - Salary Allocation & Attendance Deduction Policy Tab Partial
 */
defined('APP_SECURE') or define('APP_SECURE', true);
?>
<div class="tab-pane fade <?= $active_tab === 'salary_policy' ? 'show active' : '' ?>" id="tab-salary-policy" role="tabpanel">
    <div class="card finance-settings-card border-0 shadow-sm rounded-4 p-4">
        <div class="d-flex align-items-center gap-3 mb-4">
            <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0 fs-card-icon-indigo">
                <i class="fas fa-sliders-h fs-5"></i>
            </div>
            <div>
                <h5 class="fw-bold mb-0 text-dark">Salary Allocation &amp; Attendance Deduction Policy</h5>
                <p class="text-muted small mb-0">Configure standard gross salary component percentages and statutory attendance deduction rules</p>
            </div>
        </div>

        <form id="payrollPolicyForm" method="POST">
            <input type="hidden" name="action" value="save_payroll_settings">
            <input type="hidden" name="deduction_policy_submitted" value="1">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">

            <!-- Section 1: Standard Salary Structure Breakdown -->
            <div class="mb-4">
                <h6 class="fw-bold text-dark d-flex align-items-center mb-3">
                    <i class="fas fa-percent me-2 text-primary"></i>Gross Salary Component Percentages
                </h6>
                <div class="row g-3">
                    <div class="col-sm-6 col-md-3">
                        <label class="form-label small fw-bold text-dark">Basic Salary %</label>
                        <input type="number" step="0.01" min="0" max="100" class="form-control border-0 bg-light fw-semibold" name="basic_rate_percent" value="<?= htmlspecialchars((string)($payroll_settings['basic_rate_percent'] ?? 60)) ?>">
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <label class="form-label small fw-bold text-dark">House Rent Allowance %</label>
                        <input type="number" step="0.01" min="0" max="100" class="form-control border-0 bg-light fw-semibold" name="house_rate_percent" value="<?= htmlspecialchars((string)($payroll_settings['house_rate_percent'] ?? 20)) ?>">
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <label class="form-label small fw-bold text-dark">Medical Allowance %</label>
                        <input type="number" step="0.01" min="0" max="100" class="form-control border-0 bg-light fw-semibold" name="medical_rate_percent" value="<?= htmlspecialchars((string)($payroll_settings['medical_rate_percent'] ?? 10)) ?>">
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <label class="form-label small fw-bold text-dark">Conveyance Allowance %</label>
                        <input type="number" step="0.01" min="0" max="100" class="form-control border-0 bg-light fw-semibold" name="conveyance_rate_percent" value="<?= htmlspecialchars((string)($payroll_settings['conveyance_rate_percent'] ?? 5)) ?>">
                    </div>
                </div>
                <div class="form-text small text-muted mt-2">Default statutory allocation: 60% Basic, 20% House, 10% Medical, 5% Conveyance. Remaining percentage constitutes special allowance.</div>
            </div>

            <div class="mb-4">
                <label class="form-label small fw-bold text-dark">Default Staff Disbursement Bank</label>
                <input type="text" class="form-control border-0 bg-light fw-semibold" name="default_bank_name" value="<?= htmlspecialchars($payroll_settings['default_bank_name'] ?? '') ?>" placeholder="e.g. Meezan Bank Limited">
            </div>

            <hr class="my-4">

            <!-- Section 2: Attendance & Leave Deduction Policy -->
            <div class="mb-4">
                <h6 class="fw-bold text-dark d-flex align-items-center mb-3">
                    <i class="fas fa-calendar-minus me-2 text-danger"></i>Attendance &amp; Leave Deduction Policy
                </h6>
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-dark">Salary Day Divisor</label>
                        <input type="number" step="1" min="1" max="365" class="form-control border-0 bg-light fw-semibold" name="salary_day_divisor" value="<?= htmlspecialchars((string)($payroll_settings['salary_day_divisor'] ?? 30)) ?>" title="Number of days to divide monthly salary by to get per-day rate">
                        <div class="form-text small text-muted">Standard divisor: 30 days.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-dark">Paid Leave Allowance / Month</label>
                        <input type="number" step="0.5" min="0" max="31" class="form-control border-0 bg-light fw-semibold" name="paid_leave_allowance_per_month" value="<?= htmlspecialchars((string)($payroll_settings['paid_leave_allowance_per_month'] ?? '0.00')) ?>" title="Days of paid leave allowed per month before deduction">
                        <div class="form-text small text-muted">Exempt days before deduction kicks in.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-dark">Deduction Basis</label>
                        <select class="form-select border-0 bg-light fw-semibold" name="deduction_basis">
                            <option value="gross_salary" <?= ($payroll_settings['deduction_basis'] ?? 'gross_salary') === 'gross_salary' ? 'selected' : '' ?>>Gross Salary (Gross &divide; Divisor)</option>
                            <option value="basic_salary" <?= ($payroll_settings['deduction_basis'] ?? '') === 'basic_salary' ? 'selected' : '' ?>>Basic Salary (Basic &divide; Divisor)</option>
                        </select>
                    </div>
                </div>

                <div class="bg-light p-3 rounded-3 mb-3 border">
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" role="switch" id="fsSwitchExcessLeave" name="enable_excess_leave_deduction" value="1" <?= !empty($payroll_settings['enable_excess_leave_deduction']) ? 'checked' : '' ?>>
                        <label class="form-check-label small fw-bold text-dark" for="fsSwitchExcessLeave">Enable Excess Leave Deduction (Unapproved/unpaid absences)</label>
                    </div>
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" role="switch" id="fsSwitchLateJoining" name="enable_late_joining_deduction" value="1" <?= !empty($payroll_settings['enable_late_joining_deduction']) ? 'checked' : '' ?>>
                        <label class="form-check-label small fw-bold text-dark" for="fsSwitchLateJoining">Enable Late Joining Deduction (Prorated salary for mid-month joining)</label>
                    </div>
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="fsSwitchManualOverride" name="allow_manual_override" value="1" <?= !empty($payroll_settings['allow_manual_override']) ? 'checked' : '' ?>>
                        <label class="form-check-label small fw-bold text-dark" for="fsSwitchManualOverride">Allow Manual Deduction Overrides during monthly compilation</label>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary rounded-pill px-4 py-2.5 fw-bold shadow-sm">
                    <i class="fas fa-save me-2"></i>Save Salary &amp; Attendance Policies
                </button>
            </div>
        </form>
    </div>
</div>
