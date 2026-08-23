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
?>

<div class="academic-risk-policy-card border rounded-3 p-4 bg-white shadow-sm" id="academicRiskPolicyContainer">
    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
        <div>
            <h5 class="fw-bold mb-1 text-dark" id="academicRiskModalLabel">
                <i class="fas fa-shield-alt text-danger me-2"></i>Academic Risk Policy
            </h5>
            <p class="text-muted small mb-0">
                Configure threshold rules and trigger criteria for classifying students as <strong>At Risk</strong>.
            </p>
        </div>
        <span class="badge bg-light text-secondary border px-3 py-2 rounded-pill">
            <i class="fas fa-sliders-h me-1"></i> Policy Engine v4.3
        </span>
    </div>

    <form id="academicRiskSettingsForm" class="needs-validation" novalidate>
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">
        <input type="hidden" name="session_id" value="<?php echo htmlspecialchars($risk_settings['session_id'] ?? ''); ?>">

        <!-- 1. Academic Average Rule -->
        <div class="card bg-light border-0 rounded-3 mb-3 p-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <label class="form-check-label fw-bold text-dark mb-0 cursor-pointer" for="enable_min_average">
                    <i class="fas fa-chart-line text-primary me-2"></i>1. Minimum Academic Average
                </label>
                <div class="form-check form-switch m-0">
                    <input class="form-check-input risk-toggle" type="checkbox" role="switch" id="enable_min_average" name="enable_min_average" value="1" <?php echo !empty($risk_settings['enable_min_average']) ? 'checked' : ''; ?>>
                </div>
            </div>
            <p class="text-muted small mb-2">Flag students whose normalized composite academic average falls below the required threshold.</p>
            
            <div class="risk-sub-options ps-3 border-start border-2 border-primary mt-2 <?php echo empty($risk_settings['enable_min_average']) ? 'opacity-50 pointer-events-none' : ''; ?>">
                <div class="form-check mb-2">
                    <input class="form-check-input" type="radio" name="min_average_source" id="avg_source_baseline" value="baseline" <?php echo ($risk_settings['min_average_source'] ?? 'baseline') === 'baseline' ? 'checked' : ''; ?>>
                    <label class="form-check-label text-dark small fw-semibold" for="avg_source_baseline">
                        ScholarAIMS Grading Baseline (50.0% &mdash; Passing Grade D)
                    </label>
                </div>
                <div class="form-check d-flex align-items-center gap-2">
                    <input class="form-check-input m-0" type="radio" name="min_average_source" id="avg_source_custom" value="custom" <?php echo ($risk_settings['min_average_source'] ?? 'baseline') === 'custom' ? 'checked' : ''; ?>>
                    <label class="form-check-label text-dark small fw-semibold me-2 mb-0" for="avg_source_custom">
                        Custom Threshold:
                    </label>
                    <div class="input-group input-group-sm" style="max-width: 130px;">
                        <input type="number" step="0.5" min="1" max="100" class="form-control" name="custom_min_average" id="custom_min_average" value="<?php echo htmlspecialchars($risk_settings['custom_min_average'] ?? '50'); ?>" placeholder="50.0">
                        <span class="input-group-text">%</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. Failed Subjects Rule -->
        <div class="card bg-light border-0 rounded-3 mb-3 p-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <label class="form-check-label fw-bold text-dark mb-0 cursor-pointer" for="enable_failed_subjects">
                    <i class="fas fa-times-circle text-danger me-2"></i>2. Failed Subjects Threshold
                </label>
                <div class="form-check form-switch m-0">
                    <input class="form-check-input risk-toggle" type="checkbox" role="switch" id="enable_failed_subjects" name="enable_failed_subjects" value="1" <?php echo !empty($risk_settings['enable_failed_subjects']) ? 'checked' : ''; ?>>
                </div>
            </div>
            <p class="text-muted small mb-2">Flag students failing in the configured number of distinct assessed subjects (&lt; 50% subject score).</p>
            
            <div class="risk-sub-options ps-3 border-start border-2 border-danger mt-2 <?php echo empty($risk_settings['enable_failed_subjects']) ? 'opacity-50 pointer-events-none' : ''; ?>">
                <div class="d-flex align-items-center gap-2">
                    <span class="text-dark small fw-semibold">Flag after:</span>
                    <div class="input-group input-group-sm" style="max-width: 140px;">
                        <input type="number" min="1" max="20" class="form-control" name="failed_subjects_threshold" id="failed_subjects_threshold" value="<?php echo htmlspecialchars($risk_settings['effective_failed_subjects'] ?? '2'); ?>">
                        <span class="input-group-text">Subjects</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. Minimum Attendance Rate -->
        <div class="card bg-light border-0 rounded-3 mb-3 p-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <label class="form-check-label fw-bold text-dark mb-0 cursor-pointer" for="enable_min_attendance">
                    <i class="fas fa-user-check text-success me-2"></i>3. Minimum Attendance Rate
                </label>
                <div class="form-check form-switch m-0">
                    <input class="form-check-input risk-toggle" type="checkbox" role="switch" id="enable_min_attendance" name="enable_min_attendance" value="1" <?php echo !empty($risk_settings['enable_min_attendance']) ? 'checked' : ''; ?>>
                </div>
            </div>
            <p class="text-muted small mb-2">Flag students whose finalized attendance rate is lower than the configured requirement.</p>
            
            <div class="risk-sub-options ps-3 border-start border-2 border-success mt-2 <?php echo empty($risk_settings['enable_min_attendance']) ? 'opacity-50 pointer-events-none' : ''; ?>">
                <div class="form-check mb-2">
                    <input class="form-check-input" type="radio" name="min_attendance_source" id="att_source_institutional" value="institutional" <?php echo ($risk_settings['min_attendance_source'] ?? 'institutional') === 'institutional' ? 'checked' : ''; ?>>
                    <label class="form-check-label text-dark small fw-semibold" for="att_source_institutional">
                        Institutional Attendance Baseline (70.0%)
                    </label>
                </div>
                <div class="form-check d-flex align-items-center gap-2">
                    <input class="form-check-input m-0" type="radio" name="min_attendance_source" id="att_source_custom" value="custom" <?php echo ($risk_settings['min_attendance_source'] ?? 'institutional') === 'custom' ? 'checked' : ''; ?>>
                    <label class="form-check-label text-dark small fw-semibold me-2 mb-0" for="att_source_custom">
                        Custom Requirement:
                    </label>
                    <div class="input-group input-group-sm" style="max-width: 130px;">
                        <input type="number" step="0.5" min="1" max="100" class="form-control" name="custom_min_attendance" id="custom_min_attendance" value="<?php echo htmlspecialchars($risk_settings['custom_min_attendance'] ?? '70'); ?>" placeholder="70.0">
                        <span class="input-group-text">%</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. Performance Decline Rule (Advanced) -->
        <div class="card bg-light border-0 rounded-3 mb-3 p-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <label class="form-check-label fw-bold text-dark mb-0 cursor-pointer" for="enable_decline">
                    <i class="fas fa-arrow-trend-down text-warning me-2"></i>4. Term Performance Decline
                </label>
                <div class="form-check form-switch m-0">
                    <input class="form-check-input risk-toggle" type="checkbox" role="switch" id="enable_decline" name="enable_decline" value="1" <?php echo !empty($risk_settings['enable_decline']) ? 'checked' : ''; ?>>
                </div>
            </div>
            <p class="text-muted small mb-2">Flag students whose academic percentage dropped significantly compared to the prior assessment cycle.</p>
            
            <div class="risk-sub-options ps-3 border-start border-2 border-warning mt-2 <?php echo empty($risk_settings['enable_decline']) ? 'opacity-50 pointer-events-none' : ''; ?>">
                <div class="d-flex align-items-center gap-2">
                    <span class="text-dark small fw-semibold">Decline threshold:</span>
                    <div class="input-group input-group-sm" style="max-width: 130px;">
                        <input type="number" step="0.5" min="1" max="50" class="form-control" name="decline_threshold" id="decline_threshold" value="<?php echo htmlspecialchars($risk_settings['effective_decline'] ?? '10'); ?>">
                        <span class="input-group-text">% Drop</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 5. Missing Assessments Rule (Advanced) -->
        <div class="card bg-light border-0 rounded-3 mb-3 p-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <label class="form-check-label fw-bold text-dark mb-0 cursor-pointer" for="enable_missing_assessments">
                    <i class="fas fa-calendar-times text-secondary me-2"></i>5. Missing Assessments
                </label>
                <div class="form-check form-switch m-0">
                    <input class="form-check-input risk-toggle" type="checkbox" role="switch" id="enable_missing_assessments" name="enable_missing_assessments" value="1" <?php echo !empty($risk_settings['enable_missing_assessments']) ? 'checked' : ''; ?>>
                </div>
            </div>
            <p class="text-muted small mb-2">Flag students with unsubmitted or unattempted scheduled assessments.</p>
            
            <div class="risk-sub-options ps-3 border-start border-2 border-secondary mt-2 <?php echo empty($risk_settings['enable_missing_assessments']) ? 'opacity-50 pointer-events-none' : ''; ?>">
                <div class="d-flex align-items-center gap-2">
                    <span class="text-dark small fw-semibold">Flag after:</span>
                    <div class="input-group input-group-sm" style="max-width: 150px;">
                        <input type="number" min="1" max="50" class="form-control" name="missing_assessments_threshold" id="missing_assessments_threshold" value="<?php echo htmlspecialchars($risk_settings['effective_missing_assessments'] ?? '3'); ?>">
                        <span class="input-group-text">Missed</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 6. Trigger Strategy -->
        <div class="card bg-light border-0 rounded-3 mb-4 p-3">
            <label class="form-label fw-bold text-dark mb-1">
                <i class="fas fa-layer-group text-primary me-2"></i>Risk Trigger Strategy
            </label>
            <p class="text-muted small mb-2">Define how many applicable rule breaches are required to classify a student as <strong>At Risk</strong>.</p>
            <select class="form-select form-select-sm" name="trigger_mode" id="risk_trigger_mode" style="max-width: 320px;">
                <option value="any" <?php echo ($risk_settings['trigger_mode'] ?? 'any') === 'any' ? 'selected' : ''; ?>>Any Applicable Rule Breached (Default)</option>
                <option value="min_2" <?php echo ($risk_settings['trigger_mode'] ?? 'any') === 'min_2' ? 'selected' : ''; ?>>At Least 2 Applicable Rules Breached</option>
                <option value="all" <?php echo ($risk_settings['trigger_mode'] ?? 'any') === 'all' ? 'selected' : ''; ?>>All Applicable Rules Breached</option>
            </select>
        </div>

        <!-- Live Impact Preview Box -->
        <div class="alert alert-info d-flex align-items-center justify-content-between p-3 rounded-3 mb-4" id="riskImpactPreviewBox">
            <div class="d-flex align-items-center">
                <i class="fas fa-info-circle fa-lg me-3 text-info"></i>
                <div>
                    <strong class="d-block text-dark">Policy Impact Evaluation</strong>
                    <span class="small text-muted" id="riskImpactPreviewText">Preview how proposed thresholds will affect your student roster before saving.</span>
                </div>
            </div>
            <button type="button" class="btn btn-sm btn-outline-info rounded-pill px-3" id="btnPreviewRiskImpact">
                <i class="fas fa-sync-alt me-1"></i> Preview Impact
            </button>
        </div>

        <!-- Action Buttons -->
        <div class="d-flex justify-content-between align-items-center pt-3 border-top">
            <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3" id="btnResetRiskDefaults">
                <i class="fas fa-undo me-1"></i> Reset to Defaults
            </button>
            <div class="d-flex gap-2">
                <?php if (isset($is_modal) && $is_modal): ?>
                    <button type="button" class="btn btn-light btn-sm rounded-pill px-3" data-bs-dismiss="modal">Cancel</button>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary btn-sm rounded-pill px-4" id="btnSaveRiskPolicy">
                    <i class="fas fa-check me-1"></i> Save Policy
                </button>
            </div>
        </div>
    </form>
</div>
