<?php
/**
 * Policy Modal partial for Exam & Sessional Marks module
 */
?>
<div class="modal fade" id="modalExamPolicy" tabindex="-1" aria-labelledby="modalExamPolicyTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold" id="modalExamPolicyTitle">
                    <i class="ti ti-settings me-2"></i> Examination &amp; Sessional Policy
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="formExamPolicy">
                <input type="hidden" name="action" value="save_policy">
                <input type="hidden" name="policy_id" id="policyModalId" value="">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">

                <div class="modal-body p-4">
                    <div class="alert alert-info py-2 px-3 small d-flex align-items-center gap-2 mb-3">
                        <i class="ti ti-info-circle fs-5"></i>
                        <span>Define component weighting ratios, pass thresholds, and grace mark allowances for continuous assessment and board examinations.</span>
                    </div>

                    <!-- Preset Selector -->
                    <div class="mb-3">
                        <label for="policyPresetSelect" class="form-label fw-semibold small">Standard Configuration Preset</label>
                        <select id="policyPresetSelect" class="form-select form-select-sm">
                            <option value="">-- Select a preset or customize below --</option>
                            <option value="sessional_board_20_80">Standard: 20% Sessional + 80% Board Exam (Pass 40%, 5 Grace Marks)</option>
                            <option value="practical_theory_40_60">Technical: 40% Practical + 60% Theory (Pass 40%, 5 Grace Marks)</option>
                            <option value="equal_split_50_50">Equal Split: 50% Internal + 50% External (Pass 40%, 0 Grace Marks)</option>
                        </select>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="policyNameInput" class="form-label fw-semibold small">Policy Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm" id="policyNameInput" name="name" required placeholder="e.g. Standard Board Exam Policy">
                        </div>
                        <div class="col-md-3">
                            <label for="policyBoardLabelInput" class="form-label fw-semibold small">Board Label</label>
                            <input type="text" class="form-control form-control-sm" id="policyBoardLabelInput" name="board_label" placeholder="e.g. Board Exam">
                        </div>
                        <div class="col-md-3">
                            <label for="policyResultLabelInput" class="form-label fw-semibold small">Result Label</label>
                            <input type="text" class="form-control form-control-sm" id="policyResultLabelInput" name="result_label" placeholder="e.g. Final Result">
                        </div>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label for="policyPassPctInput" class="form-label fw-semibold small">Minimum Pass Percentage (%) <span class="text-danger">*</span></label>
                            <input type="number" class="form-control form-control-sm" id="policyPassPctInput" name="pass_percentage" step="0.5" min="1" max="100" required value="40.00">
                        </div>
                        <div class="col-md-4">
                            <label for="policyGraceLimitInput" class="form-label fw-semibold small">Max Grace Marks Allowance (%)</label>
                            <input type="number" class="form-control form-control-sm" id="policyGraceLimitInput" name="grace_marks_limit" step="0.5" min="0" max="20" value="5.00">
                            <div class="form-text fs-7">Automatically awarded if shortfall &le; this limit.</div>
                        </div>
                        <div class="col-md-4 d-flex align-items-center mt-4">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="policyIsDefaultSwitch" name="is_default" value="1" checked>
                                <label class="form-check-label small fw-semibold" for="policyIsDefaultSwitch">Make Default Policy</label>
                            </div>
                        </div>
                    </div>

                    <!-- Component Weights Builder -->
                    <div class="border rounded-3 p-3 bg-light">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h6 class="fw-bold mb-0 text-dark small"><i class="ti ti-percentage me-1"></i> Assessment Components (Must Total 100%)</h6>
                            <span class="badge bg-primary" id="badgeWeightSum">Total: 100%</span>
                        </div>

                        <div id="componentsContainer">
                            <!-- Component 1 -->
                            <div class="row g-2 align-items-center mb-2 component-row" data-index="0">
                                <div class="col-md-4">
                                    <input type="text" class="form-control form-control-sm comp-label" placeholder="Component Label" value="Sessional Marks" required>
                                </div>
                                <div class="col-md-3">
                                    <input type="text" class="form-control form-control-sm comp-key font-monospace" placeholder="Key (e.g. sessional)" value="sessional" required>
                                </div>
                                <div class="col-md-2">
                                    <div class="input-group input-group-sm">
                                        <input type="number" class="form-control comp-max" placeholder="Max" value="100" min="1" step="1">
                                        <span class="input-group-text">Max</span>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="input-group input-group-sm">
                                        <input type="number" class="form-control comp-weight" placeholder="Weight" value="20" min="1" max="100" step="1">
                                        <span class="input-group-text">%</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Component 2 -->
                            <div class="row g-2 align-items-center mb-2 component-row" data-index="1">
                                <div class="col-md-4">
                                    <input type="text" class="form-control form-control-sm comp-label" placeholder="Component Label" value="Board Exam Marks" required>
                                </div>
                                <div class="col-md-3">
                                    <input type="text" class="form-control form-control-sm comp-key font-monospace" placeholder="Key (e.g. board)" value="board" required>
                                </div>
                                <div class="col-md-2">
                                    <div class="input-group input-group-sm">
                                        <input type="number" class="form-control comp-max" placeholder="Max" value="100" min="1" step="1">
                                        <span class="input-group-text">Max</span>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="input-group input-group-sm">
                                        <input type="number" class="form-control comp-weight" placeholder="Weight" value="80" min="1" max="100" step="1">
                                        <span class="input-group-text">%</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="border rounded-3 p-3 mt-3">
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                            <div>
                                <h6 class="fw-bold mb-0 text-dark small"><i class="ti ti-shield-check me-1"></i> Admit-Card Financial Clearance Rules</h6>
                                <div class="form-text">Each rule must find a matching charge and satisfy the selected condition.</div>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="btnAddClearanceRule"><i class="ti ti-plus me-1"></i>Add Rule</button>
                        </div>
                        <div id="clearanceRulesContainer"></div>
                    </div>
                </div>

                <div class="modal-footer bg-light px-4 py-3">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="btnSavePolicySubmit">
                        <i class="ti ti-check me-1"></i> Save Exam Policy
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
