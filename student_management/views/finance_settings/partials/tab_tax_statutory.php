<?php
/**
 * Finance Settings - Income Tax & SESSI Statutory Policies Tab Partial
 */
defined('APP_SECURE') or define('APP_SECURE', true);
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
?>
<div class="tab-pane fade <?= $active_tab === 'tax_statutory' ? 'show active' : '' ?>" id="tab-tax-statutory" role="tabpanel">
    <div class="card finance-settings-card border-0 shadow-sm rounded-4 p-4 mb-4">
        <div class="d-flex align-items-center gap-3 mb-4">
            <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0 fs-card-icon-blue">
                <i class="fas fa-file-invoice-dollar fs-5"></i>
            </div>
            <div>
                <h5 class="fw-bold mb-0 text-dark">Income Tax &amp; SESSI Statutory Policies</h5>
                <p class="text-muted small mb-0">Manage FBR annual tax slabs, monthly withholding brackets, and provincial SESSI social security rules</p>
            </div>
        </div>

        <form id="taxPolicyForm" method="POST">
            <input type="hidden" name="action" value="save_income_tax_policy">
            <input type="hidden" name="tax_policy_submitted" value="1">
            <input type="hidden" name="sessi_policy_submitted" value="1">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label small fw-bold text-dark">Tax Calculation Basis</label>
                    <select class="form-select border-0 bg-light fw-semibold" name="tax_calculation_basis">
                        <option value="taxable_gross" <?= ($payroll_settings['tax_calculation_basis'] ?? 'taxable_gross') === 'taxable_gross' ? 'selected' : '' ?>>Taxable Gross Salary (Standard)</option>
                        <option value="basic_salary" <?= ($payroll_settings['tax_calculation_basis'] ?? '') === 'basic_salary' ? 'selected' : '' ?>>Basic Salary Only</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-bold text-dark">Annualization Mode</label>
                    <select class="form-select border-0 bg-light fw-semibold" name="annualization_mode">
                        <option value="monthly_x12" selected>Monthly &times; 12 Months (Statutory)</option>
                    </select>
                </div>
            </div>

            <div class="bg-light p-3 rounded-3 mb-4 border">
                <div class="form-check form-switch mb-2">
                    <input class="form-check-input" type="checkbox" role="switch" id="fsSwitchEnableTax" name="enable_income_tax_withholding" value="1" <?= !empty($payroll_settings['enable_income_tax_withholding']) ? 'checked' : '' ?>>
                    <label class="form-check-label small fw-bold text-dark" for="fsSwitchEnableTax">Enable Income Tax Withholding on Monthly Payroll</label>
                </div>
                <div class="form-check form-switch mb-2">
                    <input class="form-check-input" type="checkbox" role="switch" id="fsSwitchAllowTaxOverride" name="allow_tax_manual_override" value="1" <?= !empty($payroll_settings['allow_tax_manual_override']) ? 'checked' : '' ?>>
                    <label class="form-check-label small fw-bold text-dark" for="fsSwitchAllowTaxOverride">Allow Manual Tax Overrides during payroll register compilation</label>
                </div>
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="fsSwitchEnableSessi" name="enable_sessi" value="1" <?= !empty($payroll_settings['enable_sessi']) ? 'checked' : '' ?>>
                    <label class="form-check-label small fw-bold text-dark" for="fsSwitchEnableSessi">Enable Global SESSI Social Security Statutory Deduction</label>
                </div>
            </div>

            <div class="d-flex justify-content-end mb-4">
                <button type="submit" class="btn btn-primary rounded-pill px-4 py-2.5 fw-bold shadow-sm">
                    <i class="fas fa-save me-2"></i>Save Tax &amp; SESSI Policy
                </button>
            </div>
        </form>

        <hr class="my-4">

        <!-- Income Tax Slabs & Brackets Table -->
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h6 class="fw-bold mb-0 text-dark d-flex align-items-center">
                    <i class="fas fa-layer-group me-2 text-primary"></i>Configured Income Tax Brackets (Fiscal Year <?= date('Y') ?>-<?= date('Y') + 1 ?>)
                </h6>
                <div class="text-muted small">Annual income brackets with fixed tax and marginal percentage rates</div>
            </div>
            <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 fw-bold shadow-sm" id="btnAddNewTaxSlab" data-bs-toggle="modal" data-bs-target="#taxSlabModal">
                <i class="fas fa-plus me-1"></i>Add Tax Bracket
            </button>
        </div>

        <div class="table-responsive mb-4">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th class="py-2.5 px-3 small text-uppercase">SLAB / FY</th>
                        <th class="py-2.5 px-3 text-end small text-uppercase">ANNUAL RANGE</th>
                        <th class="py-2.5 px-3 text-end small text-uppercase">FIXED TAX</th>
                        <th class="py-2.5 px-3 text-end small text-uppercase">RATE %</th>
                        <th class="py-2.5 px-3 text-end small text-uppercase">EXCESS OVER</th>
                        <th class="py-2.5 px-3 small text-uppercase">STATUS</th>
                        <th class="py-2.5 px-3 text-end small text-uppercase">ACTION</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($tax_slabs)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted small">No income tax brackets configured yet. Click "Add Tax Bracket" above to create one.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($tax_slabs as $ts): ?>
                            <tr>
                                <td class="px-3">
                                    <div class="fw-bold text-dark"><?= htmlspecialchars($ts['slab_name'] ?? 'Slab') ?></div>
                                    <div class="small text-muted"><?= htmlspecialchars($ts['fiscal_year'] ?? '') ?></div>
                                </td>
                                <td class="px-3 text-end font-monospace">
                                    <?= $currency ?> <?= number_format((float)($ts['annual_income_from'] ?? 0), 2) ?>
                                    <?= ($ts['annual_income_to'] !== null && $ts['annual_income_to'] > 0)
                                        ? ' – ' . $currency . ' ' . number_format((float)$ts['annual_income_to'], 2)
                                        : ' <span class="badge bg-light text-dark border">Open-ended</span>' ?>
                                </td>
                                <td class="px-3 text-end font-monospace"><?= $currency ?> <?= number_format((float)($ts['fixed_tax_amount'] ?? 0), 2) ?></td>
                                <td class="px-3 text-end font-monospace fw-bold text-primary"><?= number_format((float)($ts['rate_percent'] ?? 0), 2) ?>%</td>
                                <td class="px-3 text-end font-monospace"><?= $currency ?> <?= number_format((float)($ts['excess_over_amount'] ?? 0), 2) ?></td>
                                <td class="px-3"><span class="badge <?= !empty($ts['is_active']) ? 'bg-success' : 'bg-secondary' ?>"><?= !empty($ts['is_active']) ? 'Active' : 'Inactive' ?></span></td>
                                <td class="px-3 text-end">
                                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 btn-edit-tax-slab"
                                            data-id="<?= (int)$ts['id'] ?>"
                                            data-fiscal-year="<?= htmlspecialchars($ts['fiscal_year'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                            data-name="<?= htmlspecialchars($ts['slab_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                            data-income-from="<?= htmlspecialchars((string)($ts['annual_income_from'] ?? 0), ENT_QUOTES, 'UTF-8') ?>"
                                            data-income-to="<?= htmlspecialchars((string)($ts['annual_income_to'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-fixed-tax="<?= htmlspecialchars((string)($ts['fixed_tax_amount'] ?? 0), ENT_QUOTES, 'UTF-8') ?>"
                                            data-rate-percent="<?= htmlspecialchars((string)($ts['rate_percent'] ?? 0), ENT_QUOTES, 'UTF-8') ?>"
                                            data-excess-over="<?= htmlspecialchars((string)($ts['excess_over_amount'] ?? 0), ENT_QUOTES, 'UTF-8') ?>"
                                            data-effective-from="<?= htmlspecialchars($ts['effective_from'] ?? '1970-01-01', ENT_QUOTES, 'UTF-8') ?>"
                                            data-effective-to="<?= htmlspecialchars($ts['effective_to'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                            data-active="<?= !empty($ts['is_active']) ? '1' : '0' ?>">
                                        Edit
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Tax Live Preview Calculator -->
        <div class="card border rounded-4 p-3 mb-4 bg-light">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold mb-0 text-dark d-flex align-items-center">
                    <i class="fas fa-calculator me-2 text-info"></i>Income Tax Live Preview Calculator
                </h6>
                <span class="badge bg-white text-primary border">Statutory Simulation</span>
            </div>
            <div class="row g-3 align-items-end">
                <div class="col-md-5">
                    <label class="form-label small fw-bold text-dark">Monthly Taxable Gross (<?= $currency ?>)</label>
                    <input type="number" step="100" min="0" class="form-control rounded-3 bg-white border" id="taxPreviewMonthlyInput" placeholder="e.g. 100000" value="100000">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold text-dark">Fiscal Year (Optional)</label>
                    <input type="text" class="form-control rounded-3 bg-white border" id="taxPreviewFyInput" placeholder="e.g. <?= date('Y') ?>-<?= date('Y')+1 ?>">
                </div>
                <div class="col-md-3">
                    <button type="button" class="btn btn-outline-primary w-100 rounded-pill py-2 fw-bold" id="btnRunTaxPreview">
                        <i class="fas fa-bolt me-1"></i>Calculate
                    </button>
                </div>
            </div>
            <div id="taxPreviewResultBox" class="mt-3 p-3 bg-white rounded-3 border d-none">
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

        <hr class="my-4">

        <!-- SESSI Statutory Policies Table -->
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h6 class="fw-bold mb-0 text-dark d-flex align-items-center">
                    <i class="fas fa-shield-alt me-2 text-success"></i>SESSI Statutory Policies
                </h6>
                <div class="text-muted small">Provincial Social Security Institution compliance policies and contribution rates</div>
            </div>
            <button type="button" class="btn btn-sm btn-success rounded-pill px-3 fw-bold shadow-sm" id="btnAddNewSessi" data-bs-toggle="modal" data-bs-target="#sessiPolicyModal">
                <i class="fas fa-plus me-1"></i>Add SESSI Policy
            </button>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th class="py-2.5 px-3 small text-uppercase">POLICY</th>
                        <th class="py-2.5 px-3 small text-uppercase">BASIS</th>
                        <th class="py-2.5 px-3 text-end small text-uppercase">WAGE CEILING</th>
                        <th class="py-2.5 px-3 text-end small text-uppercase">EMPLOYEE</th>
                        <th class="py-2.5 px-3 text-end small text-uppercase">EMPLOYER</th>
                        <th class="py-2.5 px-3 small text-uppercase">EFFECTIVE</th>
                        <th class="py-2.5 px-3 small text-uppercase">STATUS</th>
                        <th class="py-2.5 px-3 text-end small text-uppercase">ACTION</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($sessi_policies)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-4 text-muted small">No SESSI statutory policies configured yet. Click "Add SESSI Policy" above to define one.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($sessi_policies as $sp): ?>
                            <tr>
                                <td class="px-3 fw-bold"><?= htmlspecialchars($sp['policy_name']) ?></td>
                                <td class="px-3"><span class="badge bg-light text-dark border"><?= htmlspecialchars(str_replace('_', ' ', ucfirst($sp['contribution_basis']))) ?></span></td>
                                <td class="px-3 text-end font-monospace">
                                    <?= $sp['wage_ceiling'] !== null ? $currency . ' ' . number_format($sp['wage_ceiling'], 2) : '<span class="text-muted">None</span>' ?>
                                </td>
                                <td class="px-3 text-end font-monospace">
                                    <?php if ($sp['contribution_basis'] === 'fixed'): ?>
                                        <?= $currency ?> <?= number_format($sp['employee_fixed_amount'], 2) ?>
                                    <?php else: ?>
                                        <?= number_format($sp['employee_rate_percent'], 2) ?>%
                                    <?php endif; ?>
                                </td>
                                <td class="px-3 text-end font-monospace">
                                    <?php if ($sp['contribution_basis'] === 'fixed'): ?>
                                        <?= $currency ?> <?= number_format($sp['employer_fixed_amount'], 2) ?>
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
