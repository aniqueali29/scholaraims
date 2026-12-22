<?php
/**
 * academic_risk_policy.php
 * ScholarAIMS Shared Component: Academic Risk Policy Settings
 * Reused in Institution Profile (Academic tab) and Performance Analysis Modal.
 * Modal Mode: Two-column split-pane architecture matching Global Attendance Settings.
 * Standalone Mode: Card layout for Institution Profile.
 */

// If $risk_settings is not pre-populated, load effective settings
if (!isset($risk_settings) && isset($conn, $institution_id)) {
    require_once __DIR__ . '/../../../../includes/AcademicRiskService.php';
    $risk_settings = AcademicRiskService::getEffectiveSettings($conn, $institution_id, $session_id ?? null);
}

$isModal = !empty($is_modal);
?>

<?php if ($isModal): ?>
<form id="academicRiskSettingsForm" class="modal-content needs-validation" novalidate>
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">
    <input type="hidden" name="session_id" value="<?php echo htmlspecialchars($risk_settings['session_id'] ?? ''); ?>">

    <button type="button" class="cg-close-btn cg-absolute-close" data-bs-dismiss="modal" aria-label="Close">
        <i class="fas fa-times"></i>
    </button>

    <!-- Left Navigation Sidebar -->
    <div class="cg-sidebar">
        <div class="cg-sidebar-header">
            <div class="cg-modal-title">Settings</div>
        </div>

        <div class="cg-search-box">
            <i class="fas fa-search"></i>
            <input type="text" id="cgRiskPolicySearch" placeholder="Search rules..." autocomplete="off">
        </div>

        <div class="cg-nav-list nav nav-pills" id="cgRiskPolicyTabs" role="tablist">
            <button class="cg-nav-item active" id="cg-tab-risk-avg-btn" data-bs-toggle="pill" data-bs-target="#cg-tab-risk-avg" type="button" role="tab" aria-selected="true">
                <i class="fas fa-chart-line"></i>
                <span>Academic Average</span>
            </button>

            <button class="cg-nav-item" id="cg-tab-risk-failed-btn" data-bs-toggle="pill" data-bs-target="#cg-tab-risk-failed" type="button" role="tab" aria-selected="false">
                <i class="fas fa-times-circle"></i>
                <span>Failed Subjects</span>
            </button>

            <button class="cg-nav-item" id="cg-tab-risk-att-btn" data-bs-toggle="pill" data-bs-target="#cg-tab-risk-att" type="button" role="tab" aria-selected="false">
                <i class="fas fa-user-check"></i>
                <span>Attendance Rate</span>
            </button>

            <button class="cg-nav-item" id="cg-tab-risk-decline-btn" data-bs-toggle="pill" data-bs-target="#cg-tab-risk-decline" type="button" role="tab" aria-selected="false">
                <i class="fas fa-arrow-trend-down"></i>
                <span>Performance Decline</span>
            </button>

            <button class="cg-nav-item" id="cg-tab-risk-missing-btn" data-bs-toggle="pill" data-bs-target="#cg-tab-risk-missing" type="button" role="tab" aria-selected="false">
                <i class="fas fa-calendar-times"></i>
                <span>Missing Assessments</span>
            </button>

            <button class="cg-nav-item" id="cg-tab-risk-strategy-btn" data-bs-toggle="pill" data-bs-target="#cg-tab-risk-strategy" type="button" role="tab" aria-selected="false">
                <i class="fas fa-layer-group"></i>
                <span>Strategy & Impact</span>
            </button>
        </div>
    </div>

    <!-- Right Content Main Pane -->
    <div class="cg-main-pane">
        <div class="cg-body tab-content" id="cgRiskPolicyTabContent">

            <!-- TAB 1: ACADEMIC AVERAGE -->
            <div class="tab-pane fade show active" id="cg-tab-risk-avg" role="tabpanel">
                <div class="cg-pane-title">Minimum Academic Average</div>
                <div class="cg-pane-subtitle">Flag students whose normalized composite academic average falls below the required threshold.</div>

                <div class="cg-setting-row">
                    <div class="cg-setting-info">
                        <div class="cg-setting-label">Minimum Academic Average</div>
                        <div class="cg-setting-desc">Flag students whose normalized composite academic average falls below the required threshold.</div>
                    </div>
                    <div class="cg-setting-control">
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input risk-toggle" type="checkbox" role="switch" id="enable_min_average" name="enable_min_average" value="1" <?php echo !empty($risk_settings['enable_min_average']) ? 'checked' : ''; ?>>
                        </div>
                    </div>
                </div>

                <div class="cg-setting-row risk-sub-options <?php echo empty($risk_settings['enable_min_average']) ? 'risk-disabled' : ''; ?>">
                    <div class="cg-setting-info">
                        <div class="cg-setting-label">Grading Baseline Threshold</div>
                        <div class="cg-setting-desc">ScholarAIMS Grading Baseline (50.0% &mdash; Passing Grade D).</div>
                    </div>
                    <div class="cg-setting-control">
                        <label class="cg-radio-label" for="avg_source_baseline">
                            <input class="form-check-input cursor-pointer" type="radio" name="min_average_source" id="avg_source_baseline" value="baseline" <?php echo ($risk_settings['min_average_source'] ?? 'baseline') === 'baseline' ? 'checked' : ''; ?>>
                            <span class="small fw-semibold text-dark">50.0% Baseline</span>
                        </label>
                    </div>
                </div>

                <div class="cg-setting-row risk-sub-options <?php echo empty($risk_settings['enable_min_average']) ? 'risk-disabled' : ''; ?>">
                    <div class="cg-setting-info">
                        <div class="cg-setting-label">Custom Threshold</div>
                        <div class="cg-setting-desc">Configure a custom passing percentage requirement for this session.</div>
                    </div>
                    <div class="cg-setting-control">
                        <div class="d-inline-flex align-items-center gap-2">
                            <label class="cg-radio-label" for="avg_source_custom">
                                <input class="form-check-input cursor-pointer" type="radio" name="min_average_source" id="avg_source_custom" value="custom" <?php echo ($risk_settings['min_average_source'] ?? 'baseline') === 'custom' ? 'checked' : ''; ?>>
                                <span class="small fw-semibold text-dark d-none d-sm-inline">Custom</span>
                            </label>
                            <div class="cg-input-group cg-w-100">
                                <input type="number" step="0.5" min="1" max="100" class="form-control" name="custom_min_average" id="custom_min_average" value="<?php echo htmlspecialchars($risk_settings['custom_min_average'] ?? '50'); ?>" placeholder="50.0">
                                <span class="cg-input-addon">%</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 2: FAILED SUBJECTS -->
            <div class="tab-pane fade" id="cg-tab-risk-failed" role="tabpanel">
                <div class="cg-pane-title">Failed Subjects Threshold</div>
                <div class="cg-pane-subtitle">Flag students failing in the configured number of distinct assessed subjects (&lt; 50% score).</div>

                <div class="cg-setting-row">
                    <div class="cg-setting-info">
                        <div class="cg-setting-label">Failed Subjects Threshold</div>
                        <div class="cg-setting-desc">Flag students failing in the configured number of distinct assessed subjects (&lt; 50% score).</div>
                    </div>
                    <div class="cg-setting-control">
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input risk-toggle" type="checkbox" role="switch" id="enable_failed_subjects" name="enable_failed_subjects" value="1" <?php echo !empty($risk_settings['enable_failed_subjects']) ? 'checked' : ''; ?>>
                        </div>
                    </div>
                </div>

                <div class="cg-setting-row risk-sub-options <?php echo empty($risk_settings['enable_failed_subjects']) ? 'risk-disabled' : ''; ?>">
                    <div class="cg-setting-info">
                        <div class="cg-setting-label">Failure Limit Threshold</div>
                        <div class="cg-setting-desc">Flag student as At Risk when failing in at least this many subjects.</div>
                    </div>
                    <div class="cg-setting-control">
                        <div class="cg-input-group cg-w-135">
                            <input type="number" min="1" max="20" class="form-control" name="failed_subjects_threshold" id="failed_subjects_threshold" value="<?php echo htmlspecialchars($risk_settings['effective_failed_subjects'] ?? '2'); ?>">
                            <span class="cg-input-addon">Subjects</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 3: ATTENDANCE RATE -->
            <div class="tab-pane fade" id="cg-tab-risk-att" role="tabpanel">
                <div class="cg-pane-title">Minimum Attendance Rate</div>
                <div class="cg-pane-subtitle">Flag students whose finalized attendance rate is lower than the configured requirement.</div>

                <div class="cg-setting-row">
                    <div class="cg-setting-info">
                        <div class="cg-setting-label">Minimum Attendance Rate</div>
                        <div class="cg-setting-desc">Flag students whose finalized attendance rate is lower than the configured requirement.</div>
                    </div>
                    <div class="cg-setting-control">
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input risk-toggle" type="checkbox" role="switch" id="enable_min_attendance" name="enable_min_attendance" value="1" <?php echo !empty($risk_settings['enable_min_attendance']) ? 'checked' : ''; ?>>
                        </div>
                    </div>
                </div>

                <div class="cg-setting-row risk-sub-options <?php echo empty($risk_settings['enable_min_attendance']) ? 'risk-disabled' : ''; ?>">
                    <div class="cg-setting-info">
                        <div class="cg-setting-label">Institutional Attendance Baseline</div>
                        <div class="cg-setting-desc">Institutional Attendance Baseline (70.0%).</div>
                    </div>
                    <div class="cg-setting-control">
                        <label class="cg-radio-label" for="att_source_institutional">
                            <input class="form-check-input cursor-pointer" type="radio" name="min_attendance_source" id="att_source_institutional" value="institutional" <?php echo ($risk_settings['min_attendance_source'] ?? 'institutional') === 'institutional' ? 'checked' : ''; ?>>
                            <span class="small fw-semibold text-dark">70.0% Baseline</span>
                        </label>
                    </div>
                </div>

                <div class="cg-setting-row risk-sub-options <?php echo empty($risk_settings['enable_min_attendance']) ? 'risk-disabled' : ''; ?>">
                    <div class="cg-setting-info">
                        <div class="cg-setting-label">Custom Requirement</div>
                        <div class="cg-setting-desc">Specify a tailored attendance percentage threshold.</div>
                    </div>
                    <div class="cg-setting-control">
                        <div class="d-inline-flex align-items-center gap-2">
                            <label class="cg-radio-label" for="att_source_custom">
                                <input class="form-check-input cursor-pointer" type="radio" name="min_attendance_source" id="att_source_custom" value="custom" <?php echo ($risk_settings['min_attendance_source'] ?? 'institutional') === 'custom' ? 'checked' : ''; ?>>
                                <span class="small fw-semibold text-dark d-none d-sm-inline">Custom</span>
                            </label>
                            <div class="cg-input-group cg-w-100">
                                <input type="number" step="0.5" min="1" max="100" class="form-control" name="custom_min_attendance" id="custom_min_attendance" value="<?php echo htmlspecialchars($risk_settings['custom_min_attendance'] ?? '70'); ?>" placeholder="70.0">
                                <span class="cg-input-addon">%</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 4: PERFORMANCE DECLINE -->
            <div class="tab-pane fade" id="cg-tab-risk-decline" role="tabpanel">
                <div class="cg-pane-title">Term Performance Decline</div>
                <div class="cg-pane-subtitle">Flag students whose academic percentage dropped significantly compared to prior cycles.</div>

                <div class="cg-setting-row">
                    <div class="cg-setting-info">
                        <div class="cg-setting-label">Term Performance Decline</div>
                        <div class="cg-setting-desc">Flag students whose academic percentage dropped significantly compared to prior cycles.</div>
                    </div>
                    <div class="cg-setting-control">
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input risk-toggle" type="checkbox" role="switch" id="enable_decline" name="enable_decline" value="1" <?php echo !empty($risk_settings['enable_decline']) ? 'checked' : ''; ?>>
                        </div>
                    </div>
                </div>

                <div class="cg-setting-row risk-sub-options <?php echo empty($risk_settings['enable_decline']) ? 'risk-disabled' : ''; ?>">
                    <div class="cg-setting-info">
                        <div class="cg-setting-label">Decline Threshold</div>
                        <div class="cg-setting-desc">Trigger risk flag when composite academic score drops by this percentage or more.</div>
                    </div>
                    <div class="cg-setting-control">
                        <div class="cg-input-group cg-w-135">
                            <input type="number" step="0.5" min="1" max="50" class="form-control" name="decline_threshold" id="decline_threshold" value="<?php echo htmlspecialchars($risk_settings['effective_decline'] ?? '10'); ?>">
                            <span class="cg-input-addon">% Drop</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 5: MISSING ASSESSMENTS -->
            <div class="tab-pane fade" id="cg-tab-risk-missing" role="tabpanel">
                <div class="cg-pane-title">Missing Assessments</div>
                <div class="cg-pane-subtitle">Flag students with unsubmitted or unattempted scheduled assessments.</div>

                <div class="cg-setting-row">
                    <div class="cg-setting-info">
                        <div class="cg-setting-label">Missing Assessments</div>
                        <div class="cg-setting-desc">Flag students with unsubmitted or unattempted scheduled assessments.</div>
                    </div>
                    <div class="cg-setting-control">
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input risk-toggle" type="checkbox" role="switch" id="enable_missing_assessments" name="enable_missing_assessments" value="1" <?php echo !empty($risk_settings['enable_missing_assessments']) ? 'checked' : ''; ?>>
                        </div>
                    </div>
                </div>

                <div class="cg-setting-row risk-sub-options <?php echo empty($risk_settings['enable_missing_assessments']) ? 'risk-disabled' : ''; ?>">
                    <div class="cg-setting-info">
                        <div class="cg-setting-label">Missing Assessments Limit</div>
                        <div class="cg-setting-desc">Trigger risk flag after reaching this count of missed or pending assessments.</div>
                    </div>
                    <div class="cg-setting-control">
                        <div class="cg-input-group cg-w-130">
                            <input type="number" min="1" max="50" class="form-control" name="missing_assessments_threshold" id="missing_assessments_threshold" value="<?php echo htmlspecialchars($risk_settings['effective_missing_assessments'] ?? '3'); ?>">
                            <span class="cg-input-addon">Missed</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 6: STRATEGY & IMPACT -->
            <div class="tab-pane fade" id="cg-tab-risk-strategy" role="tabpanel">
                <div class="cg-pane-title">Trigger Strategy & Cohort Impact</div>
                <div class="cg-pane-subtitle">Define rule breach requirements and evaluate live cohort impact before saving.</div>

                <div class="cg-setting-row">
                    <div class="cg-setting-info">
                        <div class="cg-setting-label">Risk Trigger Strategy</div>
                        <div class="cg-setting-desc">Define how many applicable rule breaches are required to classify a student as <strong>At Risk</strong>.</div>
                    </div>
                    <div class="cg-setting-control">
                        <select class="cg-select risk-trigger-select" name="trigger_mode" id="risk_trigger_mode">
                            <option value="any" <?php echo ($risk_settings['trigger_mode'] ?? 'any') === 'any' ? 'selected' : ''; ?>>Any Applicable Rule Breached (Default)</option>
                            <option value="min_2" <?php echo ($risk_settings['trigger_mode'] ?? 'any') === 'min_2' ? 'selected' : ''; ?>>At Least 2 Applicable Rules Breached</option>
                            <option value="all" <?php echo ($risk_settings['trigger_mode'] ?? 'any') === 'all' ? 'selected' : ''; ?>>All Applicable Rules Breached</option>
                        </select>
                    </div>
                </div>

                <div class="cg-setting-row cg-setting-row-vertical">
                    <div class="cg-setting-info">
                        <div class="cg-setting-label">Live Cohort Impact Simulation</div>
                        <div class="cg-setting-desc">Simulate how your configured threshold rules will impact the active student cohort.</div>
                    </div>
                    <div class="alert alert-info border-info-subtle d-flex align-items-center justify-content-between gap-2 px-3 py-2 rounded-3 mb-0 w-100" id="riskImpactPreviewBox">
                        <div class="d-flex align-items-center gap-2 min-w-0">
                            <i class="fas fa-info-circle text-info flex-shrink-0"></i>
                            <span class="small text-dark text-truncate" id="riskImpactPreviewText">Preview student impact before saving.</span>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-info rounded-pill px-3 py-1 text-nowrap flex-shrink-0 btn-preview-impact" id="btnPreviewRiskImpact">
                            <i class="fas fa-sync-alt me-1"></i> Preview
                        </button>
                    </div>
                </div>
            </div>

        </div>

        <!-- Footer Bar -->
        <div class="cg-footer">
            <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3 btn-reset-risk" id="btnResetRiskDefaults">
                <i class="fas fa-undo me-1"></i> Reset to Defaults
            </button>
            <div class="d-flex align-items-center gap-2">
                <button type="button" class="cg-btn-cancel" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="cg-btn-save" id="btnSaveRiskPolicy">
                    <i class="fas fa-check"></i>
                    <span>Save Policy</span>
                </button>
            </div>
        </div>
    </div>
</form>
<?php else: ?>
    <!-- Standalone Settings Card Header -->
    <div class="card border-0 shadow-sm rounded-4 overflow-hidden bg-white mb-4" id="academicRiskPolicyContainer">
        <div class="card-header bg-white border-bottom px-3 px-sm-4 py-3 d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center gap-2 gap-sm-3 min-w-0">
                <div class="risk-modal-icon-badge flex-shrink-0 bg-danger-subtle text-danger rounded-3 d-flex align-items-center justify-content-center">
                    <i class="fas fa-shield-alt"></i>
                </div>
                <div class="min-w-0">
                    <h5 class="fw-bold mb-1 text-dark lh-1 risk-modal-heading">Academic Risk Policy</h5>
                    <p class="text-muted small mb-0 text-truncate text-wrap risk-modal-subheading">Configure threshold rules and trigger criteria for classifying students as <strong>At Risk</strong>.</p>
                </div>
            </div>
        </div>

        <form id="academicRiskSettingsForm" method="post" action="performance_ajax.php" class="needs-validation m-0 d-flex flex-column flex-grow-1">
            <input type="hidden" name="action" value="save_risk_settings">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">
            <input type="hidden" name="session_id" value="<?php echo htmlspecialchars($risk_settings['session_id'] ?? ''); ?>">

            <div class="card-body p-3 p-sm-4 bg-light-subtle">

                <!-- 1. Academic Average Rule -->
                <div class="risk-rule-card card border rounded-3 mb-3 p-3 bg-white shadow-xs">
                    <div class="d-flex justify-content-between align-items-start gap-3 mb-2">
                        <div class="d-flex align-items-center gap-2 min-w-0">
                            <div class="risk-rule-icon bg-primary-subtle text-primary rounded-circle d-flex align-items-center justify-content-center flex-shrink-0">
                                <i class="fas fa-chart-line small"></i>
                            </div>
                            <div>
                                <label class="form-check-label fw-bold text-dark mb-0 cursor-pointer" for="enable_min_average_card">
                                    1. Minimum Academic Average
                                </label>
                                <div class="text-muted small">Flag students whose normalized composite academic average falls below the required threshold.</div>
                            </div>
                        </div>
                        <div class="form-check form-switch m-0 flex-shrink-0 pt-1">
                            <input class="form-check-input risk-toggle" type="checkbox" role="switch" id="enable_min_average_card" name="enable_min_average" value="1" <?php echo !empty($risk_settings['enable_min_average']) ? 'checked' : ''; ?>>
                        </div>
                    </div>

                    <div class="risk-sub-options ps-3 ms-2 border-start border-3 border-primary mt-3 <?php echo empty($risk_settings['enable_min_average']) ? 'risk-disabled' : ''; ?>">
                        <div class="mb-2">
                            <label class="cg-radio-label" for="avg_source_baseline_card">
                                <input class="form-check-input cursor-pointer" type="radio" name="min_average_source" id="avg_source_baseline_card" value="baseline" <?php echo ($risk_settings['min_average_source'] ?? 'baseline') === 'baseline' ? 'checked' : ''; ?>>
                                <span class="text-dark small fw-semibold">ScholarAIMS Grading Baseline (50.0% &mdash; Passing Grade D)</span>
                            </label>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <label class="cg-radio-label" for="avg_source_custom_card">
                                <input class="form-check-input cursor-pointer" type="radio" name="min_average_source" id="avg_source_custom_card" value="custom" <?php echo ($risk_settings['min_average_source'] ?? 'baseline') === 'custom' ? 'checked' : ''; ?>>
                                <span class="text-dark small fw-semibold">Custom Threshold:</span>
                            </label>
                            <div class="cg-input-group cg-w-100">
                                <input type="number" step="0.5" min="1" max="100" class="form-control" name="custom_min_average" id="custom_min_average_card" value="<?php echo htmlspecialchars($risk_settings['custom_min_average'] ?? '50'); ?>" placeholder="50.0">
                                <span class="cg-input-addon">%</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 2. Failed Subjects Rule -->
                <div class="risk-rule-card card border rounded-3 mb-3 p-3 bg-white shadow-xs">
                    <div class="d-flex justify-content-between align-items-start gap-3 mb-2">
                        <div class="d-flex align-items-center gap-2 min-w-0">
                            <div class="risk-rule-icon bg-danger-subtle text-danger rounded-circle d-flex align-items-center justify-content-center flex-shrink-0">
                                <i class="fas fa-times-circle small"></i>
                            </div>
                            <div>
                                <label class="form-check-label fw-bold text-dark mb-0 cursor-pointer" for="enable_failed_subjects_card">
                                    2. Failed Subjects Threshold
                                </label>
                                <div class="text-muted small">Flag students failing in the configured number of distinct assessed subjects (&lt; 50% score).</div>
                            </div>
                        </div>
                        <div class="form-check form-switch m-0 flex-shrink-0 pt-1">
                            <input class="form-check-input risk-toggle" type="checkbox" role="switch" id="enable_failed_subjects_card" name="enable_failed_subjects" value="1" <?php echo !empty($risk_settings['enable_failed_subjects']) ? 'checked' : ''; ?>>
                        </div>
                    </div>

                    <div class="risk-sub-options ps-3 ms-2 border-start border-3 border-danger mt-3 <?php echo empty($risk_settings['enable_failed_subjects']) ? 'risk-disabled' : ''; ?>">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="text-dark small fw-semibold">Flag after:</span>
                            <div class="cg-input-group cg-w-135">
                                <input type="number" min="1" max="20" class="form-control" name="failed_subjects_threshold" id="failed_subjects_threshold_card" value="<?php echo htmlspecialchars($risk_settings['effective_failed_subjects'] ?? '2'); ?>">
                                <span class="cg-input-addon">Subjects</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 3. Minimum Attendance Rate -->
                <div class="risk-rule-card card border rounded-3 mb-3 p-3 bg-white shadow-xs">
                    <div class="d-flex justify-content-between align-items-start gap-3 mb-2">
                        <div class="d-flex align-items-center gap-2 min-w-0">
                            <div class="risk-rule-icon bg-success-subtle text-success rounded-circle d-flex align-items-center justify-content-center flex-shrink-0">
                                <i class="fas fa-user-check small"></i>
                            </div>
                            <div>
                                <label class="form-check-label fw-bold text-dark mb-0 cursor-pointer" for="enable_min_attendance_card">
                                    3. Minimum Attendance Rate
                                </label>
                                <div class="text-muted small">Flag students whose finalized attendance rate is lower than the configured requirement.</div>
                            </div>
                        </div>
                        <div class="form-check form-switch m-0 flex-shrink-0 pt-1">
                            <input class="form-check-input risk-toggle" type="checkbox" role="switch" id="enable_min_attendance_card" name="enable_min_attendance" value="1" <?php echo !empty($risk_settings['enable_min_attendance']) ? 'checked' : ''; ?>>
                        </div>
                    </div>

                    <div class="risk-sub-options ps-3 ms-2 border-start border-3 border-success mt-3 <?php echo empty($risk_settings['enable_min_attendance']) ? 'risk-disabled' : ''; ?>">
                        <div class="mb-2">
                            <label class="cg-radio-label" for="att_source_institutional_card">
                                <input class="form-check-input cursor-pointer" type="radio" name="min_attendance_source" id="att_source_institutional_card" value="institutional" <?php echo ($risk_settings['min_attendance_source'] ?? 'institutional') === 'institutional' ? 'checked' : ''; ?>>
                                <span class="text-dark small fw-semibold">Institutional Attendance Baseline (70.0%)</span>
                            </label>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <label class="cg-radio-label" for="att_source_custom_card">
                                <input class="form-check-input cursor-pointer" type="radio" name="min_attendance_source" id="att_source_custom_card" value="custom" <?php echo ($risk_settings['min_attendance_source'] ?? 'institutional') === 'custom' ? 'checked' : ''; ?>>
                                <span class="text-dark small fw-semibold">Custom Requirement:</span>
                            </label>
                            <div class="cg-input-group cg-w-100">
                                <input type="number" step="0.5" min="1" max="100" class="form-control" name="custom_min_attendance" id="custom_min_attendance_card" value="<?php echo htmlspecialchars($risk_settings['custom_min_attendance'] ?? '70'); ?>" placeholder="70.0">
                                <span class="cg-input-addon">%</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 4. Performance Decline Rule -->
                <div class="risk-rule-card card border rounded-3 mb-3 p-3 bg-white shadow-xs">
                    <div class="d-flex justify-content-between align-items-start gap-3 mb-2">
                        <div class="d-flex align-items-center gap-2 min-w-0">
                            <div class="risk-rule-icon bg-warning-subtle text-warning rounded-circle d-flex align-items-center justify-content-center flex-shrink-0">
                                <i class="fas fa-arrow-trend-down small"></i>
                            </div>
                            <div>
                                <label class="form-check-label fw-bold text-dark mb-0 cursor-pointer" for="enable_decline_card">
                                    4. Term Performance Decline
                                </label>
                                <div class="text-muted small">Flag students whose academic percentage dropped significantly compared to prior cycles.</div>
                            </div>
                        </div>
                        <div class="form-check form-switch m-0 flex-shrink-0 pt-1">
                            <input class="form-check-input risk-toggle" type="checkbox" role="switch" id="enable_decline_card" name="enable_decline" value="1" <?php echo !empty($risk_settings['enable_decline']) ? 'checked' : ''; ?>>
                        </div>
                    </div>

                    <div class="risk-sub-options ps-3 ms-2 border-start border-3 border-warning mt-3 <?php echo empty($risk_settings['enable_decline']) ? 'risk-disabled' : ''; ?>">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="text-dark small fw-semibold">Decline threshold:</span>
                            <div class="cg-input-group cg-w-135">
                                <input type="number" step="0.5" min="1" max="50" class="form-control" name="decline_threshold" id="decline_threshold_card" value="<?php echo htmlspecialchars($risk_settings['effective_decline'] ?? '10'); ?>">
                                <span class="cg-input-addon">% Drop</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 5. Missing Assessments Rule -->
                <div class="risk-rule-card card border rounded-3 mb-3 p-3 bg-white shadow-xs">
                    <div class="d-flex justify-content-between align-items-start gap-3 mb-2">
                        <div class="d-flex align-items-center gap-2 min-w-0">
                            <div class="risk-rule-icon bg-secondary-subtle text-secondary rounded-circle d-flex align-items-center justify-content-center flex-shrink-0">
                                <i class="fas fa-calendar-times small"></i>
                            </div>
                            <div>
                                <label class="form-check-label fw-bold text-dark mb-0 cursor-pointer" for="enable_missing_assessments_card">
                                    5. Missing Assessments
                                </label>
                                <div class="text-muted small">Flag students with unsubmitted or unattempted scheduled assessments.</div>
                            </div>
                        </div>
                        <div class="form-check form-switch m-0 flex-shrink-0 pt-1">
                            <input class="form-check-input risk-toggle" type="checkbox" role="switch" id="enable_missing_assessments_card" name="enable_missing_assessments" value="1" <?php echo !empty($risk_settings['enable_missing_assessments']) ? 'checked' : ''; ?>>
                        </div>
                    </div>

                    <div class="risk-sub-options ps-3 ms-2 border-start border-3 border-secondary mt-3 <?php echo empty($risk_settings['enable_missing_assessments']) ? 'risk-disabled' : ''; ?>">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="text-dark small fw-semibold">Flag after:</span>
                            <div class="cg-input-group cg-w-130">
                                <input type="number" min="1" max="50" class="form-control" name="missing_assessments_threshold" id="missing_assessments_threshold_card" value="<?php echo htmlspecialchars($risk_settings['effective_missing_assessments'] ?? '3'); ?>">
                                <span class="cg-input-addon">Missed</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 6. Trigger Strategy -->
                <div class="risk-rule-card card border rounded-3 mb-3 p-3 bg-white shadow-xs">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="risk-rule-icon bg-info-subtle text-info rounded-circle d-flex align-items-center justify-content-center flex-shrink-0">
                            <i class="fas fa-layer-group small"></i>
                        </div>
                        <div>
                            <label class="form-label fw-bold text-dark mb-0">6. Risk Trigger Strategy</label>
                            <div class="text-muted small">Define how many applicable rule breaches are required to classify a student as <strong>At Risk</strong>.</div>
                        </div>
                    </div>
                    <div class="mt-2">
                        <select class="form-select form-select-sm w-100 risk-trigger-select" name="trigger_mode" id="risk_trigger_mode_card">
                            <option value="any" <?php echo ($risk_settings['trigger_mode'] ?? 'any') === 'any' ? 'selected' : ''; ?>>Any Applicable Rule Breached (Default)</option>
                            <option value="min_2" <?php echo ($risk_settings['trigger_mode'] ?? 'any') === 'min_2' ? 'selected' : ''; ?>>At Least 2 Applicable Rules Breached</option>
                            <option value="all" <?php echo ($risk_settings['trigger_mode'] ?? 'any') === 'all' ? 'selected' : ''; ?>>All Applicable Rules Breached</option>
                        </select>
                    </div>
                </div>

                <!-- Live Impact Preview Bar -->
                <div class="alert alert-info border-info-subtle d-flex align-items-center justify-content-between gap-2 px-3 py-2 rounded-3 mb-0" id="riskImpactPreviewBoxCard">
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <i class="fas fa-info-circle text-info flex-shrink-0"></i>
                        <span class="small text-dark text-truncate" id="riskImpactPreviewTextCard">Preview student impact before saving.</span>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-info rounded-pill px-3 py-1 text-nowrap flex-shrink-0 btn-preview-impact" id="btnPreviewRiskImpact">
                        <i class="fas fa-sync-alt me-1"></i> Preview
                    </button>
                </div>
            </div>

            <!-- Action Buttons Footer -->
            <div class="card-footer bg-white px-3 px-sm-4 py-3 border-top d-flex flex-column flex-sm-row justify-content-sm-between gap-3 gap-sm-0">
                <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3 w-100 w-sm-auto btn-reset-risk" id="btnResetRiskDefaults">
                    <i class="fas fa-undo me-1"></i> Reset to Defaults
                </button>
                <div class="d-flex gap-2 w-100 w-sm-auto justify-content-center justify-content-sm-end">
                    <button type="submit" class="btn btn-primary btn-sm rounded-pill px-4 shadow-sm flex-fill flex-sm-grow-0" id="btnSaveRiskPolicy">
                        <i class="fas fa-check me-1"></i> Save Policy
                    </button>
                </div>
            </div>
        </form>
    </div>
<?php endif; ?>
