<?php
/**
 * ScholarAIMS - Performance Analytics: Student Quick Preview Drawer
 * Offcanvas component showing real-time academic, attendance, and risk snapshot.
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<div class="offcanvas offcanvas-end perf-preview-drawer" tabindex="-1" id="studentPreviewDrawer" aria-labelledby="studentPreviewDrawerLabel">
    <div class="offcanvas-header border-bottom py-3 px-4">
        <div class="d-flex align-items-center gap-2 min-w-0">
            <div class="perf-drawer-header-icon rounded-circle d-flex align-items-center justify-content-center flex-shrink-0">
                <i class="fas fa-chart-pie"></i>
            </div>
            <div class="min-w-0">
                <h5 class="offcanvas-title fw-bold text-dark text-truncate mb-0" id="studentPreviewDrawerLabel">Student Snapshot</h5>
                <span class="small text-muted" id="drawerHeaderSubtitle">Academic Performance &amp; Risk</span>
            </div>
        </div>
        <button type="button" class="btn-close text-reset" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>

    <div class="offcanvas-body p-0 d-flex flex-column">
        <!-- State: Loading -->
        <div class="perf-drawer-state d-flex flex-column align-items-center justify-content-center p-5 text-center flex-grow-1" id="drawerStateLoading">
            <div class="spinner-border text-primary mb-3" role="status">
                <span class="visually-hidden">Loading student snapshot...</span>
            </div>
            <h6 class="fw-bold text-secondary mb-1">Loading Student Snapshot</h6>
            <p class="text-muted small mb-0">Computing grades, attendance, and risk indicators...</p>
        </div>

        <!-- State: Error -->
        <div class="perf-drawer-state d-none flex-column align-items-center justify-content-center p-5 text-center flex-grow-1" id="drawerStateError">
            <div class="perf-drawer-error-icon rounded-circle d-flex align-items-center justify-content-center mb-3">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <h6 class="fw-bold text-danger mb-1" id="drawerErrorTitle">Failed to Load Snapshot</h6>
            <p class="text-muted small mb-3" id="drawerErrorMessage">An unexpected error occurred while fetching student performance data.</p>
            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" id="drawerRetryBtn">
                <i class="fas fa-redo me-1"></i> Try Again
            </button>
        </div>

        <!-- State: Loaded Content -->
        <div class="perf-drawer-state d-none flex-column p-3 p-sm-4 flex-grow-1" id="drawerStateLoaded">
            <!-- Student Demographics Card -->
            <div class="perf-drawer-student-card card border-0 rounded-4 shadow-xs p-3 mb-3">
                <div class="perf-drawer-profile-head">
                    <div class="perf-drawer-profile-main">
                        <div class="perf-drawer-avatar rounded-circle d-flex align-items-center justify-content-center flex-shrink-0 overflow-hidden position-relative" id="drawerStudentAvatar">
                            <img id="drawerStudentPhoto" src="" alt="Student Photo" class="perf-drawer-avatar-img d-none">
                            <span id="drawerStudentInitial">S</span>
                        </div>
                        <div class="perf-drawer-profile-copy">
                            <h6 class="fw-bold text-dark mb-1" id="drawerStudentName">Student Name</h6>
                            <div class="perf-drawer-profile-meta">
                                <span class="perf-profile-chip">Roll: <strong id="drawerStudentRoll">-</strong></span>
                                <span class="perf-profile-chip" id="drawerStudentClass">-</span>
                                <span class="perf-profile-chip perf-profile-chip-primary" id="drawerStudentTech">Technology</span>
                            </div>
                        </div>
                    </div>
                    <a href="#" class="btn btn-sm btn-primary rounded-pill px-3 py-1.5 shadow-sm d-inline-flex align-items-center gap-1.5 fw-semibold text-nowrap js-btn-load-module" id="drawerFullReportBtn" title="View Full Report">
                        <span>Full Report</span>
                        <i class="fas fa-external-link-alt small"></i>
                    </a>
                </div>
            </div>

            <!-- KPI Metric Tiles Grid -->
            <div class="row g-2 mb-3" id="drawerKpiGrid">
                <!-- Academic Average -->
                <div class="col-6">
                    <div class="perf-drawer-kpi-card card border rounded-3 p-3 h-100">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <span class="text-muted small fw-semibold">Academic Average</span>
                            <span class="badge" id="drawerGradeBadge">-</span>
                        </div>
                        <div class="fs-4 fw-bold text-dark lh-1 mb-1" id="drawerAcademicAverage">--</div>
                        <div class="small text-muted" id="drawerCoverageMeta">Coverage: --</div>
                    </div>
                </div>

                <!-- Attendance Rate -->
                <div class="col-6">
                    <div class="perf-drawer-kpi-card card border rounded-3 p-3 h-100">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <span class="text-muted small fw-semibold">Attendance</span>
                            <i class="fas fa-user-check text-muted small"></i>
                        </div>
                        <div class="fs-4 fw-bold text-dark lh-1 mb-1" id="drawerAttendanceRate">--</div>
                        <div class="small text-muted" id="drawerAttendanceMeta">0 / 0 Days</div>
                    </div>
                </div>

                <!-- Risk Status -->
                <div class="col-6">
                    <div class="perf-drawer-kpi-card card border rounded-3 p-3 h-100">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <span class="text-muted small fw-semibold">Risk Classification</span>
                            <i class="fas fa-shield-halved text-muted small"></i>
                        </div>
                        <div class="my-1">
                            <span class="perf-badge" id="drawerRiskBadge">--</span>
                        </div>
                        <div class="small text-muted" id="drawerRiskMeta">Standing Status</div>
                    </div>
                </div>

                <!-- Missed Assessments -->
                <div class="col-6">
                    <div class="perf-drawer-kpi-card card border rounded-3 p-3 h-100">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <span class="text-muted small fw-semibold">Missed / Pending</span>
                            <i class="fas fa-calendar-xmark text-muted small"></i>
                        </div>
                        <div class="fs-4 fw-bold text-dark lh-1 mb-1" id="drawerMissedCount">0</div>
                        <div class="small text-muted" id="drawerMissedMeta">Overdue Tasks</div>
                    </div>
                </div>
            </div>

            <!-- Academic Risk Notice (Contextual) -->
            <div class="perf-drawer-risk-box mb-4 d-none" id="drawerRiskNotice">
                <div class="alert alert-danger border-danger-subtle rounded-3 p-3 mb-0">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <i class="fas fa-triangle-exclamation text-danger flex-shrink-0"></i>
                        <strong class="text-danger small">Academic Risk Warnings Triggered</strong>
                    </div>
                    <ul class="mb-0 ps-3 small text-dark" id="drawerRiskReasonsList">
                        <!-- Populated dynamically -->
                    </ul>
                </div>
            </div>

            <!-- Subject Performance Breakdown Section -->
            <div class="mb-4">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <h6 class="fw-bold text-dark mb-0 small text-uppercase letter-spacing-1">
                        <i class="fas fa-book-open text-primary me-1"></i> Subject Breakdown
                    </h6>
                    <span class="text-muted small" id="drawerSubjectCount">0 Subjects</span>
                </div>
                <div class="perf-drawer-subject-list" id="drawerSubjectList">
                    <!-- Populated dynamically -->
                </div>
            </div>

            <!-- Missed Assessments Section -->
            <div class="mb-4">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <h6 class="fw-bold text-dark mb-0 small text-uppercase letter-spacing-1">
                        <i class="fas fa-calendar-xmark text-warning me-1"></i> Missed Assessments
                    </h6>
                </div>
                <div class="perf-drawer-missed-list d-flex flex-column gap-2" id="drawerMissedList">
                    <!-- Populated dynamically -->
                </div>
            </div>

            <!-- Recent Assessment Results Section -->
            <div class="mb-2">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <h6 class="fw-bold text-dark mb-0 small text-uppercase letter-spacing-1">
                        <i class="fas fa-history text-secondary me-1"></i> Recent Assessment Results
                    </h6>
                </div>
                <div class="perf-drawer-recent-list d-flex flex-column gap-2" id="drawerRecentList">
                    <!-- Populated dynamically -->
                </div>
            </div>
        </div>
    </div>
</div>
