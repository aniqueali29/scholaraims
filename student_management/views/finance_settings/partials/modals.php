<?php
/**
 * Finance Settings - Modal Dialogs Partial
 */
defined('APP_SECURE') or define('APP_SECURE', true);
?>
<!-- EOBI Policy Modal -->
<div class="modal fade" id="eobiPolicyModal" tabindex="-1" aria-labelledby="eobiModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <h5 class="fw-bold text-dark mb-0" id="eobiModalTitle">
                    <i class="fas fa-shield-alt me-2 text-primary"></i>Add New EOBI Policy
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <form id="eobiSlabForm" method="POST">
                    <input type="hidden" name="action" value="save_eobi_slab">
                    <input type="hidden" name="id" id="eobiPolicyId" value="0">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">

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
<div class="modal fade" id="taxSlabModal" tabindex="-1" aria-labelledby="taxSlabModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <h5 class="fw-bold text-dark mb-0" id="taxSlabModalTitle">
                    <i class="fas fa-layer-group me-2 text-primary"></i>Add Income Tax Slab
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <form id="taxSlabForm" method="POST">
                    <input type="hidden" name="action" value="save_income_tax_slab">
                    <input type="hidden" name="id" id="taxSlabId" value="0">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">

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
<div class="modal fade" id="sessiPolicyModal" tabindex="-1" aria-labelledby="sessiModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <h5 class="fw-bold text-dark mb-0" id="sessiModalTitle">
                    <i class="fas fa-shield-alt me-2 text-success"></i>Add New SESSI Policy
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <form id="sessiPolicyForm" method="POST">
                    <input type="hidden" name="action" value="save_sessi_policy">
                    <input type="hidden" name="id" id="sessiPolicyId" value="0">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">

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
