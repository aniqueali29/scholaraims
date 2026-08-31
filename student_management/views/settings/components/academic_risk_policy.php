<?php
/**
 * academic_risk_policy.php
 * ScholarAIMS Shared Component: Academic Risk Policy Settings
 * Reused in Institution Profile (Academic tab) and Performance Analysis Modal.
 */

// If $risk_settings is not pre-populated, load effective settings
if (!isset($risk_settings) && isset($conn, $institution_id)) {
    require_once __DIR__ . '/../../../../includes/AcademicRiskService.php';
    $risk_settings = AcademicRiskService::getEffectiveSettings($conn, $institution_id, $session_id ?? null);
}

$isModal = !empty($is_modal);
?>

<?php if ($isModal): ?>
    <!-- Modal Header -->
    <div class="modal-header border-bottom bg-white px-3 px-sm-4 py-3 align-items-center">
        <div class="d-flex align-items-center gap-2 gap-sm-3 min-w-0">
            <div class="risk-modal-icon-badge flex-shrink-0 bg-danger-subtle text-danger rounded-3 d-flex align-items-center justify-content-center" style="width: 42px; height: 42px; font-size: 1.25rem;">
                <i class="fas fa-shield-alt"></i>
            </div>
            <div class="min-w-0">
                <h5 class="modal-title fw-bold text-dark mb-1 lh-1" id="academicRiskModalLabel" style="font-size: clamp(1rem, 4vw, 1.25rem);">Academic Risk Policy</h5>
                <p class="text-muted small mb-0 text-truncate text-wrap" style="max-width: 100%; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; text-overflow: ellipsis; white-space: normal;">Configure threshold rules and trigger criteria for classifying students as <strong>At Risk</strong>.</p>
            </div>
        </div>
        <button type="button" class="btn-close ms-2 ms-sm-auto flex-shrink-0" data-bs-dismiss="modal" aria-label="Close"></button>
    </div>
<?php else: ?>
    <!-- Standalone Settings Card Header -->
    <div class="card border-0 shadow-sm rounded-4 overflow-hidden bg-white mb-4" id="academicRiskPolicyContainer">
        <div class="card-header bg-white border-bottom px-3 px-sm-4 py-3 d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center gap-2 gap-sm-3 min-w-0">
                <div class="risk-modal-icon-badge flex-shrink-0 bg-danger-subtle text-danger rounded-3 d-flex align-items-center justify-content-center" style="width: 42px; height: 42px; font-size: 1.25rem;">
                    <i class="fas fa-shield-alt"></i>
                </div>
                <div class="min-w-0">
                    <h5 class="fw-bold mb-1 text-dark lh-1" style="font-size: clamp(1rem, 4vw, 1.25rem);">Academic Risk Policy</h5>
                    <p class="text-muted small mb-0 text-truncate text-wrap" style="max-width: 100%; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; text-overflow: ellipsis; white-space: normal;">Configure threshold rules and trigger criteria for classifying students as <strong>At Risk</strong>.</p>
                </div>
            </div>
        </div>
<?php endif; ?>

<form id="academicRiskSettingsForm" class="needs-validation m-0 d-flex flex-column flex-grow-1" novalidate>
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">
    <input type="hidden" name="session_id" value="<?php echo htmlspecialchars($risk_settings['session_id'] ?? ''); ?>">

    <div class="<?php echo $isModal ? 'modal-body p-3 p-sm-4 bg-light-subtle overflow-y-auto' : 'card-body p-3 p-sm-4 bg-light-subtle'; ?>" style="<?php echo $isModal ? 'max-height: calc(85vh - 140px); overflow-x: hidden;' : ''; ?>">

        <!-- 1. Academic Average Rule -->
        <div class="risk-rule-card card border rounded-3 mb-3 p-3 bg-white shadow-xs">
            <div class="d-flex justify-content-between align-items-start gap-3 mb-2">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <div class="risk-rule-icon bg-primary-subtle text-primary rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 32px; height: 32px;">
                        <i class="fas fa-chart-line small"></i>
                    </div>
                    <div>
                        <label class="form-check-label fw-bold text-dark mb-0 cursor-pointer" for="enable_min_average">
                            1. Minimum Academic Average
                        </label>
                        <div class="text-muted small">Flag students whose normalized composite academic average falls below the required threshold.</div>
                    </div>
                </div>
                <div class="form-check form-switch m-0 flex-shrink-0 pt-1">
                    <input class="form-check-input risk-toggle" type="checkbox" role="switch" id="enable_min_average" name="enable_min_average" value="1" <?php echo !empty($risk_settings['enable_min_average']) ? 'checked' : ''; ?>>
                </div>
            </div>

            <div class="risk-sub-options ps-3 ms-2 border-start border-3 border-primary mt-3 <?php echo empty($risk_settings['enable_min_average']) ? 'risk-disabled' : ''; ?>">
                <div class="form-check mb-2">
                    <input class="form-check-input" type="radio" name="min_average_source" id="avg_source_baseline" value="baseline" <?php echo ($risk_settings['min_average_source'] ?? 'baseline') === 'baseline' ? 'checked' : ''; ?>>
                    <label class="form-check-label text-dark small fw-semibold cursor-pointer" for="avg_source_baseline">
                        ScholarAIMS Grading Baseline (50.0% &mdash; Passing Grade D)
                    </label>
                </div>
                <div class="form-check d-flex flex-wrap align-items-center gap-2">
                    <input class="form-check-input m-0" type="radio" name="min_average_source" id="avg_source_custom" value="custom" <?php echo ($risk_settings['min_average_source'] ?? 'baseline') === 'custom' ? 'checked' : ''; ?>>
                    <label class="form-check-label text-dark small fw-semibold me-1 mb-0 cursor-pointer" for="avg_source_custom">
                        Custom Threshold:
                    </label>
                    <div class="input-group input-group-sm" style="width: 140px;">
                        <input type="number" step="0.5" min="1" max="100" class="form-control" name="custom_min_average" id="custom_min_average" value="<?php echo htmlspecialchars($risk_settings['custom_min_average'] ?? '50'); ?>" placeholder="50.0">
                        <span class="input-group-text bg-light fw-bold">%</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. Failed Subjects Rule -->
        <div class="risk-rule-card card border rounded-3 mb-3 p-3 bg-white shadow-xs">
            <div class="d-flex justify-content-between align-items-start gap-3 mb-2">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <div class="risk-rule-icon bg-danger-subtle text-danger rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 32px; height: 32px;">
                        <i class="fas fa-times-circle small"></i>
                    </div>
                    <div>
                        <label class="form-check-label fw-bold text-dark mb-0 cursor-pointer" for="enable_failed_subjects">
                            2. Failed Subjects Threshold
                        </label>
                        <div class="text-muted small">Flag students failing in the configured number of distinct assessed subjects (&lt; 50% score).</div>
                    </div>
                </div>
                <div class="form-check form-switch m-0 flex-shrink-0 pt-1">
                    <input class="form-check-input risk-toggle" type="checkbox" role="switch" id="enable_failed_subjects" name="enable_failed_subjects" value="1" <?php echo !empty($risk_settings['enable_failed_subjects']) ? 'checked' : ''; ?>>
                </div>
            </div>

            <div class="risk-sub-options ps-3 ms-2 border-start border-3 border-danger mt-3 <?php echo empty($risk_settings['enable_failed_subjects']) ? 'risk-disabled' : ''; ?>">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="text-dark small fw-semibold">Flag after:</span>
                    <div class="input-group input-group-sm" style="width: 150px;">
                        <input type="number" min="1" max="20" class="form-control" name="failed_subjects_threshold" id="failed_subjects_threshold" value="<?php echo htmlspecialchars($risk_settings['effective_failed_subjects'] ?? '2'); ?>">
                        <span class="input-group-text bg-light">Subjects</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. Minimum Attendance Rate -->
        <div class="risk-rule-card card border rounded-3 mb-3 p-3 bg-white shadow-xs">
            <div class="d-flex justify-content-between align-items-start gap-3 mb-2">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <div class="risk-rule-icon bg-success-subtle text-success rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 32px; height: 32px;">
                        <i class="fas fa-user-check small"></i>
                    </div>
                    <div>
                        <label class="form-check-label fw-bold text-dark mb-0 cursor-pointer" for="enable_min_attendance">
                            3. Minimum Attendance Rate
                        </label>
                        <div class="text-muted small">Flag students whose finalized attendance rate is lower than the configured requirement.</div>
                    </div>
                </div>
                <div class="form-check form-switch m-0 flex-shrink-0 pt-1">
                    <input class="form-check-input risk-toggle" type="checkbox" role="switch" id="enable_min_attendance" name="enable_min_attendance" value="1" <?php echo !empty($risk_settings['enable_min_attendance']) ? 'checked' : ''; ?>>
                </div>
            </div>

            <div class="risk-sub-options ps-3 ms-2 border-start border-3 border-success mt-3 <?php echo empty($risk_settings['enable_min_attendance']) ? 'risk-disabled' : ''; ?>">
                <div class="form-check mb-2">
                    <input class="form-check-input" type="radio" name="min_attendance_source" id="att_source_institutional" value="institutional" <?php echo ($risk_settings['min_attendance_source'] ?? 'institutional') === 'institutional' ? 'checked' : ''; ?>>
                    <label class="form-check-label text-dark small fw-semibold cursor-pointer" for="att_source_institutional">
                        Institutional Attendance Baseline (70.0%)
                    </label>
                </div>
                <div class="form-check d-flex flex-wrap align-items-center gap-2">
                    <input class="form-check-input m-0" type="radio" name="min_attendance_source" id="att_source_custom" value="custom" <?php echo ($risk_settings['min_attendance_source'] ?? 'institutional') === 'custom' ? 'checked' : ''; ?>>
                    <label class="form-check-label text-dark small fw-semibold me-1 mb-0 cursor-pointer" for="att_source_custom">
                        Custom Requirement:
                    </label>
                    <div class="input-group input-group-sm" style="width: 140px;">
                        <input type="number" step="0.5" min="1" max="100" class="form-control" name="custom_min_attendance" id="custom_min_attendance" value="<?php echo htmlspecialchars($risk_settings['custom_min_attendance'] ?? '70'); ?>" placeholder="70.0">
                        <span class="input-group-text bg-light fw-bold">%</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. Performance Decline Rule (Advanced) -->
        <div class="risk-rule-card card border rounded-3 mb-3 p-3 bg-white shadow-xs">
            <div class="d-flex justify-content-between align-items-start gap-3 mb-2">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <div class="risk-rule-icon bg-warning-subtle text-warning rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 32px; height: 32px;">
                        <i class="fas fa-arrow-trend-down small"></i>
                    </div>
                    <div>
                        <label class="form-check-label fw-bold text-dark mb-0 cursor-pointer" for="enable_decline">
                            4. Term Performance Decline
                        </label>
                        <div class="text-muted small">Flag students whose academic percentage dropped significantly compared to prior cycles.</div>
                    </div>
                </div>
                <div class="form-check form-switch m-0 flex-shrink-0 pt-1">
                    <input class="form-check-input risk-toggle" type="checkbox" role="switch" id="enable_decline" name="enable_decline" value="1" <?php echo !empty($risk_settings['enable_decline']) ? 'checked' : ''; ?>>
                </div>
            </div>

            <div class="risk-sub-options ps-3 ms-2 border-start border-3 border-warning mt-3 <?php echo empty($risk_settings['enable_decline']) ? 'risk-disabled' : ''; ?>">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="text-dark small fw-semibold">Decline threshold:</span>
                    <div class="input-group input-group-sm" style="width: 150px;">
                        <input type="number" step="0.5" min="1" max="50" class="form-control" name="decline_threshold" id="decline_threshold" value="<?php echo htmlspecialchars($risk_settings['effective_decline'] ?? '10'); ?>">
                        <span class="input-group-text bg-light">% Drop</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 5. Missing Assessments Rule (Advanced) -->
        <div class="risk-rule-card card border rounded-3 mb-3 p-3 bg-white shadow-xs">
            <div class="d-flex justify-content-between align-items-start gap-3 mb-2">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <div class="risk-rule-icon bg-secondary-subtle text-secondary rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 32px; height: 32px;">
                        <i class="fas fa-calendar-times small"></i>
                    </div>
                    <div>
                        <label class="form-check-label fw-bold text-dark mb-0 cursor-pointer" for="enable_missing_assessments">
                            5. Missing Assessments
                        </label>
                        <div class="text-muted small">Flag students with unsubmitted or unattempted scheduled assessments.</div>
                    </div>
                </div>
                <div class="form-check form-switch m-0 flex-shrink-0 pt-1">
                    <input class="form-check-input risk-toggle" type="checkbox" role="switch" id="enable_missing_assessments" name="enable_missing_assessments" value="1" <?php echo !empty($risk_settings['enable_missing_assessments']) ? 'checked' : ''; ?>>
                </div>
            </div>

            <div class="risk-sub-options ps-3 ms-2 border-start border-3 border-secondary mt-3 <?php echo empty($risk_settings['enable_missing_assessments']) ? 'risk-disabled' : ''; ?>">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="text-dark small fw-semibold">Flag after:</span>
                    <div class="input-group input-group-sm" style="width: 150px;">
                        <input type="number" min="1" max="50" class="form-control" name="missing_assessments_threshold" id="missing_assessments_threshold" value="<?php echo htmlspecialchars($risk_settings['effective_missing_assessments'] ?? '3'); ?>">
                        <span class="input-group-text bg-light">Missed</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 6. Trigger Strategy -->
        <div class="risk-rule-card card border rounded-3 mb-3 p-3 bg-white shadow-xs">
            <div class="d-flex align-items-center gap-2 mb-2">
                <div class="risk-rule-icon bg-info-subtle text-info rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 32px; height: 32px;">
                    <i class="fas fa-layer-group small"></i>
                </div>
                <div>
                    <label class="form-label fw-bold text-dark mb-0">6. Risk Trigger Strategy</label>
                    <div class="text-muted small">Define how many applicable rule breaches are required to classify a student as <strong>At Risk</strong>.</div>
                </div>
            </div>
            <div class="mt-2">
                <select class="form-select form-select-sm w-100" name="trigger_mode" id="risk_trigger_mode" style="max-width: 340px; text-overflow: ellipsis;">
                    <option value="any" <?php echo ($risk_settings['trigger_mode'] ?? 'any') === 'any' ? 'selected' : ''; ?>>Any Applicable Rule Breached (Default)</option>
                    <option value="min_2" <?php echo ($risk_settings['trigger_mode'] ?? 'any') === 'min_2' ? 'selected' : ''; ?>>At Least 2 Applicable Rules Breached</option>
                    <option value="all" <?php echo ($risk_settings['trigger_mode'] ?? 'any') === 'all' ? 'selected' : ''; ?>>All Applicable Rules Breached</option>
                </select>
            </div>
        </div>

        <!-- Live Impact Preview Bar -->
        <div class="alert alert-info border-info-subtle d-flex align-items-center justify-content-between gap-2 px-3 py-2 rounded-3 mb-0" id="riskImpactPreviewBox">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <i class="fas fa-info-circle text-info flex-shrink-0"></i>
                <span class="small text-dark text-truncate" id="riskImpactPreviewText">Preview student impact before saving.</span>
            </div>
            <button type="button" class="btn btn-sm btn-outline-info rounded-pill px-3 py-1 text-nowrap flex-shrink-0" id="btnPreviewRiskImpact" style="font-size: 0.78rem;">
                <i class="fas fa-sync-alt me-1"></i> Preview
            </button>
        </div>

    </div>

    <!-- Action Buttons Footer -->
    <div class="<?php echo $isModal ? 'modal-footer bg-white px-3 px-sm-4 py-3 border-top d-flex flex-column flex-sm-row justify-content-sm-between m-0 gap-3 gap-sm-0' : 'card-footer bg-white px-3 px-sm-4 py-3 border-top d-flex flex-column flex-sm-row justify-content-sm-between gap-3 gap-sm-0'; ?>">
        <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3 w-100 w-sm-auto" id="btnResetRiskDefaults" style="max-width: 200px;">
            <i class="fas fa-undo me-1"></i> Reset to Defaults
        </button>
        <div class="d-flex gap-2 w-100 w-sm-auto justify-content-center justify-content-sm-end">
            <?php if ($isModal): ?>
                <button type="button" class="btn btn-light btn-sm rounded-pill px-3 flex-fill flex-sm-grow-0" data-bs-dismiss="modal">Cancel</button>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary btn-sm rounded-pill px-4 shadow-sm flex-fill flex-sm-grow-0" id="btnSaveRiskPolicy">
                <i class="fas fa-check me-1"></i> Save Policy
            </button>
        </div>
    </div>
</form>

<?php if (!$isModal): ?>
    </div>
<?php endif; ?>
