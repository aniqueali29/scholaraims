<?php
/**
 * ScholarAIMS - Admissions Analytics KPI Cards & Visual Funnel Partial
 */
if (!defined('CSP_NONCE')) exit;

$fStages = $funnel['stages'] ?? [];
$fConv = $funnel['conversions'] ?? [];
$fDrop = $funnel['dropoffs'] ?? [];
?>
<!-- 4-Column Responsive KPI Grid (Matches Global Records & Performance Analysis) -->
<div class="perf-kpi-row" id="admissions-stats-container">

    <!-- KPI 1: Total Applications -->
    <div class="perf-kpi-card" data-admissions-status-filter="" role="button" tabindex="0">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">Total Applications</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-primary-light); color: var(--perf-primary);">
                <i class="fas fa-file-lines"></i>
            </div>
        </div>
        <div class="perf-kpi-value admissions-stat-total" id="stat-total-applications"><?php echo (int)$total_overall; ?></div>
        <div class="perf-kpi-context" id="stat-total-applications-sub">
            <i class="fas fa-layer-group text-muted"></i> Overall submissions
        </div>
    </div>

    <!-- KPI 2: Pending Review -->
    <div class="perf-kpi-card" data-admissions-status-filter="pending" role="button" tabindex="0">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">Pending Review</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-warning-light); color: var(--perf-warning);">
                <i class="fas fa-clock"></i>
            </div>
        </div>
        <div class="perf-kpi-value text-warning admissions-stat-pending" id="stat-pending-review"><?php echo (int)$pending_count; ?></div>
        <div class="perf-kpi-context text-warning" id="stat-pending-review-sub">
            <i class="fas fa-hourglass-half"></i> <?php echo (int)$under_review_count; ?> currently under review
        </div>
    </div>

    <!-- KPI 3: Approved -->
    <div class="perf-kpi-card" data-admissions-status-filter="approved" role="button" tabindex="0">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">Approved</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-success-light); color: var(--perf-success);">
                <i class="fas fa-user-check"></i>
            </div>
        </div>
        <div class="perf-kpi-value text-success admissions-stat-approved" id="stat-approved-enrolled"><?php echo (int)$approved_count; ?></div>
        <div class="perf-kpi-context text-success" id="stat-approved-enrolled-sub">
            <i class="fas fa-check-double"></i> Ready for enrollment
        </div>
    </div>

    <!-- KPI 4: Enrolled -->
    <div class="perf-kpi-card" data-admissions-status-filter="enrolled" role="button" tabindex="0">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">Enrolled</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-info-light); color: var(--perf-info);">
                <i class="fas fa-graduation-cap"></i>
            </div>
        </div>
        <div class="perf-kpi-value text-primary admissions-stat-score" id="stat-enrolled"><?php echo (int)$enrolled_count; ?></div>
        <div class="perf-kpi-context" id="stat-enrolled-sub">
            <i class="fas fa-link text-muted"></i> Linked student records
        </div>
    </div>

</div>

<!-- Visual Admissions Funnel Pipeline Card -->
<div class="admissions-funnel-card card border-0 shadow-sm rounded-4 mb-4" id="admissions-funnel-container">
    <div class="funnel-card-header d-flex flex-wrap align-items-center justify-content-between p-3 px-4 border-bottom gap-2">
        <div class="d-flex align-items-center gap-3">
            <div class="funnel-header-icon-box">
                <i class="fas fa-filter"></i>
            </div>
            <div>
                <div class="d-flex align-items-center gap-2">
                    <h6 class="mb-0 fw-bold text-dark fs-6">Admissions Intake Funnel</h6>
                    <span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle px-2 py-0" style="font-size: 0.68rem; font-weight: 600;">Active Pipeline</span>
                </div>
                <span class="text-muted small" style="font-size: 0.78rem;">Stage-by-stage progression &amp; enrollment yield analytics</span>
            </div>
        </div>
        <div class="d-flex align-items-center flex-wrap gap-2">
            <div class="funnel-yield-badge">
                <span class="funnel-yield-pulse"></span>
                <i class="fas fa-trophy text-success me-1"></i>
                <span class="text-muted small me-1">Yield Rate:</span>
                <strong class="text-success"><?php echo (float)($fConv['overall_yield'] ?? 0); ?>%</strong>
            </div>
            <?php if (!empty($fDrop['rejected']) || !empty($fDrop['withdrawn'])): ?>
            <div class="funnel-drop-badge" title="Dropoffs across application lifecycle">
                <i class="fas fa-user-xmark text-danger me-1"></i>
                <span class="text-danger fw-semibold" style="font-size: 0.78rem;"><?php echo (int)($fDrop['rejected'] ?? 0) + (int)($fDrop['withdrawn'] ?? 0); ?> Dropoffs</span>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Funnel Steps Pipeline Track -->
    <div class="funnel-track-wrap p-3 px-4">
        <div class="funnel-pipeline-row">

            <!-- Step 1: Submitted -->
            <div class="funnel-step flex-fill funnel-step-1">
                <div class="funnel-step-inner">
                    <div class="funnel-step-top">
                        <span class="funnel-stage-num">STAGE 01</span>
                        <div class="funnel-step-icon text-secondary">
                            <i class="fas fa-file-lines"></i>
                        </div>
                    </div>
                    <div class="funnel-step-label">Submitted</div>
                    <div class="funnel-step-count text-dark" id="funnel-count-submitted"><?php echo (int)($fStages['submitted'] ?? $total_overall); ?></div>
                    <div class="funnel-step-badge-wrap">
                        <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">
                            <i class="fas fa-database me-1"></i>Top of Funnel
                        </span>
                    </div>
                    <div class="funnel-step-progress">
                        <div class="funnel-step-bar bg-secondary" style="width: 100%;"></div>
                    </div>
                </div>
            </div>

            <div class="funnel-connector d-none d-lg-flex">
                <div class="funnel-connector-disc">
                    <i class="fas fa-chevron-right"></i>
                </div>
            </div>

            <!-- Step 2: Under Review -->
            <div class="funnel-step flex-fill funnel-step-2">
                <div class="funnel-step-inner">
                    <div class="funnel-step-top">
                        <span class="funnel-stage-num">STAGE 02</span>
                        <div class="funnel-step-icon text-warning">
                            <i class="fas fa-clock-rotate-left"></i>
                        </div>
                    </div>
                    <div class="funnel-step-label">Reviewing</div>
                    <div class="funnel-step-count text-warning" id="funnel-count-review"><?php echo (int)($fStages['under_review'] ?? $under_review_count); ?></div>
                    <div class="funnel-step-badge-wrap">
                        <span class="badge bg-warning-subtle text-warning border border-warning-subtle" title="Progression to review stage">
                            <i class="fas fa-arrow-trend-up me-1"></i><?php echo (float)($fConv['submitted_to_review'] ?? 0); ?>% Conv.
                        </span>
                    </div>
                    <div class="funnel-step-progress">
                        <div class="funnel-step-bar bg-warning" style="width: <?php echo min(100, (float)($fConv['submitted_to_review'] ?? 0)); ?>%;"></div>
                    </div>
                </div>
            </div>

            <div class="funnel-connector d-none d-lg-flex">
                <div class="funnel-connector-disc">
                    <i class="fas fa-chevron-right"></i>
                </div>
            </div>

            <!-- Step 3: Verified -->
            <div class="funnel-step flex-fill funnel-step-3">
                <div class="funnel-step-inner">
                    <div class="funnel-step-top">
                        <span class="funnel-stage-num">STAGE 03</span>
                        <div class="funnel-step-icon text-info">
                            <i class="fas fa-shield-halved"></i>
                        </div>
                    </div>
                    <div class="funnel-step-label">Docs Verified</div>
                    <div class="funnel-step-count text-info" id="funnel-count-verified"><?php echo (int)($fStages['docs_verified'] ?? 0); ?></div>
                    <div class="funnel-step-badge-wrap">
                        <span class="badge bg-info-subtle text-info border border-info-subtle" title="Document completion">
                            <i class="fas fa-certificate me-1"></i><?php echo (float)($fConv['review_to_verified'] ?? 0); ?>% Conv.
                        </span>
                    </div>
                    <div class="funnel-step-progress">
                        <div class="funnel-step-bar bg-info" style="width: <?php echo min(100, (float)($fConv['review_to_verified'] ?? 0)); ?>%;"></div>
                    </div>
                </div>
            </div>

            <div class="funnel-connector d-none d-lg-flex">
                <div class="funnel-connector-disc">
                    <i class="fas fa-chevron-right"></i>
                </div>
            </div>

            <!-- Step 4: Approved -->
            <div class="funnel-step flex-fill funnel-step-4">
                <div class="funnel-step-inner">
                    <div class="funnel-step-top">
                        <span class="funnel-stage-num">STAGE 04</span>
                        <div class="funnel-step-icon text-success">
                            <i class="fas fa-circle-check"></i>
                        </div>
                    </div>
                    <div class="funnel-step-label">Approved</div>
                    <div class="funnel-step-count text-success" id="funnel-count-approved"><?php echo (int)($fStages['approved'] ?? $approved_count); ?></div>
                    <div class="funnel-step-badge-wrap">
                        <span class="badge bg-success-subtle text-success border border-success-subtle" title="Offer rate">
                            <i class="fas fa-user-check me-1"></i><?php echo (float)($fConv['verified_to_approved'] ?? 0); ?>% Conv.
                        </span>
                    </div>
                    <div class="funnel-step-progress">
                        <div class="funnel-step-bar bg-success" style="width: <?php echo min(100, (float)($fConv['verified_to_approved'] ?? 0)); ?>%;"></div>
                    </div>
                </div>
            </div>

            <div class="funnel-connector d-none d-lg-flex">
                <div class="funnel-connector-disc">
                    <i class="fas fa-chevron-right"></i>
                </div>
            </div>

            <!-- Step 5: Enrolled -->
            <div class="funnel-step flex-fill funnel-step-5 is-enrolled">
                <div class="funnel-step-inner">
                    <div class="funnel-step-top">
                        <span class="funnel-stage-num text-primary">STAGE 05</span>
                        <div class="funnel-step-icon text-primary">
                            <i class="fas fa-graduation-cap"></i>
                        </div>
                    </div>
                    <div class="funnel-step-label text-primary">Enrolled</div>
                    <div class="funnel-step-count text-primary" id="funnel-count-enrolled"><?php echo (int)($fStages['enrolled'] ?? $enrolled_count); ?></div>
                    <div class="funnel-step-badge-wrap">
                        <span class="badge bg-primary text-white" title="Enrollment closing yield">
                            <i class="fas fa-award me-1"></i><?php echo (float)($fConv['approved_to_enrolled'] ?? 0); ?>% Yield
                        </span>
                    </div>
                    <div class="funnel-step-progress">
                        <div class="funnel-step-bar bg-primary" style="width: <?php echo min(100, (float)($fConv['approved_to_enrolled'] ?? 0)); ?>%;"></div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>
